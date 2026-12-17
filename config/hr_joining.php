<?php
// HR > Joining Forms (v26). An employee data-collection form used during onboarding (NOT a letter).
//   Offer Letter -> Joining Form -> HR Verification -> Joining / Appointment Letter -> Employee ID -> Onboarding -> Employee Active
// A joining form is never the final employee record: when HR verifies it, the verified data is mapped into hrm_employees
// (the linked employee is UPDATED; a new employee is created only when none exists). One employee = one joining form (UNIQUE employee_id).
// Loaded from config/hr.php. Uses hr_can(), hr_exec()/hr_row() (prepared statements), hr_log(), hr_store_upload(), the onboarding functions.

function hr_jf_statuses() { global $HR; return $HR['jf_status']; }
// Allowed status moves (anything else is refused)
function hr_jf_next($from) {
    return ['Draft' => ['Submitted'], 'Submitted' => ['Under Review', 'Verified', 'Rejected'], 'Under Review' => ['Verified', 'Rejected'],
            'Rejected' => ['Submitted'], 'Verified' => ['Completed'], 'Completed' => []][$from] ?? [];
}
function hr_jf_editable($status) { return in_array($status, ['Draft', 'Rejected'], true); }

// Document checklist: key => [label, required, employee document type it becomes after verification, sensitive]
function hr_jf_doc_defs() {
    return [
        'aadhaar'    => ['Aadhaar',                 true,  'Aadhaar',                       true],
        'pan'        => ['PAN',                     true,  'PAN',                           true],
        'photo'      => ['Photograph',              true,  null,                            false],   // becomes the employee profile photo
        'resume'     => ['Resume',                  true,  'Resume',                        false],
        'education'  => ['Education Certificate',   true,  'Educational Documents',         false],
        'experience' => ['Experience Certificate',  false, 'Previous Experience Documents', false],   // required only for "Experienced"
        'bank_proof' => ['Bank Proof',              true,  'Other Documents',               true],
        'other'      => ['Other Documents',         false, 'Other Documents',               false],
    ];
}
function hr_jf_doc_required($key, $form) {
    $d = hr_jf_doc_defs();
    if (!isset($d[$key])) return false;
    if ($key === 'experience') return ($form['exp_type'] ?? '') === 'Experienced';
    return (bool)$d[$key][1];
}

// column => max length. These are literal names; user input never reaches a column name.
function hr_jf_text_cols() {
    return ['full_name' => 120, 'parent_name' => 120, 'dob' => 10, 'gender' => 10, 'mobile' => 20, 'email' => 150,
            'current_address' => 300, 'permanent_address' => 300, 'city' => 80, 'state' => 80, 'pincode' => 10,
            'em_name' => 120, 'em_relation' => 40, 'em_phone' => 20, 'em_address' => 300,
            'edu_qualification' => 80, 'edu_university' => 150, 'edu_passing_year' => 4, 'edu_details' => 500,
            'exp_type' => 12, 'prev_company' => 150, 'prev_designation' => 100, 'prev_experience' => 60,
            'joining_date' => 10, 'department_id' => 10, 'designation_id' => 10, 'reporting_manager_id' => 10,
            'employment_type' => 20, 'employee_type' => 20, 'work_location' => 100, 'work_mode' => 10,
            'probation_months' => 3, 'notice_period_days' => 3, 'signature_name' => 120, 'signature_date' => 10];
}
function hr_jf_sens_cols() { return ['pan_no' => 10, 'aadhaar_no' => 14, 'uan_no' => 20, 'esi_no' => 25, 'bank_holder' => 120, 'bank_name' => 100, 'bank_account' => 30, 'bank_ifsc' => 12, 'bank_branch' => 100]; }

function hr_jf_blank() {
    $f = array_fill_keys(array_merge(array_keys(hr_jf_text_cols()), array_keys(hr_jf_sens_cols()), ['prev_salary', 'employee_id', 'hr_remarks']), '');
    $f['exp_type'] = 'Fresher'; $f['employment_type'] = 'Full Time'; $f['employee_type'] = 'Employee'; $f['work_mode'] = 'Onsite';
    $f['probation_applicable'] = 0; $f['declaration_accepted'] = 0; $f['terms_accepted'] = 0;
    return $f;
}
// Pre-fill a NEW form from an employee that already exists (e.g. created at the offer-letter stage)
function hr_jf_from_employee($e) {
    $f = hr_jf_blank();
    $map = ['full_name' => 'full_name', 'parent_name' => 'parent_name', 'dob' => 'dob', 'gender' => 'gender', 'mobile' => 'mobile', 'email' => 'email', 'current_address' => 'current_address',
            'permanent_address' => 'permanent_address', 'city' => 'city', 'state' => 'state', 'pincode' => 'pincode', 'em_name' => 'emergency_name', 'em_relation' => 'emergency_relation',
            'em_phone' => 'emergency_phone', 'joining_date' => 'joining_date', 'department_id' => 'department_id', 'designation_id' => 'designation_id', 'reporting_manager_id' => 'reporting_manager_id',
            'employment_type' => 'employment_type', 'employee_type' => 'employee_type', 'work_location' => 'work_location', 'notice_period_days' => 'notice_period_days',
            'probation_months' => 'probation_months'];
    foreach ($map as $k => $c) if (isset($e[$c]) && $e[$c] !== null) $f[$k] = (string)$e[$c];
    $f['probation_applicable'] = (int)($e['probation_applicable'] ?? 0);
    $f['employee_id'] = (string)$e['id'];
    return $f;
}

