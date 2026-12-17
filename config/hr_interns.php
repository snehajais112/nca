<?php
// HR > Interns (v26). Internship lifecycle: Applied -> Selected -> Offer Issued -> Joining Pending -> Active -> Extended -> Completed / Terminated.
// Reuse (nothing duplicated): every intern that has been Selected is linked (hrm_interns.employee_id) to an hrm_employees row of type "Intern".
// That row is what the existing systems are keyed on, so internship letters (letter engine), ID card (hrm_id_cards), documents
// (hrm_employee_documents), attendance, onboarding stages and the activity log all work for interns without a second implementation.
// Interns have no salary on the employee row, so payroll generation (basic_salary > 0) never picks them up; the stipend lives on hrm_interns.

function hr_intern_next($from) {
    return ['Applied' => ['Selected', 'Terminated'], 'Selected' => ['Offer Issued', 'Joining Pending', 'Terminated'], 'Offer Issued' => ['Joining Pending', 'Terminated'],
            'Joining Pending' => ['Active', 'Terminated'], 'Active' => ['Completed', 'Terminated'], 'Extended' => ['Completed', 'Terminated'],
            'Completed' => [], 'Terminated' => []][$from] ?? [];
}
function hr_intern_get($conn, $id) {
    return hr_row($conn, "SELECT i.*, d.name AS dept_name, m.full_name AS mentor_name, m.emp_code AS mentor_code, e.emp_code AS emp_code
                          FROM hrm_interns i LEFT JOIN hrm_departments d ON d.id = i.department_id LEFT JOIN hrm_employees m ON m.id = i.mentor_id
                          LEFT JOIN hrm_employees e ON e.id = i.employee_id WHERE i.id = ?", 'i', [(int)$id]);
}
function hr_intern_by_employee($conn, $empId) { return hr_row($conn, "SELECT * FROM hrm_interns WHERE employee_id = ?", 'i', [(int)$empId]); }
function hr_intern_log($conn, $action, $in, $extra = '') {
    hr_log($conn, $action, (int)$in['id'], trim($in['intern_code'] . ' | ' . $in['full_name'] . ($extra !== '' ? ' | ' . $extra : '')), !empty($in['employee_id']) ? (int)$in['employee_id'] : null, 'Intern');
}
function hr_intern_hist($conn, $internId, $event, $o = []) {
    hr_exec($conn, "INSERT INTO hrm_internship_history (intern_id, event, from_status, to_status, old_end_date, new_end_date, reason, remarks, actor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'issssssss', [(int)$internId, $event, $o['from'] ?? null, $o['to'] ?? null, $o['old_end'] ?? null, $o['new_end'] ?? null, $o['reason'] ?? null, $o['remarks'] ?? null, hr_actor()]);
}
// "3 months 5 days" between two dates (inclusive of both days)
function hr_intern_duration($start, $end) {
    if (!$start || !$end || !hr_date_ok($start) || !hr_date_ok($end) || $end < $start) return '';
    $d = (new DateTime($start))->diff((new DateTime($end))->modify('+1 day'));
    $p = [];
    if ($d->y) $p[] = $d->y . ' year' . ($d->y > 1 ? 's' : '');
    if ($d->m) $p[] = $d->m . ' month' . ($d->m > 1 ? 's' : '');
    if ($d->d) $p[] = $d->d . ' day' . ($d->d > 1 ? 's' : '');
    return $p ? implode(' ', $p) : '1 day';
}
function hr_intern_days_left($end) { return ($end && hr_date_ok($end)) ? (int)floor((strtotime($end) - strtotime(date('Y-m-d'))) / 86400) : null; }
function hrl_stipend_text($v) {
    $v = trim((string)$v);
    if ($v === '' || !is_numeric($v)) return '';
    return (float)$v <= 0 ? 'Unpaid (no stipend)' : hrl_money($v) . ' per month';
}

// ---------------------------------------------------------------- letter-engine glue (called from config/hr_letters.php)
function hrl_intern_letter_fields($conn, $e) {
    $in = hr_intern_by_employee($conn, (int)$e['id']);
    if (!$in) return [];
    $mentor = $in['mentor_id'] ? (string)hr_val($conn, "SELECT full_name FROM hrm_employees WHERE id = ?", 'i', [(int)$in['mentor_id']]) : '';
    $stip = '';
    if (hr_can('payroll.manage')) { $stip = rtrim(rtrim(number_format((float)$in['stipend'], 2, '.', ''), '0'), '.'); if ($stip === '') $stip = '0'; }
    return ['intern_id' => $in['intern_code'], 'internship_role' => $in['internship_role'], 'internship_start_date' => (string)$in['start_date'], 'internship_end_date' => (string)$in['end_date'],
            'internship_duration' => hr_intern_duration($in['start_date'], $in['end_date']), 'stipend' => $stip, 'mentor' => $mentor, 'work_mode' => $in['work_mode'],
            'joining_date' => (string)($in['joining_date'] ?: $in['start_date'] ?: $e['joining_date'])];
}
function hrl_intern_letter_check($conn, $emp, $f) {
    $err = [];
    if (trim((string)($f['internship_role'] ?? '')) === '') $err[] = 'Internship role is required.';
    foreach (['internship_start_date' => 'Internship start date', 'internship_end_date' => 'Internship end date'] as $k => $l) if (!hr_date_ok((string)($f[$k] ?? ''))) $err[] = "$l is required.";
    if (hr_date_ok((string)($f['internship_start_date'] ?? '')) && hr_date_ok((string)($f['internship_end_date'] ?? '')) && $f['internship_end_date'] < $f['internship_start_date']) $err[] = 'Internship end date cannot be before the start date.';
    $s = trim((string)($f['stipend'] ?? ''));
    if ($s === '' || !is_numeric($s) || (float)$s < 0 || (float)$s > 1000000) $err[] = 'Stipend must be a number (enter 0 for an unpaid internship).';
    if (!in_array((string)($f['work_mode'] ?? ''), ['Onsite', 'Remote', 'Hybrid'], true)) $err[] = 'Select a valid work mode.';
    return $err;
}
// onboarding hook: an issued internship offer moves a "Selected" intern to "Offer Issued"
function hr_intern_on_offer_issued($conn, $empId) {
    $in = hr_intern_by_employee($conn, $empId);
    if (!$in || $in['status'] !== 'Selected') return;
    if (hr_exec($conn, "UPDATE hrm_interns SET status = 'Offer Issued' WHERE id = ? AND status = 'Selected'", 'i', [(int)$in['id']]) > 0) {
        hr_intern_hist($conn, (int)$in['id'], 'Status Changed', ['from' => 'Selected', 'to' => 'Offer Issued', 'remarks' => 'Internship offer letter issued']);
        hr_intern_log($conn, 'Intern Updated', $in, 'Status Selected -> Offer Issued (offer letter issued)');
    }
}

// ---------------------------------------------------------------- form fields + validation
function hr_intern_cols() {
    return ['full_name' => 120, 'email' => 150, 'phone' => 20, 'college' => 150, 'department_id' => 10, 'internship_role' => 100, 'mentor_id' => 10,
            'start_date' => 10, 'end_date' => 10, 'work_mode' => 10, 'joining_date' => 10, 'remarks' => 500];
}
function hr_intern_blank() {
    $f = array_fill_keys(array_keys(hr_intern_cols()), ''); $f['work_mode'] = 'Onsite'; $f['stipend'] = ''; $f['status'] = 'Applied';
    return $f;
}
function hr_intern_read_post($stored, $canStipend) {
    $f = $stored;
    foreach (hr_intern_cols() as $c => $max) $f[$c] = hr_in($c, $max);
    $f['phone'] = hr_clean_phone($f['phone']);
    if ($canStipend) $f['stipend'] = hr_in('stipend', 12);
    return $f;
}
// $id 0 = new. Returns list of errors.
function hr_intern_validate($conn, $f, $id, $status) {
    global $HR;
    $err = []; $S = function ($k) use ($f) { return trim((string)($f[$k] ?? '')); };
    if ($S('full_name') === '' || mb_strlen($S('full_name')) < 2) $err[] = 'Full name is required.';
    if (!hr_phone_ok($S('phone'))) $err[] = 'Enter a valid phone number (10-15 digits).';
    if ($S('email') !== '' && !filter_var($S('email'), FILTER_VALIDATE_EMAIL)) $err[] = 'Enter a valid email address.';
    if ($S('internship_role') === '') $err[] = 'Internship role is required.';
    $dept = (int)$S('department_id');
    if ($dept <= 0 || !hr_val($conn, "SELECT id FROM hrm_departments WHERE id = ?", 'i', [$dept])) $err[] = 'Select a department.';
    $mentor = (int)$S('mentor_id');
    if ($mentor > 0 && !hr_val($conn, "SELECT id FROM hrm_employees WHERE id = ?", 'i', [$mentor])) $err[] = 'Selected mentor does not exist.';
    if (!in_array($S('work_mode'), $HR['work_modes'], true)) $err[] = 'Select a valid work mode.';
    foreach (['start_date' => 'Start date', 'end_date' => 'End date', 'joining_date' => 'Joining date'] as $k => $l) if ($S($k) !== '' && !hr_date_ok($S($k))) $err[] = "$l is not valid.";
    if (hr_date_ok($S('start_date')) && hr_date_ok($S('end_date'))) {
        if ($S('end_date') < $S('start_date')) $err[] = 'End date cannot be before the start date.';
        elseif (hr_days_between($S('start_date'), $S('end_date')) > 730) $err[] = 'An internship cannot be longer than 2 years.';
    }
    if ($S('start_date') !== '' && ($S('start_date') < '2000-01-01' || $S('start_date') > date('Y-m-d', strtotime('+3 years')))) $err[] = 'Start date looks wrong. Please check it.';
    if ($status !== 'Applied' && (!hr_date_ok($S('start_date')) || !hr_date_ok($S('end_date')))) $err[] = 'Start and end dates are required once the intern is Selected.';
    if ($S('joining_date') !== '' && hr_date_ok($S('joining_date')) && $S('joining_date') > date('Y-m-d') && in_array($status, ['Active', 'Extended', 'Completed'], true)) $err[] = 'The joining date cannot be in the future for an active intern.';
    if (($f['stipend'] ?? '') !== '') { $n = hr_num($f['stipend']); if ($n === null || $n < 0 || $n > 1000000) $err[] = 'Stipend must be a number (0 or more).'; }
    // duplicates: other interns, and employees (other than the linked row)
    $emp = $id > 0 ? (int)hr_val($conn, "SELECT employee_id FROM hrm_interns WHERE id = ?", 'i', [$id]) : 0;
    if ($S('email') !== '') {
        if (hr_val($conn, "SELECT id FROM hrm_interns WHERE email = ? AND id <> ? LIMIT 1", 'si', [$S('email'), $id])) $err[] = 'Another intern already uses this email address.';
        elseif (hr_val($conn, "SELECT id FROM hrm_employees WHERE email = ? AND id <> ? LIMIT 1", 'si', [$S('email'), $emp])) $err[] = 'An employee already uses this email address.';
    }
    if (hr_phone_ok($S('phone'))) {
        if (hr_val($conn, "SELECT id FROM hrm_interns WHERE phone = ? AND id <> ? LIMIT 1", 'si', [$S('phone'), $id])) $err[] = 'Another intern already uses this phone number.';
        elseif (hr_val($conn, "SELECT id FROM hrm_employees WHERE mobile = ? AND id <> ? LIMIT 1", 'si', [$S('phone'), $emp])) $err[] = 'An employee already uses this phone number.';
    }
    return $err;
}

// ---------------------------------------------------------------- linked employee record (the bridge to letters / ID card / documents)
function hr_intern_designation_id($conn) {
    $id = (int)hr_val($conn, "SELECT id FROM hrm_designations WHERE name = 'Intern' ORDER BY department_id IS NULL DESC, id LIMIT 1");
    if ($id) return $id;
    return hr_exec($conn, "INSERT INTO hrm_designations (name, department_id, description) VALUES ('Intern', NULL, 'Internship (HR > Interns)')") !== false ? (int)$GLOBALS['hr_insert_id'] : null;
}
// Creates the Intern employee row once (returns employee id or null)
function hr_intern_ensure_employee($conn, $in) {
    if (!empty($in['employee_id'])) return (int)$in['employee_id'];
    $code = hr_generate_employee_id($conn);
    if (!$code) return null;
    $photo = $in['photo'] ? hr_copy_file($in['photo']) : null;
    $row = ['emp_code' => $code, 'employee_type' => 'Intern', 'full_name' => $in['full_name'], 'photo' => $photo, 'mobile' => $in['phone'], 'email' => $in['email'] ?: null,
            'joining_date' => $in['joining_date'] ?: ($in['start_date'] ?: date('Y-m-d')), 'department_id' => $in['department_id'] ?: null, 'designation_id' => hr_intern_designation_id($conn),
            'reporting_manager_id' => $in['mentor_id'] ?: null, 'employment_type' => 'Intern', 'work_location' => null, 'status' => 'Offer Pending'];
    if (hr_exec($conn, "INSERT INTO hrm_employees (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", str_repeat('s', count($row)), array_values($row)) === false) {
        if ($photo) hr_delete_file($photo);
        return null;
    }
    $empId = (int)$GLOBALS['hr_insert_id'];
    if (hr_exec($conn, "UPDATE hrm_interns SET employee_id = ? WHERE id = ? AND employee_id IS NULL", 'ii', [$empId, (int)$in['id']]) < 1) return null;
    hr_log_emp($conn, 'Employee Created', $empId, $code . ' ' . $in['full_name'] . ' (Intern ' . $in['intern_code'] . ', linked from HR > Interns)');
    return $empId;
}
function hr_intern_sync_employee($conn, $in) {
    if (empty($in['employee_id'])) return;
    hr_exec($conn, "UPDATE hrm_employees SET full_name = ?, mobile = ?, email = ?, department_id = ?, reporting_manager_id = ?, joining_date = ? WHERE id = ?",
        'sssiisi', [$in['full_name'], $in['phone'], $in['email'] ?: null, $in['department_id'] ?: null, $in['mentor_id'] ?: null, $in['joining_date'] ?: ($in['start_date'] ?: date('Y-m-d')), (int)$in['employee_id']]);
}

// ---------------------------------------------------------------- create / update. Returns [errors, id]
function hr_intern_save($conn, $existing, $f, $canStipend) {
    $id = $existing ? (int)$existing['id'] : 0;
    $status = $existing ? $existing['status'] : 'Applied';
    $err = hr_intern_validate($conn, $f, $id, $status);
    if ($err) return [$err, $id];
    $v = [];
    foreach (array_keys(hr_intern_cols()) as $c) {
        $x = $f[$c] ?? '';
        if (in_array($c, ['department_id', 'mentor_id'], true)) $x = (int)$x > 0 ? (int)$x : null; elseif (in_array($c, ['full_name', 'phone', 'internship_role', 'work_mode'], true)) { } else $x = $x === '' ? null : $x;
        $v[$c] = $x;
    }
    if ($canStipend) $v['stipend'] = ($f['stipend'] ?? '') === '' ? '0' : (string)hr_num($f['stipend']);
    if ($id > 0) {
        $changedEnd = $existing['status'] !== 'Applied' && (string)$existing['end_date'] !== (string)$v['end_date'];
        if ($changedEnd && !in_array($existing['status'], ['Selected', 'Offer Issued', 'Joining Pending'], true)) { $v['end_date'] = $existing['end_date']; }   // after joining the end date changes only through "Extend"
        $sets = []; $params = [];
        foreach ($v as $c => $x) { $sets[] = "$c = ?"; $params[] = $x; }
        $params[] = $id;
        if (hr_exec($conn, "UPDATE hrm_interns SET " . implode(', ', $sets) . " WHERE id = ?", str_repeat('s', count($v)) . 'i', $params) === false)
            return [[(int)$GLOBALS['hr_errno'] === 1062 ? 'Another intern already uses this email or phone number.' : 'Could not save the intern. Please try again.'], $id];
        if (in_array($existing['status'], ['Selected', 'Offer Issued', 'Joining Pending'], true)) hr_exec($conn, "UPDATE hrm_interns SET original_end_date = end_date WHERE id = ?", 'i', [$id]);
        $in = hr_intern_get($conn, $id); hr_intern_sync_employee($conn, $in);
        hr_intern_log($conn, 'Intern Updated', $in, 'Details edited');
        return [[], $id];
    }
    $newId = 0; $code = '';
    for ($try = 0; $try < 4 && !$newId; $try++) {
        $n = hr_seq_next($conn, 'intern_' . date('Y'));
        if (!$n) break;
        $code = 'INT-' . date('Y') . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        $row = ['intern_code' => $code] + $v + ['status' => 'Applied', 'created_by' => hr_actor()];
        $r = hr_exec($conn, "INSERT INTO hrm_interns (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", str_repeat('s', count($row)), array_values($row));
        if ($r !== false) $newId = (int)$GLOBALS['hr_insert_id']; elseif ((int)$GLOBALS['hr_errno'] !== 1062) break;
        elseif (hr_val($conn, "SELECT id FROM hrm_interns WHERE phone = ? OR (email IS NOT NULL AND email = ?) LIMIT 1", 'ss', [(string)$v['phone'], (string)$v['email']])) return [['An intern with this email or phone already exists.'], 0];   // otherwise the clash was the code: retry
    }
    if (!$newId) return [['Could not create the intern. Please try again.'], 0];
    $in = hr_intern_get($conn, $newId);
    hr_intern_hist($conn, $newId, 'Created', ['to' => 'Applied']);
    hr_intern_log($conn, 'Intern Created', $in);
    return [[], $newId];
}
function hr_intern_set_photo($conn, $id, $file) {
    $in = hr_intern_get($conn, $id);
    if (!$in) return 'Intern not found.';
    $up = hr_store_upload($file, 'photo');
    if ($up === null) return null;
    if (isset($up['error'])) return $up['error'];
    if (hr_exec($conn, "UPDATE hrm_interns SET photo = ? WHERE id = ?", 'si', [$up['path'], (int)$id]) === false) { hr_delete_file($up['path']); return 'Could not save the photo.'; }
    if ($in['photo']) hr_delete_file($in['photo']);
    if ($in['employee_id'] && ($np = hr_copy_file($up['path']))) {
        $old = hr_val($conn, "SELECT photo FROM hrm_employees WHERE id = ?", 'i', [(int)$in['employee_id']]);
        if (hr_exec($conn, "UPDATE hrm_employees SET photo = ? WHERE id = ?", 'si', [$np, (int)$in['employee_id']]) !== false) { if ($old) hr_delete_file($old); } else hr_delete_file($np);
    }
    return null;
}

// ---------------------------------------------------------------- status changes. $o = ['date' => ..., 'reason' => ..., 'remarks' => ...]. Returns null or an error message.
function hr_intern_change_status($conn, $id, $to, $o = []) {
    $in = hr_intern_get($conn, $id);
    if (!$in) return 'Intern not found.';
    $from = $in['status'];
    if (!in_array($to, hr_intern_next($from), true)) return "An intern cannot move from \"$from\" to \"$to\".";
    $date = trim((string)($o['date'] ?? '')); $reason = mb_substr(trim((string)($o['reason'] ?? '')), 0, 300);
    $needDates = $to !== 'Terminated';
    if ($needDates && (!hr_date_ok((string)$in['start_date']) || !hr_date_ok((string)$in['end_date']))) return 'Set the internship start and end dates (Edit) first.';
    $empId = (int)$in['employee_id']; $upd = ['status' => $to];

    if ($to === 'Selected') {
        if (!$empId && !hr_intern_ensure_employee($conn, $in)) return 'Could not create the linked employee record.';
    } elseif ($to === 'Offer Issued') {
        if (!$empId) $empId = (int)hr_intern_ensure_employee($conn, $in);
        if (!$empId) return 'Could not create the linked employee record.';
        if (!hr_onb_active_letter($conn, $empId, 'offer') && !hr_onb_has_upload($conn, $empId, 'Offer Letter')) return 'Create and issue the internship offer letter first (or upload the signed offer in Documents).';
    } elseif ($to === 'Joining Pending') {
        if (!$empId) $empId = (int)hr_intern_ensure_employee($conn, $in);
        if (!$empId) return 'Could not create the linked employee record.';
        $e = hrl_employee($conn, $empId);
        if (hr_onb_index(hr_onb_effective($e)) < hr_onb_index('Offer Accepted')) {
            if (!hr_date_ok($date)) return 'Enter the date the intern accepted the offer.';
            if ($m = hr_onb_accept_offer($conn, $empId, $date)) return $m;
        }
        if ($m = hr_onb_to_joining_pending($conn, $empId)) return $m;
    } elseif ($to === 'Active') {
        if (!$empId) return 'Move the intern through Selected / Joining Pending first.';
        $jd = hr_date_ok($date) ? $date : ($in['joining_date'] ?: $in['start_date']);
        if (!hr_date_ok((string)$jd) || $jd > date('Y-m-d')) return 'Enter a joining date that is not in the future.';
        if ($jd < $in['start_date'] && $jd < date('Y-m-d', strtotime($in['start_date'] . ' -30 days'))) return 'The joining date is more than 30 days before the internship start date.';
        hr_exec($conn, "UPDATE hrm_employees SET joining_date = ? WHERE id = ?", 'si', [$jd, $empId]);
        if ($m = hr_onb_mark_joined($conn, $empId)) return $m;
        $upd['joining_date'] = $jd;
    } elseif ($to === 'Completed') {
        $cd = hr_date_ok($date) ? $date : date('Y-m-d');
        if ($cd < $in['start_date']) return 'The completion date cannot be before the start date.';
        if ($cd > date('Y-m-d', strtotime('+7 days'))) return 'The completion date cannot be more than a week in the future.';
        $upd['completion_date'] = $cd;
        if ($empId && ($m = hr_change_status($conn, $empId, 'Inactive', 'Internship completed'))) return $m;
        hr_intern_close_card($conn, $empId);
    } elseif ($to === 'Terminated') {
        if (mb_strlen($reason) < 5) return 'Please give a reason for terminating (at least 5 characters).';
        if ($empId && ($m = hr_change_status($conn, $empId, 'Terminated', 'Internship terminated: ' . $reason))) return $m;
        hr_intern_close_card($conn, $empId);
        $upd['completion_date'] = date('Y-m-d');
    }
    $sets = []; $params = [];
    foreach ($upd as $c => $x) { $sets[] = "$c = ?"; $params[] = $x; }
    $params[] = (int)$id; $params[] = $from;
    $r = hr_exec($conn, "UPDATE hrm_interns SET " . implode(', ', $sets) . " WHERE id = ? AND status = ?", str_repeat('s', count($upd)) . 'is', $params);
    if ($r === false || $r < 1) return 'Could not change the status (it may have been changed by someone else).';
    hr_intern_hist($conn, (int)$id, $to === 'Completed' ? 'Completed' : ($to === 'Terminated' ? 'Terminated' : 'Status Changed'), ['from' => $from, 'to' => $to, 'reason' => $reason !== '' ? $reason : null, 'remarks' => trim((string)($o['remarks'] ?? '')) ?: null]);
    $in2 = hr_intern_get($conn, $id);
    hr_intern_log($conn, $to === 'Completed' ? 'Internship Completed' : ($to === 'Terminated' ? 'Internship Terminated' : 'Intern Updated'), $in2, "Status $from -> $to" . ($reason !== '' ? '. Reason: ' . $reason : ''));
    return null;
}
function hr_intern_close_card($conn, $empId) {
    if ($empId && hr_table_exists($conn, 'hrm_id_cards')) hr_idcard_cancel($conn, (int)$empId);
}
// Extend: stores old + new end date (history), status becomes Extended
function hr_intern_extend($conn, $id, $newEnd, $reason, $remarks) {
    $in = hr_intern_get($conn, $id);
    if (!$in) return 'Intern not found.';
    if (!in_array($in['status'], ['Active', 'Extended'], true)) return 'Only an active intern can be extended.';
    $reason = mb_substr(trim($reason), 0, 300);
    if (!hr_date_ok($newEnd) || $newEnd <= $in['end_date']) return 'The new end date must be after the current end date (' . hr_fmt_date($in['end_date']) . ').';
    if (hr_days_between($in['start_date'], $newEnd) > 730) return 'An internship cannot be longer than 2 years in total.';
    if (mb_strlen($reason) < 5) return 'Please give a reason for the extension (at least 5 characters).';
    $r = hr_exec($conn, "UPDATE hrm_interns SET end_date = ?, original_end_date = COALESCE(original_end_date, ?), status = 'Extended' WHERE id = ? AND status IN ('Active', 'Extended')", 'ssi', [$newEnd, $in['end_date'], (int)$id]);
    if ($r === false || $r < 1) return 'Could not extend the internship.';
    hr_intern_hist($conn, (int)$id, 'Extended', ['from' => $in['status'], 'to' => 'Extended', 'old_end' => $in['end_date'], 'new_end' => $newEnd, 'reason' => $reason, 'remarks' => mb_substr(trim($remarks), 0, 500) ?: null]);
    hr_intern_log($conn, 'Internship Extended', $in, 'End date ' . hr_fmt_date($in['end_date']) . ' -> ' . hr_fmt_date($newEnd) . '. Reason: ' . $reason);
    return null;
}
function hr_intern_add_evaluation($conn, $id, $p) {
    $in = hr_intern_get($conn, $id);
    if (!$in) return 'Intern not found.';
    if (!in_array($in['status'], ['Active', 'Extended', 'Completed'], true)) return 'Evaluations are for interns who have joined.';
    $r = [];
    foreach (['technical', 'communication', 'punctuality', 'teamwork'] as $k) { $n = (int)($p[$k] ?? 0); if ($n < 1 || $n > 5) return 'Every rating must be between 1 and 5.'; $r[$k] = $n; }
    $on = (string)($p['evaluated_on'] ?? '');
    if (!hr_date_ok($on) || $on > date('Y-m-d') || $on < $in['start_date']) return 'Enter a valid evaluation date (not before the start, not in the future).';
    $rec = (string)($p['recommendation'] ?? '');
    if (!in_array($rec, ['Recommend certificate', 'Extend internship', 'Not recommended'], true)) return 'Select a recommendation.';
    $c = mb_substr(trim((string)($p['comments'] ?? '')), 0, 1000);
    if (hr_exec($conn, "INSERT INTO hrm_internship_evaluations (intern_id, evaluated_on, evaluator, technical, communication, punctuality, teamwork, recommendation, comments) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'issiiiiss', [(int)$id, $on, hr_actor(), $r['technical'], $r['communication'], $r['punctuality'], $r['teamwork'], $rec, $c !== '' ? $c : null]) === false) return 'Could not save the evaluation.';
    hr_intern_hist($conn, (int)$id, 'Evaluation', ['remarks' => $rec . ' (avg ' . round(array_sum($r) / 4, 1) . '/5)']);
    hr_intern_log($conn, 'Intern Updated', $in, 'Evaluation added: ' . $rec);
    return null;
}
function hr_intern_delete($conn, $id) {
    $in = hr_intern_get($conn, $id);
    if (!$in) return 'Intern not found.';
    if ($in['employee_id']) {
        if (hr_val($conn, "SELECT id FROM hrm_documents WHERE employee_id = ? LIMIT 1", 'i', [(int)$in['employee_id']])) return 'This intern has letters on record and cannot be deleted. Terminate the internship instead.';
        if (hr_table_exists($conn, 'hrm_id_cards') && hr_val($conn, "SELECT id FROM hrm_id_cards WHERE employee_id = ? LIMIT 1", 'i', [(int)$in['employee_id']])) return 'This intern has an ID card on record and cannot be deleted. Terminate the internship instead.';
    }
    if (!in_array($in['status'], ['Applied', 'Selected', 'Terminated'], true)) return 'Only interns who never joined (Applied / Selected) or were terminated can be deleted.';
    if ($in['employee_id'] && hr_val($conn, "SELECT id FROM hrm_payroll WHERE employee_id = ? LIMIT 1", 'i', [(int)$in['employee_id']])) return 'This intern has payroll records and cannot be deleted.';
    $conn->begin_transaction();
    $ok = hr_exec($conn, "DELETE FROM hrm_interns WHERE id = ?", 'i', [(int)$id]) !== false;
    if ($ok && $in['employee_id']) {
        $docs = hr_rows($conn, "SELECT file_path FROM hrm_employee_documents WHERE employee_id = ?", 'i', [(int)$in['employee_id']]);
        $ph = hr_val($conn, "SELECT photo FROM hrm_employees WHERE id = ?", 'i', [(int)$in['employee_id']]);
        $ok = hr_exec($conn, "DELETE FROM hrm_attendance WHERE employee_id = ?", 'i', [(int)$in['employee_id']]) !== false
           && hr_exec($conn, "DELETE FROM hrm_leave_requests WHERE employee_id = ?", 'i', [(int)$in['employee_id']]) !== false
           && hr_exec($conn, "DELETE FROM hrm_employee_documents WHERE employee_id = ?", 'i', [(int)$in['employee_id']]) !== false
           && hr_exec($conn, "DELETE FROM hrm_employees WHERE id = ?", 'i', [(int)$in['employee_id']]) !== false;
    }
    if (!$ok) { $conn->rollback(); return 'Could not delete the intern.'; }
    $conn->commit();
    if (!empty($docs)) foreach ($docs as $d) hr_delete_file($d['file_path']);
    if (!empty($ph)) hr_delete_file($ph);
    if ($in['photo']) hr_delete_file($in['photo']);
    hr_log($conn, 'Intern Deleted', (int)$in['id'], $in['intern_code'] . ' | ' . $in['full_name'], null, 'Intern');
    return null;
}
// certificate issued from certificates.php for this intern (matched on enrollment_id = intern code)
function hr_intern_certificate($conn, $in) {
    if (!hr_table_exists($conn, 'certificates')) return null;
    return hr_row($conn, "SELECT certificate_no, verification_id, status, issued_on FROM certificates WHERE enrollment_id = ? ORDER BY id DESC LIMIT 1", 's', [$in['intern_code']]);
}
