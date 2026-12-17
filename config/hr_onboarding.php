<?php
// HR > Onboarding (v24): stage tracking on hrm_employees.onboarding_status + checklist (hrm_onboarding_items for the manual ticks).
// The stage is separate from the employee STATUS. Letters move the stage forward automatically; changing the employee status only ever happens
// through hr_change_status() (validated + logged) and only when HR clicks the matching button.

function hr_onb_stages() {
    return ['Offer Pending', 'Offer Generated', 'Offer Issued', 'Offer Accepted', 'Joining Pending', 'Joined',
            'Joining Letter Generated', 'Appointment Letter Generated', 'Onboarding Completed'];
}
function hr_onb_index($s) { $i = array_search($s, hr_onb_stages(), true); return $i === false ? 0 : (int)$i; }
// The stored stage, lifted to match the employee status (people already on the payroll are at least "Joined")
function hr_onb_effective($e) {
    $st = (string)($e['onboarding_status'] ?? 'Offer Pending');
    if (!in_array($st, hr_onb_stages(), true)) $st = 'Offer Pending';
    $floor = 'Offer Pending';
    if (($e['status'] ?? '') === 'Joining Pending') $floor = 'Joining Pending';
    elseif (in_array($e['status'] ?? '', hr_working_statuses(), true)) $floor = 'Joined';
    return hr_onb_index($floor) > hr_onb_index($st) ? $floor : $st;
}
function hr_onb_pill($stage) {
    $i = hr_onb_index($stage);
    $c = $stage === 'Onboarding Completed' ? 'ok' : ($i >= hr_onb_index('Joined') ? 'ok' : ($i >= hr_onb_index('Offer Issued') ? 'info' : 'warn'));
    return '<span class="pill ' . $c . '">' . hrl_e($stage) . '</span>';
}
function hr_onb_set($conn, $empId, $stage, $why = '') {
    $e = hr_row($conn, "SELECT id, emp_code, full_name, onboarding_status FROM hrm_employees WHERE id = ?", 'i', [(int)$empId]);
    if (!$e || $e['onboarding_status'] === $stage) return;
    if (hr_exec($conn, "UPDATE hrm_employees SET onboarding_status = ? WHERE id = ?", 'si', [$stage, (int)$empId]) === false) return;
    hr_log_emp($conn, 'Onboarding Stage Changed', (int)$empId, $e['emp_code'] . ' ' . $e['full_name'] . ': ' . $e['onboarding_status'] . ' -> ' . $stage . ($why !== '' ? '. ' . $why : ''));
    if ($stage === 'Onboarding Completed') hr_jf_on_onboarding_complete($conn, (int)$empId);                  // v26: a verified joining form becomes Completed
}
function hr_onb_advance($conn, $empId, $stage, $why = '') {              // forward only
    $e = hr_row($conn, "SELECT onboarding_status, status FROM hrm_employees WHERE id = ?", 'i', [(int)$empId]);
    if (!$e) return;
    if (hr_onb_index($stage) > hr_onb_index(hr_onb_effective($e))) hr_onb_set($conn, $empId, $stage, $why);
}
function hr_onb_active_letter($conn, $empId, $type) {      // v26: an internship offer / joining letter counts as the offer / joining letter
    return (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_documents WHERE employee_id = ? AND doc_type IN ('" . implode("','", hrl_type_family($type)) . "') AND status IN ('Generated', 'Issued')", 'i', [(int)$empId]) > 0;
}
// Called by the letter lifecycle after Generated / Issued / Cancelled
function hr_onb_on_letter($conn, $type, $event, $empId) {
    if ($type === 'int_offer' && $event === 'Issued') hr_intern_on_offer_issued($conn, (int)$empId);          // v26: intern status -> Offer Issued
    $type = ['int_offer' => 'offer', 'int_joining' => 'joining'][$type] ?? $type;                            // v26: same onboarding steps
    $e = hr_row($conn, "SELECT onboarding_status, status FROM hrm_employees WHERE id = ?", 'i', [(int)$empId]);
    if (!$e) return;
    $cur = hr_onb_effective($e); $stored = (string)$e['onboarding_status'];
    if ($event === 'Generated' || $event === 'Issued') {
        $map = ['offer' => ['Generated' => 'Offer Generated', 'Issued' => 'Offer Issued'], 'joining' => ['Generated' => 'Joining Letter Generated', 'Issued' => 'Joining Letter Generated'],
                'appointment' => ['Generated' => 'Appointment Letter Generated', 'Issued' => 'Appointment Letter Generated']];
        if (isset($map[$type][$event])) hr_onb_advance($conn, $empId, $map[$type][$event], 'Triggered by the ' . hrl_types()[$type]['label'] . '.');
        return;
    }
    if ($event === 'Cancelled') {                                       // step back only when the letter that caused the stage is gone
        if ($type === 'offer' && in_array($stored, ['Offer Generated', 'Offer Issued'], true) && !hr_onb_active_letter($conn, $empId, 'offer'))
            hr_onb_set($conn, $empId, 'Offer Pending', 'The offer letter was cancelled.');
        elseif ($type === 'joining' && $stored === 'Joining Letter Generated' && !hr_onb_active_letter($conn, $empId, 'joining'))
            hr_onb_set($conn, $empId, 'Joined', 'The joining letter was cancelled.');
        elseif ($type === 'appointment' && $stored === 'Appointment Letter Generated' && !hr_onb_active_letter($conn, $empId, 'appointment'))
            hr_onb_set($conn, $empId, hr_onb_active_letter($conn, $empId, 'joining') ? 'Joining Letter Generated' : 'Joined', 'The appointment letter was cancelled.');
    }
}

// ------------------------------------------------------------------ checklist
// mode: auto = derived from data (read-only) | upload = ticked automatically when the matching file is uploaded, or by hand | manual = by hand only
// 'id_card' is a plain manual item for now; the ID-card phase can switch it to 'auto' by adding a case in hr_onb_auto().
function hr_onb_items() {
    return [
        'offer_letter'      => ['Offer Letter',                   'auto',   true],
        'offer_accepted'    => ['Offer Accepted',                 'auto',   true],
        'joining_letter'    => ['Joining Letter',                 'auto',   true],
        'appointment_letter'=> ['Appointment Letter',             'auto',   true],
        'photo'             => ['Profile Photo',                  'auto',   true],
        'aadhaar'           => ['Aadhaar',                        'upload', true],
        'pan'               => ['PAN',                            'upload', true],
        'bank_details'      => ['Bank Details',                   'auto',   true],
        'education'         => ['Educational Documents',          'upload', false],
        'experience'        => ['Previous Experience Documents',  'upload', false],
        'emergency_contact' => ['Emergency Contact',              'auto',   true],
        'id_card'           => ['Employee ID Card',               'upload', false],     // v26: ticks automatically once an active ID card exists (or by hand, as before)
        // v26 Phase 1 - none of these is required, so employees onboarded before the Joining Form existed can still complete onboarding
        'joining_form'      => ['Joining Form Completed',        'auto',   false],
        'documents_verified'=> ['Documents Verified',             'auto',   false],
        'bank_verified'     => ['Bank Details Verified',          'auto',   false],
        'identity_verified' => ['Identity Verified',              'auto',   false],
        'employee_id'       => ['Employee ID',                    'auto',   false],
        'asset_assignment'  => ['Asset Assignment',               'manual', false],
        'hr_orientation'    => ['HR Orientation',                 'manual', false],
    ];
}
function hr_onb_has_upload($conn, $empId, $docType) {
    return (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employee_documents WHERE employee_id = ? AND doc_type = ?", 'is', [(int)$empId, $docType]) > 0;
}
// -> [bool done, string how]
function hr_onb_auto($conn, $e, $key) {
    $id = (int)$e['id'];
    $docs = function ($type, $states) use ($conn, $id) {
        return (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_documents WHERE employee_id = ? AND doc_type IN ('" . implode("','", hrl_type_family($type)) . "') AND status IN ('" . implode("','", $states) . "')", 'i', [$id]) > 0;
    };
    switch ($key) {
        case 'offer_letter':       if ($docs('offer', ['Issued'])) return [true, 'Offer letter issued']; if (hr_onb_has_upload($conn, $id, 'Offer Letter')) return [true, 'Uploaded in Documents']; return [false, ''];
        case 'offer_accepted':     return [hr_onb_index(hr_onb_effective($e)) >= hr_onb_index('Offer Accepted'), 'Recorded in onboarding'];
        case 'joining_letter':     return [$docs('joining', ['Generated', 'Issued']), 'Joining letter generated'];
        case 'appointment_letter': if ($docs('appointment', ['Generated', 'Issued'])) return [true, 'Appointment letter generated']; if (hr_onb_has_upload($conn, $id, 'Appointment Letter')) return [true, 'Uploaded in Documents']; return [false, ''];
        case 'photo':              return [trim((string)$e['photo']) !== '', 'Photo on profile'];
        case 'bank_details':       return [trim((string)$e['bank_account']) !== '' && trim((string)$e['bank_ifsc']) !== '', 'Bank details on profile'];
        case 'emergency_contact':  return [trim((string)$e['emergency_name']) !== '' && trim((string)$e['emergency_phone']) !== '', 'Emergency contact on profile'];
        case 'aadhaar':            return [hr_onb_has_upload($conn, $id, 'Aadhaar'), 'Document uploaded'];
        case 'pan':                return [hr_onb_has_upload($conn, $id, 'PAN'), 'Document uploaded'];
        case 'education':          return [hr_onb_has_upload($conn, $id, 'Educational Documents'), 'Document uploaded'];
        case 'experience':         return [hr_onb_has_upload($conn, $id, 'Previous Experience Documents'), 'Document uploaded'];
        // v26 Phase 1
        case 'joining_form':       return [hr_jf_flag($conn, $id, 'status') !== null, 'Joining form verified'];
        case 'documents_verified': return [hr_jf_flag($conn, $id, 'documents_verified') === 1, 'Verified on the joining form'];
        case 'bank_verified':      return [hr_jf_flag($conn, $id, 'bank_verified') === 1, 'Verified on the joining form'];
        case 'identity_verified':  return [hr_jf_flag($conn, $id, 'identity_verified') === 1, 'Verified on the joining form'];
        case 'employee_id':        return [trim((string)$e['emp_code']) !== '', 'Employee ID generated'];
        case 'id_card':            return [hr_table_exists($conn, 'hrm_id_cards') && (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_id_cards WHERE employee_id = ? AND status = 'Active'", 'i', [$id]) > 0, 'ID card issued'];
    }
    return [false, ''];
}
// -> list of [key, label, mode, required, done(bool), how(string), note]
function hr_onb_checklist($conn, $e) {
    $manual = [];
    foreach (hr_rows($conn, "SELECT item_key, is_done, note FROM hrm_onboarding_items WHERE employee_id = ?", 'i', [(int)$e['id']]) as $r) $manual[$r['item_key']] = $r;
    $out = [];
    foreach (hr_onb_items() as $k => [$label, $mode, $req]) {
        [$auto, $how] = $mode === 'manual' ? [false, ''] : hr_onb_auto($conn, $e, $k);
        $m = $manual[$k] ?? null;
        $done = $auto || ($mode !== 'auto' && $m && (int)$m['is_done'] === 1);
        if (!$auto && $done) $how = 'Ticked by HR';
        $out[] = ['key' => $k, 'label' => $label, 'mode' => $mode, 'req' => $req, 'done' => $done, 'how' => $done ? $how : '', 'note' => $m['note'] ?? '', 'auto' => $auto];
    }
    return $out;
}
function hr_onb_progress($list) {
    $req = array_filter($list, function ($i) { return $i['req']; });
    $done = array_filter($req, function ($i) { return $i['done']; });
    return [count($done), count($req)];
}

// ------------------------------------------------------------------ actions (each returns null on success or an error message)
function hr_onb_toggle($conn, $empId, $key, $done, $note) {
    $items = hr_onb_items();
    if (!isset($items[$key])) return 'Unknown checklist item.';
    if ($items[$key][1] === 'auto') return 'This item is updated automatically.';
    $e = hr_row($conn, "SELECT id, emp_code, full_name FROM hrm_employees WHERE id = ?", 'i', [(int)$empId]);
    if (!$e) return 'Employee not found.';
    $note = mb_substr(trim($note), 0, 200);
    $r = hr_exec($conn, "INSERT INTO hrm_onboarding_items (employee_id, item_key, is_done, note, done_by, done_at) VALUES (?, ?, ?, ?, ?, " . ($done ? 'NOW()' : 'NULL') . ")
                         ON DUPLICATE KEY UPDATE is_done = VALUES(is_done), note = VALUES(note), done_by = VALUES(done_by), done_at = VALUES(done_at)",
                 'isiss', [(int)$empId, $key, $done ? 1 : 0, $note !== '' ? $note : null, hr_actor()]);
    if ($r === false) return 'Could not save the checklist item.';
    hr_log_emp($conn, 'Onboarding Item Updated', (int)$empId, $e['emp_code'] . ' - ' . $items[$key][0] . ': ' . ($done ? 'done' : 'not done'));
    return null;
}
function hr_onb_accept_offer($conn, $empId, $date) {
    $e = hrl_employee($conn, $empId);
    if (!$e) return 'Employee not found.';
    $cur = hr_onb_effective($e);
    if (hr_onb_index($cur) >= hr_onb_index('Offer Accepted')) return 'The offer is already marked as accepted.';
    $issued = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_documents WHERE employee_id = ? AND doc_type IN ('offer', 'int_offer') AND status = 'Issued'", 'i', [(int)$empId]) > 0 || hr_onb_has_upload($conn, $empId, 'Offer Letter');
    if (!$issued) return 'Issue the offer letter first (or upload the signed offer in Documents).';
    if (!hr_date_ok($date) || $date > date('Y-m-d')) return 'Enter a valid acceptance date (not in the future).';
    if (hr_exec($conn, "UPDATE hrm_employees SET offer_accepted_date = ? WHERE id = ?", 'si', [$date, (int)$empId]) === false) return 'Could not save the acceptance date.';
    hr_onb_set($conn, $empId, 'Offer Accepted', 'Accepted on ' . hr_fmt_date($date) . '.');
    return null;
}
function hr_onb_to_joining_pending($conn, $empId) {
    $e = hrl_employee($conn, $empId);
    if (!$e) return 'Employee not found.';
    if (hr_onb_effective($e) !== 'Offer Accepted') return 'The offer must be accepted before the employee can move to Joining Pending.';
    if ($e['status'] === 'Offer Pending' && ($err = hr_change_status($conn, $empId, 'Joining Pending', 'Offer accepted (onboarding)'))) return $err;
    elseif (!in_array($e['status'], ['Offer Pending', 'Joining Pending'], true)) return 'Employee status "' . $e['status'] . '" does not allow this step.';
    hr_onb_set($conn, $empId, 'Joining Pending');
    return null;
}
function hr_onb_mark_joined($conn, $empId) {
    $e = hrl_employee($conn, $empId);
    if (!$e) return 'Employee not found.';
    if (hr_onb_effective($e) !== 'Joining Pending') return 'The employee must be in "Joining Pending" before being marked as joined.';
    if ($e['joining_date'] > date('Y-m-d')) return 'The joining date (' . hr_fmt_date($e['joining_date']) . ') is in the future. Update the joining date in the employee record first.';
    $to = (int)$e['probation_applicable'] === 1 ? 'Probation' : 'Active';
    if ($e['status'] !== $to && ($err = hr_change_status($conn, $empId, $to, 'Employee joined (onboarding)'))) return $err;
    hr_onb_set($conn, $empId, 'Joined');
    if ((int)$e['probation_applicable'] === 1) hr_prob_ensure_started($conn, (int)$empId);       // v26: history row + 'Probation Started' log
    return null;
}
function hr_onb_complete($conn, $empId) {
    $e = hrl_employee($conn, $empId);
    if (!$e) return 'Employee not found.';
    $cur = hr_onb_effective($e);
    if ($cur === 'Onboarding Completed') return 'Onboarding is already completed.';
    if (hr_onb_index($cur) < hr_onb_index('Joined')) return 'The employee has not joined yet.';
    $miss = [];
    foreach (hr_onb_checklist($conn, $e) as $i) if ($i['req'] && !$i['done']) $miss[] = $i['label'];
    if ($miss) return 'Complete these required items first: ' . implode(', ', $miss) . '.';
    hr_onb_set($conn, $empId, 'Onboarding Completed');
    return null;
}