// ---------------------------------------------------------------- reading
function hr_jf_get($conn, $id) { return hr_row($conn, "SELECT * FROM hrm_joining_forms WHERE id = ?", 'i', [(int)$id]); }
function hr_jf_by_employee($conn, $empId) { return hr_row($conn, "SELECT * FROM hrm_joining_forms WHERE employee_id = ?", 'i', [(int)$empId]); }
function hr_jf_docs($conn, $id) {
    $out = [];
    foreach (hr_rows($conn, "SELECT * FROM hrm_joining_form_documents WHERE joining_form_id = ?", 'i', [(int)$id]) as $r) $out[$r['doc_key']] = $r;
    return $out;
}
// Used by the onboarding checklist. null unless the employee's form is Verified / Completed; then the status text or the 0/1 flag.
function hr_jf_flag($conn, $empId, $col) {
    if (!in_array($col, ['status', 'identity_verified', 'bank_verified', 'documents_verified'], true) || !hr_table_exists($conn, 'hrm_joining_forms')) return null;
    $r = hr_row($conn, "SELECT status, identity_verified, bank_verified, documents_verified FROM hrm_joining_forms WHERE employee_id = ?", 'i', [(int)$empId]);
    if (!$r || !in_array($r['status'], ['Verified', 'Completed'], true)) return null;
    return $col === 'status' ? $r['status'] : (int)$r[$col];
}
function hr_jf_log($conn, $action, $form, $extra = '') {
    $empId = !empty($form['employee_id']) ? (int)$form['employee_id'] : null;
    hr_log($conn, $action, (int)$form['id'], trim($form['form_no'] . ' | ' . $form['full_name'] . ($extra !== '' ? ' | ' . $extra : '')), $empId, 'Joining Form');
}

// ---------------------------------------------------------------- reading the POST (what the user may not edit keeps its stored value)
function hr_jf_read_post($stored, $canSens, $canSalary) {
    $f = $stored;
    foreach (hr_jf_text_cols() as $c => $max) $f[$c] = hr_in($c, $max);
    foreach (hr_jf_sens_cols() as $c => $max) if ($canSens) $f[$c] = hr_in($c, $max);
    if ($canSalary) $f['prev_salary'] = hr_in('prev_salary', 14);
    $f['employee_id'] = (string)(int)($_POST['employee_id'] ?? 0) === '0' ? '' : (string)(int)$_POST['employee_id'];
    foreach (['probation_applicable', 'declaration_accepted', 'terms_accepted'] as $c) $f[$c] = (($_POST[$c] ?? '0') === '1') ? 1 : 0;
    // normalisation (same rules as the employee form)
    foreach (['mobile', 'em_phone'] as $c) $f[$c] = hr_clean_phone($f[$c]);
    $f['pan_no'] = strtoupper(str_replace(' ', '', (string)$f['pan_no']));
    $f['aadhaar_no'] = preg_replace('/\D/', '', (string)$f['aadhaar_no']);
    $f['bank_ifsc'] = strtoupper(str_replace(' ', '', (string)$f['bank_ifsc']));
    $f['bank_account'] = preg_replace('/\s+/', '', (string)$f['bank_account']);
    $f['uan_no'] = preg_replace('/\s+/', '', (string)$f['uan_no']);
    $f['esi_no'] = preg_replace('/\s+/', '', (string)$f['esi_no']);
    if ($f['exp_type'] === 'Fresher') { $f['prev_company'] = $f['prev_designation'] = $f['prev_experience'] = ''; if ($canSalary) $f['prev_salary'] = ''; }
    if (!$f['probation_applicable']) $f['probation_months'] = '';
    return $f;
}

// ---------------------------------------------------------------- validation
// $level 'save' = formats + duplicates (a draft may be incomplete); 'submit' = everything a complete form needs.
// $docs = rows of hr_jf_docs(). Returns a list of error messages.
function hr_jf_validate($conn, $f, $id, $level, $docs = []) {
    global $HR;
    $err = []; $today = date('Y-m-d'); $year = (int)date('Y');
    $S = function ($k) use ($f) { return trim((string)($f[$k] ?? '')); };
    // --- always
    if ($S('full_name') === '') $err[] = 'Full name is required.'; elseif (mb_strlen($S('full_name')) < 2) $err[] = 'Full name is too short.';
    if (!hr_phone_ok($S('mobile'))) $err[] = 'Enter a valid mobile number (10-15 digits).';
    if ($S('email') !== '' && !filter_var($S('email'), FILTER_VALIDATE_EMAIL)) $err[] = 'Enter a valid email address.';
    if ($S('em_phone') !== '' && !hr_phone_ok($S('em_phone'))) $err[] = 'Emergency contact number is not valid (10-15 digits).';
    if ($S('gender') !== '' && !in_array($S('gender'), $HR['genders'], true)) $err[] = 'Invalid gender.';
    if ($S('dob') !== '') {
        if (!hr_date_ok($S('dob')) || $S('dob') > $today) $err[] = 'Date of birth is not valid.';
        elseif ($S('dob') > date('Y-m-d', strtotime('-14 years'))) $err[] = 'The person must be at least 14 years old.';
    }
    if ($S('pincode') !== '' && !preg_match('/^\d{6}$/', $S('pincode'))) $err[] = 'PIN code must be 6 digits.';
    if ($S('pan_no') !== '' && !preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $S('pan_no'))) $err[] = 'PAN must look like ABCDE1234F.';
    if ($S('aadhaar_no') !== '' && !preg_match('/^\d{12}$/', $S('aadhaar_no'))) $err[] = 'Aadhaar number must be 12 digits.';
    if ($S('uan_no') !== '' && !preg_match('/^\d{12}$/', $S('uan_no'))) $err[] = 'UAN must be 12 digits.';
    if ($S('esi_no') !== '' && !preg_match('/^\d{10,17}$/', $S('esi_no'))) $err[] = 'ESI number must be 10-17 digits.';
    if ($S('bank_ifsc') !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $S('bank_ifsc'))) $err[] = 'IFSC must look like SBIN0001234.';
    if ($S('bank_account') !== '' && !preg_match('/^\d{6,20}$/', $S('bank_account'))) $err[] = 'Account number must be 6-20 digits.';
    if ($S('bank_account') !== '' && $S('bank_holder') === '') $err[] = 'Enter the account holder name for the bank account.';
    if ($S('edu_passing_year') !== '' && (!preg_match('/^\d{4}$/', $S('edu_passing_year')) || (int)$S('edu_passing_year') < 1950 || (int)$S('edu_passing_year') > $year + 5)) $err[] = 'Passing year is not valid.';
    if (!in_array($S('exp_type'), $HR['exp_types'], true)) $err[] = 'Select Fresher or Experienced.';
    if ($S('prev_salary') !== '') { $n = hr_num($S('prev_salary')); if ($n === null || $n < 0 || $n > 99999999) $err[] = 'Previous salary must be a number (0 or more).'; }
    if (!in_array($S('employment_type'), $HR['emp_types'], true)) $err[] = 'Select a valid employment type.';
    if (!in_array($S('employee_type'), $HR['employee_types'], true)) $err[] = 'Select a valid employee type.';
    if (!in_array($S('work_mode'), $HR['work_modes'], true)) $err[] = 'Select a valid work mode.';
    if ($S('joining_date') !== '') {
        if (!hr_date_ok($S('joining_date')) || $S('joining_date') < '1990-01-01' || $S('joining_date') > date('Y-m-d', strtotime('+2 years'))) $err[] = 'Joining date looks wrong. Please check it.';
        elseif ($S('dob') !== '' && hr_date_ok($S('dob')) && $S('joining_date') <= $S('dob')) $err[] = 'Joining date must be after the date of birth.';
    }
    if ($S('notice_period_days') !== '' && (!ctype_digit($S('notice_period_days')) || (int)$S('notice_period_days') > 365)) $err[] = 'Notice period must be a number of days (0-365).';
    if (!empty($f['probation_applicable']) && ($S('probation_months') === '' || !ctype_digit($S('probation_months')) || (int)$S('probation_months') < 1 || (int)$S('probation_months') > 24)) $err[] = 'Probation duration must be between 1 and 24 months.';
    if ($S('signature_date') !== '' && (!hr_date_ok($S('signature_date')) || $S('signature_date') > $today)) $err[] = 'Signature date is not valid (it cannot be in the future).';
    // department / designation / manager must exist; the designation must belong to the department when it is tied to one
    $deptId = (int)$S('department_id'); $desId = (int)$S('designation_id'); $mgrId = (int)$S('reporting_manager_id'); $empId = (int)$S('employee_id');
    $old = $id > 0 ? hr_jf_get($conn, $id) : null;
    if ($deptId > 0) { $d = hr_row($conn, "SELECT is_active FROM hrm_departments WHERE id = ?", 'i', [$deptId]);
        if (!$d) $err[] = 'Selected department does not exist.'; elseif (!(int)$d['is_active'] && (int)($old['department_id'] ?? 0) !== $deptId) $err[] = 'The selected department is inactive.'; }
    if ($desId > 0) { $g = hr_row($conn, "SELECT department_id, is_active FROM hrm_designations WHERE id = ?", 'i', [$desId]);
        if (!$g) $err[] = 'Selected designation does not exist.';
        else { if ($g['department_id'] !== null && (int)$g['department_id'] !== $deptId) $err[] = 'The selected designation does not belong to the selected department.';
               if (!(int)$g['is_active'] && (int)($old['designation_id'] ?? 0) !== $desId) $err[] = 'The selected designation is inactive.'; } }
    if ($mgrId > 0) { $m = hr_row($conn, "SELECT status FROM hrm_employees WHERE id = ?", 'i', [$mgrId]);
        if (!$m) $err[] = 'Selected reporting manager does not exist.';
        elseif ($empId > 0 && $mgrId === $empId) $err[] = 'An employee cannot report to themselves.';
        elseif (!in_array($m['status'], hr_working_statuses(), true) && (int)($old['reporting_manager_id'] ?? 0) !== $mgrId) $err[] = 'The reporting manager must be a currently active employee.';
        elseif ($empId > 0 && hr_manager_cycle($conn, $empId, $mgrId)) $err[] = 'This reporting manager already reports (directly or indirectly) to this employee.'; }
    // --- duplicates (joining forms + employees)
    $err = array_merge($err, hr_jf_duplicates($conn, $f, $id));

    if ($level === 'submit') {
        $need = ['full_name' => 'Full name', 'parent_name' => "Father's / Mother's name", 'dob' => 'Date of birth', 'gender' => 'Gender', 'mobile' => 'Mobile number', 'email' => 'Email',
                 'current_address' => 'Current address', 'permanent_address' => 'Permanent address', 'city' => 'City', 'state' => 'State', 'pincode' => 'PIN code',
                 'em_name' => 'Emergency contact name', 'em_relation' => 'Emergency contact relationship', 'em_phone' => 'Emergency contact number', 'em_address' => 'Emergency contact address',
                 'pan_no' => 'PAN', 'aadhaar_no' => 'Aadhaar number',
                 'edu_qualification' => 'Highest qualification', 'edu_university' => 'University / board', 'edu_passing_year' => 'Passing year',
                 'joining_date' => 'Joining date', 'department_id' => 'Department', 'designation_id' => 'Designation', 'employment_type' => 'Employment type', 'employee_type' => 'Employee type',
                 'work_location' => 'Work location', 'work_mode' => 'Work mode', 'notice_period_days' => 'Notice period',
                 'bank_holder' => 'Account holder name', 'bank_name' => 'Bank name', 'bank_account' => 'Account number', 'bank_ifsc' => 'IFSC', 'bank_branch' => 'Bank branch'];
        if (($f['exp_type'] ?? '') === 'Experienced') $need += ['prev_company' => 'Previous company', 'prev_designation' => 'Previous designation', 'prev_experience' => 'Previous experience'];
        foreach ($need as $k => $label) if ($S($k) === '') $err[] = "$label is required.";
        if (empty($f['declaration_accepted'])) $err[] = 'The employee declaration must be accepted.';
        if (empty($f['terms_accepted'])) $err[] = 'The terms must be accepted.';
        if ($S('signature_name') === '' && empty($docs['signature'])) $err[] = 'The employee signature (typed name or signature image) is required.';
        foreach (hr_jf_doc_defs() as $k => $d) {
            if (!hr_jf_doc_required($k, $f)) continue;
            $row = $docs[$k] ?? null;
            if (!$row || !in_array($row['status'], ['Received', 'Verified'], true)) $err[] = $d[0] . ' has not been uploaded.';
        }
    }
    return array_values(array_unique($err));
}

// Duplicate prevention: another joining form, or an employee that is not the linked one (so a person is never created twice)
function hr_jf_duplicates($conn, $f, $id) {
    $err = []; $empId = (int)($f['employee_id'] ?? 0);
    $label = ['email' => 'email address', 'mobile' => 'mobile number', 'pan_no' => 'PAN', 'aadhaar_no' => 'Aadhaar number'];
    if ($empId > 0) {
        $e = hr_row($conn, "SELECT id, emp_code, status, employee_type FROM hrm_employees WHERE id = ?", 'i', [$empId]);
        if (!$e) $err[] = 'The selected existing employee does not exist.';
        else {
            if (hr_val($conn, "SELECT id FROM hrm_interns WHERE employee_id = ? LIMIT 1", 'i', [$empId])) $err[] = 'The selected record belongs to an intern (manage it under HR > Interns).';
            if (in_array($e['status'], ['Terminated', 'Inactive', 'Resigned'], true)) $err[] = 'The selected employee is ' . $e['status'] . '; a joining form cannot be linked to them.';
            $o = hr_row($conn, "SELECT id, form_no FROM hrm_joining_forms WHERE employee_id = ? AND id <> ? LIMIT 1", 'ii', [$empId, (int)$id]);
            if ($o) $err[] = 'This employee already has joining form ' . $o['form_no'] . '. One employee can have only one joining form.';
        }
    }
    foreach (['email', 'mobile'] as $c) {
        $v = trim((string)($f[$c] ?? '')); if ($v === '') continue;
        $o = hr_row($conn, "SELECT form_no FROM hrm_joining_forms WHERE $c = ? AND id <> ? LIMIT 1", 'si', [$v, (int)$id]);
        if ($o) $err[] = 'Another joining form (' . $o['form_no'] . ') already uses this ' . $label[$c] . '.';
    }
    foreach (['email', 'mobile', 'pan_no', 'aadhaar_no'] as $c) {
        $v = trim((string)($f[$c] ?? '')); if ($v === '') continue;
        $m = hr_row($conn, "SELECT emp_code, full_name FROM hrm_employees WHERE $c = ? AND id <> ? LIMIT 1", 'si', [$v, $empId]);
        if ($m) $err[] = $empId > 0 ? 'This ' . $label[$c] . ' is already used by another employee (' . $m['emp_code'] . ' ' . $m['full_name'] . ').'
                                    : 'An employee with this ' . $label[$c] . ' already exists (' . $m['emp_code'] . ' ' . $m['full_name'] . '). Choose that person under "Existing employee" to link this form instead of creating a duplicate.';
    }
    return $err;
}

// ---------------------------------------------------------------- save (create / update). Returns [errors, id]
function hr_jf_save($conn, $existing, $f, $canSens, $canSalary) {
    $id = $existing ? (int)$existing['id'] : 0;
    $err = hr_jf_validate($conn, $f, $id, 'save', $existing ? hr_jf_docs($conn, $id) : []);
    if ($err) return [$err, $id];
    $cols = array_merge(array_keys(hr_jf_text_cols()), ['probation_applicable', 'declaration_accepted', 'terms_accepted', 'employee_id']);
    if ($canSens) $cols = array_merge($cols, array_keys(hr_jf_sens_cols()));
    if ($canSalary) $cols[] = 'prev_salary';
    $v = [];
    foreach ($cols as $c) {
        $x = $f[$c] ?? '';
        if (in_array($c, ['department_id', 'designation_id', 'reporting_manager_id', 'employee_id'], true)) $x = (int)$x > 0 ? (int)$x : null;
        elseif (in_array($c, ['probation_applicable', 'declaration_accepted', 'terms_accepted'], true)) $x = (int)$x;
        elseif (in_array($c, ['exp_type', 'employment_type', 'employee_type', 'work_mode'], true)) { /* never empty (validated) */ }
        elseif ($c === 'prev_salary') $x = $x === '' ? null : (string)hr_num($x);
        else $x = $x === '' ? null : $x;
        $v[$c] = $x;
    }
    if ($id > 0) {
        $sets = []; $params = [];
        foreach ($v as $c => $x) { $sets[] = "$c = ?"; $params[] = $x; }
        $params[] = $id;
        if (hr_exec($conn, "UPDATE hrm_joining_forms SET " . implode(', ', $sets) . " WHERE id = ?", str_repeat('s', count($v)) . 'i', $params) === false)
            return [[(int)$GLOBALS['hr_errno'] === 1062 ? 'This employee already has another joining form.' : 'Could not save the joining form. Please try again.'], $id];
        hr_jf_log($conn, 'Joining Form Updated', ['id' => $id, 'form_no' => $existing['form_no'], 'full_name' => (string)$v['full_name'], 'employee_id' => $v['employee_id']]);
        return [[], $id];
    }
    $n = null; $newId = 0; $no = '';
    for ($try = 0; $try < 4 && !$newId; $try++) {
        $n = hr_seq_next($conn, 'jf_' . date('Y'));
        if (!$n) break;
        $no = 'JF-' . date('Y') . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        $row = ['form_no' => $no] + $v + ['created_by' => hr_actor()];
        $r = hr_exec($conn, "INSERT INTO hrm_joining_forms (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", str_repeat('s', count($row)), array_values($row));
        if ($r !== false) $newId = (int)$GLOBALS['hr_insert_id'];
        elseif ((int)$GLOBALS['hr_errno'] !== 1062) break;
        elseif (!empty($v['employee_id']) && hr_val($conn, "SELECT id FROM hrm_joining_forms WHERE employee_id = ? LIMIT 1", 'i', [(int)$v['employee_id']])) return [['This employee already has a joining form.'], 0];
    }
    if (!$newId) return [['Could not create the joining form. Please try again.'], 0];
    hr_jf_log($conn, 'Joining Form Created', ['id' => $newId, 'form_no' => $no, 'full_name' => (string)$v['full_name'], 'employee_id' => $v['employee_id']]);
    return [[], $newId];
}

// ---------------------------------------------------------------- documents
// $key in hr_jf_doc_defs() or 'signature'. $file = $_FILES[...]. Returns null on success or an error message.
function hr_jf_doc_upload($conn, $formId, $key, $file) {
    $form = hr_jf_get($conn, $formId);
    if (!$form) return 'Joining form not found.';
    if (!isset(hr_jf_doc_defs()[$key]) && $key !== 'signature') return 'Unknown document type.';
    $up = hr_store_upload($file, ($key === 'photo' || $key === 'signature') ? 'photo' : 'doc');     // checks real file type + size
    if ($up === null) return 'Choose a file to upload.';
    if (isset($up['error'])) return $up['error'];
    $old = hr_row($conn, "SELECT file_path FROM hrm_joining_form_documents WHERE joining_form_id = ? AND doc_key = ?", 'is', [(int)$formId, $key]);
    $r = hr_exec($conn, "INSERT INTO hrm_joining_form_documents (joining_form_id, doc_key, status, file_path, original_name, mime_type, file_size, remarks, verified_by, verified_at)
                         VALUES (?, ?, 'Received', ?, ?, ?, ?, NULL, NULL, NULL)
                         ON DUPLICATE KEY UPDATE status = 'Received', file_path = VALUES(file_path), original_name = VALUES(original_name), mime_type = VALUES(mime_type),
                         file_size = VALUES(file_size), remarks = NULL, verified_by = NULL, verified_at = NULL, uploaded_at = NOW()",
                 'issssi', [(int)$formId, $key, $up['path'], $up['orig'], $up['mime'], $up['size']]);
    if ($r === false) { hr_delete_file($up['path']); return 'Could not save the document.'; }
    if (!empty($old['file_path'])) hr_delete_file($old['file_path']);
    if ($key === 'photo') hr_exec($conn, "UPDATE hrm_joining_forms SET photo = ? WHERE id = ?", 'si', [$up['path'], (int)$formId]);
    hr_jf_log($conn, 'Joining Form Document Uploaded', $form, ($key === 'signature' ? 'Signature' : hr_jf_doc_defs()[$key][0]));
    return null;
}
function hr_jf_doc_remove($conn, $formId, $key) {
    $form = hr_jf_get($conn, $formId);
    $row = hr_row($conn, "SELECT id, file_path FROM hrm_joining_form_documents WHERE joining_form_id = ? AND doc_key = ?", 'is', [(int)$formId, $key]);
    if (!$form || !$row) return 'Document not found.';
    if (hr_exec($conn, "DELETE FROM hrm_joining_form_documents WHERE id = ?", 'i', [(int)$row['id']]) === false) return 'Could not remove the document.';
    if ($row['file_path']) hr_delete_file($row['file_path']);
    if ($key === 'photo') hr_exec($conn, "UPDATE hrm_joining_forms SET photo = NULL WHERE id = ?", 'i', [(int)$formId]);
    hr_jf_log($conn, 'Joining Form Document Removed', $form, $key === 'signature' ? 'Signature' : hr_jf_doc_defs()[$key][0]);
    return null;
}
// HR decision on one checklist item: Verified | Rejected (must be re-uploaded) | Not Applicable (optional items only)
function hr_jf_doc_decide($conn, $formId, $key, $decision, $remarks) {
    $form = hr_jf_get($conn, $formId);
    if (!$form) return 'Joining form not found.';
    if (!in_array($form['status'], ['Submitted', 'Under Review'], true)) return 'Documents can only be verified while the form is Submitted / Under Review.';
    if (!isset(hr_jf_doc_defs()[$key])) return 'Unknown document type.';
    if (!in_array($decision, ['Verified', 'Rejected', 'Not Applicable'], true)) return 'Invalid decision.';
    $remarks = mb_substr(trim($remarks), 0, 200);
    if ($decision === 'Rejected' && mb_strlen($remarks) < 3) return 'Please say why the document is rejected.';
    if ($decision === 'Not Applicable' && hr_jf_doc_required($key, $form)) return 'A required document cannot be marked Not Applicable.';
    $row = hr_row($conn, "SELECT id, file_path FROM hrm_joining_form_documents WHERE joining_form_id = ? AND doc_key = ?", 'is', [(int)$formId, $key]);
    if ($decision === 'Verified' && (!$row || !$row['file_path'])) return 'Nothing has been uploaded for this item yet.';
    if ($decision === 'Not Applicable' && $row && $row['file_path']) return 'A file is already uploaded for this item; remove it first.';
    $r = hr_exec($conn, "INSERT INTO hrm_joining_form_documents (joining_form_id, doc_key, status, remarks, verified_by, verified_at) VALUES (?, ?, ?, ?, ?, NOW())
                         ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), verified_by = VALUES(verified_by), verified_at = VALUES(verified_at)",
                 'issss', [(int)$formId, $key, $decision, $remarks !== '' ? $remarks : null, hr_actor()]);
    if ($r === false) return 'Could not save the decision.';
    hr_jf_log($conn, 'Joining Form Document ' . $decision, $form, hr_jf_doc_defs()[$key][0] . ($remarks !== '' ? ' - ' . $remarks : ''));
    return null;
}

// ---------------------------------------------------------------- workflow
// Draft / Rejected -> Submitted. Returns a list of errors (empty = submitted).
function hr_jf_submit($conn, $id) {
    $form = hr_jf_get($conn, $id);
    if (!$form) return ['Joining form not found.'];
    if (!in_array('Submitted', hr_jf_next($form['status']), true)) return ['This form is ' . $form['status'] . ' and cannot be submitted.'];
    $err = hr_jf_validate($conn, $form, (int)$id, 'submit', hr_jf_docs($conn, $id));
    if ($err) return $err;
    $r = hr_exec($conn, "UPDATE hrm_joining_forms SET status = 'Submitted', submitted_at = NOW(), submitted_by = ?, rejection_reason = NULL WHERE id = ? AND status IN ('Draft', 'Rejected')", 'si', [hr_actor(), (int)$id]);
    if ($r === false || $r < 1) return ['Could not submit the form. Please try again.'];
    hr_jf_log($conn, 'Joining Form Submitted', $form);
    return [];
}
function hr_jf_start_review($conn, $id) {
    $form = hr_jf_get($conn, $id);
    if (!$form) return 'Joining form not found.';
    if ($form['status'] !== 'Submitted') return 'Only a submitted form can be moved to review.';
    $r = hr_exec($conn, "UPDATE hrm_joining_forms SET status = 'Under Review', review_started_at = NOW(), review_started_by = ? WHERE id = ? AND status = 'Submitted'", 'si', [hr_actor(), (int)$id]);
    if ($r === false || $r < 1) return 'Could not start the review.';
    hr_jf_log($conn, 'Joining Form Review Started', $form);
    return null;
}
function hr_jf_reject($conn, $id, $reason) {
    $reason = mb_substr(trim($reason), 0, 300);
    if (mb_strlen($reason) < 5) return 'Please give a reason for rejecting the form (at least 5 characters).';
    $form = hr_jf_get($conn, $id);
    if (!$form) return 'Joining form not found.';
    if (!in_array($form['status'], ['Submitted', 'Under Review'], true)) return 'Only a submitted form can be rejected.';
    $r = hr_exec($conn, "UPDATE hrm_joining_forms SET status = 'Rejected', rejection_reason = ?, rejected_at = NOW(), rejected_by = ? WHERE id = ? AND status IN ('Submitted', 'Under Review')", 'ssi', [$reason, hr_actor(), (int)$id]);
    if ($r === false || $r < 1) return 'Could not reject the form.';
    hr_jf_log($conn, 'Joining Form Rejected', $form, 'Reason: ' . $reason);
    return null;
}
function hr_jf_delete($conn, $id) {
    $form = hr_jf_get($conn, $id);
    if (!$form) return 'Joining form not found.';
    if (!hr_jf_editable($form['status'])) return 'Only a Draft or Rejected form can be deleted (a verified form is part of the employee record).';
    $files = array_column(hr_rows($conn, "SELECT file_path FROM hrm_joining_form_documents WHERE joining_form_id = ? AND file_path IS NOT NULL", 'i', [(int)$id]), 'file_path');
    if (hr_exec($conn, "DELETE FROM hrm_joining_forms WHERE id = ? AND status IN ('Draft', 'Rejected')", 'i', [(int)$id]) === false) return 'Could not delete the form.';
    foreach ($files as $p) hr_delete_file($p);
    hr_jf_log($conn, 'Joining Form Deleted', $form);
    return null;
}
function hr_jf_complete($conn, $id) {
    $form = hr_jf_get($conn, $id);
    if (!$form) return 'Joining form not found.';
    if ($form['status'] !== 'Verified') return 'Only a verified form can be marked completed.';
    $r = hr_exec($conn, "UPDATE hrm_joining_forms SET status = 'Completed', completed_at = NOW() WHERE id = ? AND status = 'Verified'", 'i', [(int)$id]);
    if ($r === false || $r < 1) return 'Could not complete the form.';
    hr_jf_log($conn, 'Joining Form Completed', $form);
    return null;
}
// Hook (called from hr_onb_set): onboarding finished -> the verified form is Completed
function hr_jf_on_onboarding_complete($conn, $empId) {
    if (!hr_table_exists($conn, 'hrm_joining_forms')) return;
    $form = hr_jf_by_employee($conn, $empId);
    if ($form && $form['status'] === 'Verified') hr_jf_complete($conn, (int)$form['id']);
}

// ---------------------------------------------------------------- verification: map the verified form into the employee profile
// Updates the linked employee (or creates one when none exists). Returns [bool ok, string message].
function hr_jf_verify($conn, $id, $remarks, $okIdentity, $okBank, $okDocs) {
    $remarks = mb_substr(trim((string)$remarks), 0, 500);
    $form = hr_jf_get($conn, $id);
    if (!$form) return [false, 'Joining form not found.'];
    if (!in_array($form['status'], ['Submitted', 'Under Review'], true)) return [false, 'Only a submitted form can be verified (this one is ' . $form['status'] . ').'];
    if (!$okIdentity || !$okBank || !$okDocs) return [false, 'Tick all three confirmations (identity, bank details, documents) to verify the form.'];
    $docs = hr_jf_docs($conn, $id);
    if ($err = hr_jf_validate($conn, $form, (int)$id, 'submit', $docs)) return [false, 'The form is not complete: ' . implode(' ', array_slice($err, 0, 4))];
    $pending = [];
    foreach (hr_jf_doc_defs() as $k => $d) {
        $st = $docs[$k]['status'] ?? 'Pending';
        if (hr_jf_doc_required($k, $form) && $st !== 'Verified') $pending[] = $d[0];
        elseif (!hr_jf_doc_required($k, $form) && in_array($st, ['Received', 'Rejected'], true)) $pending[] = $d[0];   // an uploaded optional document still needs a decision
    }
    if ($pending) return [false, 'Verify (or reject) these documents first: ' . implode(', ', $pending) . '.'];

    $empId = (int)$form['employee_id']; $created = false; $copied = []; $changed = []; $oldPhoto = null;
    $conn->begin_transaction();
    $fail = function ($msg) use ($conn, &$copied) { $conn->rollback(); foreach ($copied as $p) hr_delete_file($p); return [false, $msg]; };

    if ($empId > 0) {
        $emp = hr_row($conn, "SELECT * FROM hrm_employees WHERE id = ? FOR UPDATE", 'i', [$empId]);
        if (!$emp) return $fail('The linked employee no longer exists. Unlink the form and try again.');
        if (in_array($emp['status'], ['Terminated', 'Inactive', 'Resigned'], true)) return $fail('The linked employee is ' . $emp['status'] . '; the profile cannot be updated from a joining form.');
    } else {
        $emp = null;       // duplicates against existing employees were already rejected by hr_jf_validate()
    }
    // values the employee table understands (empty form values never wipe existing employee data)
    $map = ['full_name' => 'full_name', 'parent_name' => 'parent_name', 'dob' => 'dob', 'gender' => 'gender', 'mobile' => 'mobile', 'email' => 'email',
            'current_address' => 'current_address', 'permanent_address' => 'permanent_address', 'city' => 'city', 'state' => 'state', 'pincode' => 'pincode',
            'em_name' => 'emergency_name', 'em_relation' => 'emergency_relation', 'em_phone' => 'emergency_phone',
            'pan_no' => 'pan_no', 'aadhaar_no' => 'aadhaar_no', 'uan_no' => 'uan_no', 'esi_no' => 'esi_no',
            'bank_holder' => 'bank_holder', 'bank_name' => 'bank_name', 'bank_account' => 'bank_account', 'bank_ifsc' => 'bank_ifsc', 'bank_branch' => 'bank_branch',
            'joining_date' => 'joining_date', 'department_id' => 'department_id', 'designation_id' => 'designation_id', 'reporting_manager_id' => 'reporting_manager_id',
            'employment_type' => 'employment_type', 'work_location' => 'work_location', 'notice_period_days' => 'notice_period_days'];
    $vals = [];
    foreach ($map as $fc => $ec) { $x = $form[$fc]; if ($x !== null && $x !== '') $vals[$ec] = (string)$x; }
    if (!$emp || ($emp['employee_type'] ?? '') !== 'Intern') $vals['employee_type'] = (string)$form['employee_type'];
    // probation: only start one when the employee has none (never overwrite a probation that is running, extended or confirmed)
    if ((int)$form['probation_applicable'] === 1 && (!$emp || (int)$emp['probation_applicable'] !== 1 || $emp['confirmation_status'] === 'Not Applicable')) {
        $start = (string)$form['joining_date']; $months = (int)$form['probation_months'];
        $vals['probation_applicable'] = '1'; $vals['probation_months'] = (string)$months; $vals['probation_start_date'] = $start;
        $vals['probation_end_date'] = (string)hr_add_months($start, $months); $vals['confirmation_status'] = 'In Probation';
    }
    // photo: a COPY of the form photo (so each record owns its file)
    if ($form['photo']) { $np = hr_copy_file($form['photo']); if ($np) { $copied[] = $np; $vals['photo'] = $np; $oldPhoto = $emp['photo'] ?? null; } }

    if ($emp) {
        if (!empty($vals['email']) && hr_val($conn, "SELECT id FROM hrm_employees WHERE email = ? AND id <> ? LIMIT 1", 'si', [$vals['email'], $empId])) return $fail('Another employee already uses this email address.');
        foreach ($vals as $c => $x) if ((string)($emp[$c] ?? '') !== $x && !in_array($c, ['photo'], true)) $changed[] = $c;
        $sets = []; $params = [];
        foreach ($vals as $c => $x) { $sets[] = "$c = ?"; $params[] = $x; }
        $params[] = $empId;
        if ($sets && hr_exec($conn, "UPDATE hrm_employees SET " . implode(', ', $sets) . " WHERE id = ?", str_repeat('s', count($vals)) . 'i', $params) === false) return $fail('Could not update the employee profile.');
    } else {
        $code = hr_generate_employee_id($conn);
        if (!$code) return $fail('Could not generate an Employee ID. Please try again.');
        $row = ['emp_code' => $code, 'status' => 'Joining Pending'] + $vals;
        if (hr_exec($conn, "INSERT INTO hrm_employees (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", str_repeat('s', count($row)), array_values($row)) === false)
            return $fail('Could not create the employee record (' . ((int)$GLOBALS['hr_errno'] === 1062 ? 'a duplicate value exists' : 'database error') . ').');
        $empId = (int)$GLOBALS['hr_insert_id']; $created = true;
    }
    // documents -> the employee's Documents tab (files are copied, the form keeps its own)
    $docRows = [];
    foreach (hr_jf_doc_defs() as $k => $d) {
        $r = $docs[$k] ?? null;
        if (!$r || !$r['file_path'] || $d[2] === null || $r['status'] !== 'Verified' || $r['employee_doc_id']) continue;
        $np = hr_copy_file($r['file_path']);
        if (!$np) return $fail('A document file is missing on the server (' . $d[0] . '). Re-upload it and try again.');
        $copied[] = $np;
        $title = mb_substr($d[0] . ' (Joining Form ' . $form['form_no'] . ')', 0, 120);
        if (hr_exec($conn, "INSERT INTO hrm_employee_documents (employee_id, doc_type, title, file_path, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    'isssssi', [$empId, $d[2], $title, $np, (string)$r['original_name'], (string)$r['mime_type'], (int)$r['file_size']]) === false) return $fail('Could not copy a document to the employee profile.');
        $docRows[(int)$r['id']] = (int)$GLOBALS['hr_insert_id'];
    }
    foreach ($docRows as $jfdId => $edId) hr_exec($conn, "UPDATE hrm_joining_form_documents SET employee_doc_id = ? WHERE id = ?", 'ii', [$edId, $jfdId]);
    $u = hr_exec($conn, "UPDATE hrm_joining_forms SET status = 'Verified', employee_id = ?, identity_verified = 1, bank_verified = 1, documents_verified = 1, hr_remarks = ?, verified_at = NOW(), verified_by = ?, rejection_reason = NULL
                         WHERE id = ? AND status IN ('Submitted', 'Under Review')", 'issi', [$empId, $remarks !== '' ? $remarks : null, hr_actor(), (int)$id]);
    if ($u === false || $u < 1) return $fail('Could not mark the form as verified (it may have been changed by someone else).');
    $conn->commit();
    if ($oldPhoto) hr_delete_file($oldPhoto);

    // ---- after commit: logs + onboarding (these helpers keep their own rules and logs)
    $form['employee_id'] = $empId;
    if ($created) hr_log_emp($conn, 'Employee Created', $empId, 'Created from verified joining form ' . $form['form_no'] . ' (status Joining Pending)');
    else {
        $sensCols = ['pan_no', 'aadhaar_no', 'uan_no', 'esi_no', 'bank_holder', 'bank_name', 'bank_account', 'bank_ifsc', 'bank_branch'];
        $plain = array_values(array_filter($changed, function ($c) use ($sensCols) { return !in_array($c, $sensCols, true); }));
        hr_log_emp($conn, 'Employee Updated', $empId, 'Updated from verified joining form ' . $form['form_no'] . ($plain ? '. Changed: ' . implode(', ', str_replace('_', ' ', $plain)) : '. No field changes.'));
    }
    hr_log_emp($conn, 'Sensitive Information Updated', $empId, 'Identity / bank details set from joining form ' . $form['form_no'] . ' (values not logged)');
    hr_jf_log($conn, 'Joining Form Verified', $form, ($created ? 'New employee created' : 'Existing employee updated') . ($remarks !== '' ? '. Remarks: ' . $remarks : ''));
    if ((int)$form['probation_applicable'] === 1) hr_prob_ensure_started($conn, $empId);
    $onb = '';
    if ($created) hr_onb_set($conn, $empId, 'Joining Pending', 'Created from verified joining form ' . $form['form_no'] . '.');
    else {
        $e2 = hrl_employee($conn, $empId);
        if ($e2 && hr_onb_effective($e2) === 'Offer Accepted') { $m = hr_onb_to_joining_pending($conn, $empId); $onb = $m ? ' Onboarding note: ' . $m : ' Onboarding moved to Joining Pending.'; }
        elseif ($e2 && hr_onb_index(hr_onb_effective($e2)) < hr_onb_index('Offer Accepted')) $onb = ' The offer has not been accepted yet, so onboarding stays at "' . hr_onb_effective($e2) . '".';
    }
    return [true, 'Joining form ' . $form['form_no'] . ' verified. ' . ($created ? 'A new employee record was created.' : 'The existing employee profile was updated.') . $onb];
}
