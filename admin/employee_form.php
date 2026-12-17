<?php
// HR > Add / Edit Employee
require_once __DIR__ . '/_hr_ui.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
hr_guard($id > 0 ? 'employee.edit' : 'employee.create');
$canSalary   = hr_can('payroll.manage');           // salary figures
$canSensEdit = hr_can_sensitive_edit();            // PAN / Aadhaar / UAN / ESI / bank (edit in full)
$canSensView = hr_can_sensitive_view();

// column groups (every name here is a literal; user input never reaches a column name)
$baseCols = ['full_name', 'employee_code', 'parent_name', 'dob', 'gender', 'marital_status', 'blood_group', 'mobile', 'alt_mobile', 'email',
             'current_address', 'permanent_address', 'city', 'state', 'pincode', 'emergency_name', 'emergency_relation', 'emergency_phone', 'emergency_alt_phone',
             'employee_type', 'joining_date', 'department_id', 'designation_id', 'reporting_manager_id', 'work_location', 'employment_type', 'notice_period_days', 'status',
             'probation_applicable', 'probation_months', 'probation_start_date', 'probation_end_date', 'confirmation_date', 'confirmation_status', 'remarks'];
$salaryCols = ['basic_salary', 'allowances', 'deductions', 'payment_cycle', 'salary_pay_day'];
$sensCols   = ['pan_no', 'aadhaar_no', 'uan_no', 'esi_no', 'bank_name', 'bank_holder', 'bank_account', 'bank_ifsc', 'bank_branch'];
$cols = array_merge($baseCols, $salaryCols, $sensCols);
$labels = ['full_name' => 'Full Name', 'employee_code' => 'Employee Code', 'parent_name' => 'Parent Name', 'dob' => 'Date of Birth', 'gender' => 'Gender', 'marital_status' => 'Marital Status',
    'blood_group' => 'Blood Group', 'mobile' => 'Mobile', 'alt_mobile' => 'Alternate Mobile', 'email' => 'Email', 'current_address' => 'Current Address', 'permanent_address' => 'Permanent Address',
    'city' => 'City', 'state' => 'State', 'pincode' => 'PIN Code', 'emergency_name' => 'Emergency Contact', 'emergency_relation' => 'Emergency Relation', 'emergency_phone' => 'Emergency Number',
    'emergency_alt_phone' => 'Emergency Alt Number', 'employee_type' => 'Employee Type', 'joining_date' => 'Joining Date', 'work_location' => 'Work Location', 'employment_type' => 'Employment Type',
    'notice_period_days' => 'Notice Period', 'probation_applicable' => 'Probation Applicable', 'probation_months' => 'Probation Period', 'probation_start_date' => 'Probation Start',
    'probation_end_date' => 'Probation End', 'confirmation_date' => 'Confirmation Date', 'confirmation_status' => 'Confirmation Status', 'remarks' => 'Remarks',
    'basic_salary' => 'Basic Salary', 'allowances' => 'Allowances', 'deductions' => 'Deductions', 'payment_cycle' => 'Payment Cycle', 'salary_pay_day' => 'Salary Pay Day',
    'pan_no' => 'PAN', 'aadhaar_no' => 'Aadhaar', 'uan_no' => 'UAN', 'esi_no' => 'ESI Number', 'bank_name' => 'Bank Name', 'bank_holder' => 'Account Holder',
    'bank_account' => 'Account Number', 'bank_ifsc' => 'IFSC', 'bank_branch' => 'Bank Branch'];

$existing = null;
if ($id > 0) {
    $existing = hr_row($conn, "SELECT * FROM hrm_employees WHERE id = ?", 'i', [$id]);
    if (!$existing) { hr_flash('err', 'Employee not found.'); hr_redirect('employees.php'); }
}
$f = array_fill_keys($cols, '');
$f['employee_type'] = 'Employee'; $f['employment_type'] = 'Full Time'; $f['status'] = 'Active'; $f['payment_cycle'] = 'Monthly';
$f['joining_date'] = date('Y-m-d'); $f['probation_applicable'] = '0'; $f['confirmation_status'] = 'Not Applicable';
if ($existing) foreach ($cols as $c) $f[$c] = (string)($existing[$c] ?? '');
if ($existing && $f['employee_type'] === '') $f['employee_type'] = 'Employee';
$oldStatus = $existing['status'] ?? '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $stored = $f;                                    // values currently saved (or defaults when creating)
    $in = [];
    foreach ($cols as $c) {
        if (in_array($c, $salaryCols, true) && !$canSalary)  { $in[$c] = $stored[$c]; continue; }     // not allowed -> keep stored value
        if (in_array($c, $sensCols, true) && !$canSensEdit)  { $in[$c] = $stored[$c]; continue; }
        $in[$c] = hr_in($c, in_array($c, ['current_address', 'permanent_address'], true) ? 300 : ($c === 'remarks' ? 500 : 150));
    }
    $in['pan_no'] = strtoupper(str_replace(' ', '', $in['pan_no']));
    $in['aadhaar_no'] = preg_replace('/\D/', '', $in['aadhaar_no']);
    $in['bank_ifsc'] = strtoupper(str_replace(' ', '', $in['bank_ifsc']));
    $in['bank_account'] = preg_replace('/\s+/', '', $in['bank_account']);
    $in['uan_no'] = preg_replace('/\s+/', '', $in['uan_no']);
    $in['esi_no'] = preg_replace('/\s+/', '', $in['esi_no']);
    $in['probation_applicable'] = (($_POST['probation_applicable'] ?? '0') === '1') ? '1' : '0';
    $f = $in;

    // ---------------- validation
    $phoneRe = '/^\+?\d{10,15}$/';
    $clean = function ($s) { return preg_replace('/[\s\-()]/', '', (string)$s); };
    foreach (['mobile', 'alt_mobile', 'emergency_phone', 'emergency_alt_phone'] as $k) $f[$k] = $clean($f[$k]);
    $today = date('Y-m-d');

    if ($f['full_name'] === '') $errors[] = 'Full name is required.';
    elseif (mb_strlen($f['full_name']) < 2) $errors[] = 'Full name is too short.';
    if (!preg_match($phoneRe, $f['mobile'])) $errors[] = 'Enter a valid mobile number (10-15 digits).';
    foreach (['alt_mobile' => 'Alternate mobile number', 'emergency_phone' => 'Emergency contact number', 'emergency_alt_phone' => 'Emergency alternate number'] as $k => $lbl)
        if ($f[$k] !== '' && !preg_match($phoneRe, $f[$k])) $errors[] = "$lbl is not valid (10-15 digits).";
    if ($f['email'] !== '') {
        if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
        elseif (hr_val($conn, "SELECT id FROM hrm_employees WHERE email = ? AND id <> ? LIMIT 1", 'si', [$f['email'], $id])) $errors[] = 'Another employee already uses this email address.';
    }
    if ($f['employee_code'] !== '') {
        if (!preg_match('~^[A-Za-z0-9._/-]{2,30}$~', $f['employee_code'])) $errors[] = 'Employee Code may contain letters, numbers and . _ / - only (2-30 characters).';
        elseif (hr_val($conn, "SELECT id FROM hrm_employees WHERE (employee_code = ? OR emp_code = ?) AND id <> ? LIMIT 1", 'ssi', [$f['employee_code'], $f['employee_code'], $id])) $errors[] = 'This Employee Code is already used by another employee.';
    }
    if ($f['dob'] !== '') {
        if (!hr_date_ok($f['dob']) || $f['dob'] > $today) $errors[] = 'Date of birth is not valid.';
        elseif ($f['dob'] > date('Y-m-d', strtotime('-14 years'))) $errors[] = 'Employee must be at least 14 years old.';
    }
    if (!hr_date_ok($f['joining_date'])) $errors[] = 'Joining date is required.';
    else {
        if ($f['joining_date'] < '1990-01-01' || $f['joining_date'] > date('Y-m-d', strtotime('+2 years'))) $errors[] = 'Joining date looks wrong. Please check it.';
        if ($f['dob'] !== '' && hr_date_ok($f['dob']) && $f['joining_date'] <= $f['dob']) $errors[] = 'Joining date must be after the date of birth.';
    }
    if ($f['gender'] !== '' && !in_array($f['gender'], $HR['genders'], true)) $errors[] = 'Invalid gender.';
    if ($f['marital_status'] !== '' && !in_array($f['marital_status'], $HR['marital'], true)) $errors[] = 'Invalid marital status.';
    if ($f['blood_group'] !== '' && !in_array($f['blood_group'], $HR['blood'], true)) $errors[] = 'Invalid blood group.';
    if (!in_array($f['employee_type'], $HR['employee_types'], true)) $errors[] = 'Select a valid employee type.';
    if (!in_array($f['employment_type'], $HR['emp_types'], true)) $errors[] = 'Select a valid employment type.';
    if ($f['pincode'] !== '' && !preg_match('/^\d{6}$/', $f['pincode'])) $errors[] = 'PIN code must be 6 digits.';
    if ($f['notice_period_days'] !== '' && (!ctype_digit($f['notice_period_days']) || (int)$f['notice_period_days'] > 365)) $errors[] = 'Notice period must be a number of days (0-365).';

    // status (validated against the allowed list and the allowed transition)
    if (!in_array($f['status'], $HR['emp_status'], true)) $errors[] = 'Select a valid employee status.';
    elseif ($id > 0) { if ($m = hr_status_check($oldStatus, $f['status'])) $errors[] = $m; }
    elseif (!in_array($f['status'], ['Offer Pending', 'Joining Pending', 'Active', 'Probation', 'Confirmed'], true)) $errors[] = 'A new employee can only start as Offer Pending, Joining Pending, Active, Probation or Confirmed.';

    // department / designation (designation must belong to the chosen department when it is tied to one)
    $deptId = (int)$f['department_id']; $desId = (int)$f['designation_id'];
    $dRow = $deptId > 0 ? hr_row($conn, "SELECT id, is_active FROM hrm_departments WHERE id = ?", 'i', [$deptId]) : null;
    if (!$dRow) $errors[] = 'Select a department.';
    elseif (!(int)$dRow['is_active'] && (int)($existing['department_id'] ?? 0) !== $deptId) $errors[] = 'The selected department is inactive.';
    if ($desId > 0) {
        $gRow = hr_row($conn, "SELECT id, department_id, is_active FROM hrm_designations WHERE id = ?", 'i', [$desId]);
        if (!$gRow) $errors[] = 'Selected designation does not exist.';
        else {
            if ($gRow['department_id'] !== null && (int)$gRow['department_id'] !== $deptId) $errors[] = 'The selected designation does not belong to the selected department.';
            if (!(int)$gRow['is_active'] && (int)($existing['designation_id'] ?? 0) !== $desId) $errors[] = 'The selected designation is inactive.';
        }
    }
    // reporting manager
    $mgrId = (int)$f['reporting_manager_id'];
    if ($mgrId > 0) {
        $mRow = hr_row($conn, "SELECT id, status FROM hrm_employees WHERE id = ?", 'i', [$mgrId]);
        if ($id > 0 && $mgrId === $id) $errors[] = 'An employee cannot report to themselves.';
        elseif (!$mRow) $errors[] = 'Selected reporting manager does not exist.';
        elseif (!in_array($mRow['status'], hr_working_statuses(), true) && (int)($existing['reporting_manager_id'] ?? 0) !== $mgrId) $errors[] = 'The reporting manager must be a currently active employee.';
        elseif ($id > 0 && hr_manager_cycle($conn, $id, $mgrId)) $errors[] = 'This reporting manager already reports (directly or indirectly) to this employee.';
    }

    // probation
    if ($f['probation_applicable'] === '1') {
        if ($f['probation_months'] === '' || !ctype_digit($f['probation_months']) || (int)$f['probation_months'] < 1 || (int)$f['probation_months'] > 24) $errors[] = 'Probation period must be between 1 and 24 months.';
        if ($f['probation_start_date'] === '' && hr_date_ok($f['joining_date'])) $f['probation_start_date'] = $f['joining_date'];
        if (!hr_date_ok($f['probation_start_date'])) $errors[] = 'Probation start date is not valid.';
        else {
            if ($f['probation_end_date'] === '' && ctype_digit($f['probation_months']) && (int)$f['probation_months'] > 0) $f['probation_end_date'] = hr_add_months($f['probation_start_date'], (int)$f['probation_months']);
            if (!hr_date_ok($f['probation_end_date'])) $errors[] = 'Probation end date is not valid.';
            elseif ($f['probation_end_date'] < $f['probation_start_date']) $errors[] = 'Probation end date cannot be before the start date.';
            if ($f['confirmation_date'] !== '' && (!hr_date_ok($f['confirmation_date']) || $f['confirmation_date'] < $f['probation_start_date'])) $errors[] = 'Confirmation date is not valid (it cannot be before the probation start).';
        }
        if ($f['confirmation_status'] === '' || $f['confirmation_status'] === 'Not Applicable') $f['confirmation_status'] = 'In Probation';
        if (!in_array($f['confirmation_status'], $HR['probation_status'], true)) $errors[] = 'Invalid confirmation status.';
        if ($f['confirmation_status'] === 'Confirmed' && $f['confirmation_date'] === '') $errors[] = 'Enter the confirmation date for a confirmed employee.';
        if ($f['confirmation_status'] === 'Confirmed' && $f['status'] === 'Probation') $errors[] = 'Confirmation status is "Confirmed" but the employee status is still "Probation". Change the status to Active or Confirmed.';
        if ($f['status'] === 'Confirmed' && $f['confirmation_status'] !== 'Confirmed') $errors[] = 'Set the confirmation status to "Confirmed" (with a date) when the employee status is Confirmed.';
    } else {
        $f['probation_months'] = $f['probation_start_date'] = $f['probation_end_date'] = $f['confirmation_date'] = '';
        $f['confirmation_status'] = 'Not Applicable';
        if ($f['status'] === 'Probation') $errors[] = 'Status "Probation" needs Probation Applicable = Yes.';
    }

    // salary (only when the user may manage payroll)
    if ($canSalary) {
        foreach (['basic_salary' => 'Basic salary', 'allowances' => 'Allowances', 'deductions' => 'Deductions'] as $k => $lbl) {
            if ($f[$k] === '') $f[$k] = '0';
            $n = hr_num($f[$k]);
            if ($n === null || $n < 0 || $n > 99999999) $errors[] = "$lbl must be a number (0 or more).";
            else $f[$k] = (string)$n;
        }
        if (!in_array($f['payment_cycle'], $HR['cycles'], true)) $errors[] = 'Select a valid payment cycle.';
        if ($f['salary_pay_day'] !== '' && (!ctype_digit($f['salary_pay_day']) || (int)$f['salary_pay_day'] < 1 || (int)$f['salary_pay_day'] > 31)) $errors[] = 'Salary payment date must be a day between 1 and 31.';
        if ((float)$f['basic_salary'] + (float)$f['allowances'] - (float)$f['deductions'] < 0) $errors[] = 'Deductions cannot be more than gross salary.';
    }
    // identity + bank (only when the user may edit sensitive data)
    if ($canSensEdit) {
        if ($f['pan_no'] !== '' && !preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $f['pan_no'])) $errors[] = 'PAN must look like ABCDE1234F.';
        if ($f['aadhaar_no'] !== '' && !preg_match('/^\d{12}$/', $f['aadhaar_no'])) $errors[] = 'Aadhaar number must be 12 digits.';
        if ($f['uan_no'] !== '' && !preg_match('/^\d{12}$/', $f['uan_no'])) $errors[] = 'UAN must be 12 digits.';
        if ($f['esi_no'] !== '' && !preg_match('/^\d{10,17}$/', $f['esi_no'])) $errors[] = 'ESI number must be 10-17 digits.';
        if ($f['bank_ifsc'] !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $f['bank_ifsc'])) $errors[] = 'IFSC must look like SBIN0001234.';
        if ($f['bank_account'] !== '' && !preg_match('/^\d{6,20}$/', $f['bank_account'])) $errors[] = 'Account number must be 6-20 digits.';
        if ($f['bank_account'] !== '' && $f['bank_holder'] === '') $errors[] = 'Enter the account holder name for the bank account.';
    }

    // photo (hr_store_upload verifies the real image type, size and stores under a random name)
    $newPhoto = null; $removePhoto = !empty($_POST['remove_photo']);
    $up = hr_store_upload($_FILES['photo'] ?? null, 'photo');
    if (is_array($up)) { if (isset($up['error'])) $errors[] = $up['error']; else $newPhoto = $up['path']; }

    if ($errors) {
        if ($newPhoto) hr_delete_file($newPhoto);
    } else {
        $nullIfEmpty = function ($v) { return $v === '' ? null : $v; };
        $vals = [];
        foreach ($cols as $c) {
            $v = $f[$c];
            if (in_array($c, ['department_id', 'designation_id', 'reporting_manager_id'], true)) $v = (int)$v > 0 ? (string)(int)$v : null;
            elseif (in_array($c, ['basic_salary', 'allowances', 'deductions'], true)) $v = $v === '' ? '0' : $v;
            elseif (in_array($c, ['payment_cycle', 'employee_type', 'employment_type', 'status', 'confirmation_status'], true)) { /* never empty */ }
            else $v = $nullIfEmpty($v);
            $vals[$c] = $v;
        }
        $gross = (float)$vals['basic_salary'] + (float)$vals['allowances'];
        $vals['gross_salary'] = number_format($gross, 2, '.', '');
        $vals['net_salary'] = number_format($gross - (float)$vals['deductions'], 2, '.', '');
        $oldPhoto = $existing['photo'] ?? null;
        $photoFinal = $oldPhoto;
        if ($newPhoto) $photoFinal = $newPhoto; elseif ($removePhoto) $photoFinal = null;
        $vals['photo'] = $photoFinal;

        if ($id > 0) {
            // what changed (field names only - never the values of sensitive data)
            $changed = []; $sensChanged = [];
            foreach ($cols as $c) {
                $oldV = (string)($existing[$c] ?? ''); $newV = (string)($vals[$c] ?? '');
                if (in_array($c, ['basic_salary', 'allowances', 'deductions'], true)) { $oldV = (string)(float)$oldV; $newV = (string)(float)$newV; }
                if ($oldV === $newV || in_array($c, ['department_id', 'designation_id', 'reporting_manager_id', 'status'], true)) continue;
                if (in_array($c, $sensCols, true)) $sensChanged[] = $labels[$c]; else $changed[] = $labels[$c];
            }
            if ($newPhoto || ($removePhoto && $oldPhoto)) $changed[] = 'Photo';
            $sets = []; $params = [];
            foreach ($vals as $c => $v) { $sets[] = "$c = ?"; $params[] = $v; }
            $params[] = $id;
            $ok = hr_exec($conn, "UPDATE hrm_employees SET " . implode(', ', $sets) . " WHERE id = ?", str_repeat('s', count($vals)) . 'i', $params) !== false;
            if ($ok) {
                if ($oldPhoto && $oldPhoto !== $photoFinal) hr_delete_file($oldPhoto);
                $who = $existing['emp_code'] . ' ' . $vals['full_name'];
                hr_log_emp($conn, 'Employee Updated', $id, $who . ($changed ? '. Changed: ' . implode(', ', $changed) : '. No field changes.'));
                if ($vals['status'] !== $oldStatus) {
                    hr_log_emp($conn, 'Employee Status Changed', $id, $who . ': ' . $oldStatus . ' -> ' . $vals['status']);
                    if ($vals['status'] === 'Inactive') hr_log_emp($conn, 'Employee Deactivated', $id, $who);
                }
                if ((string)$existing['department_id'] !== (string)$vals['department_id']) {
                    $o = $existing['department_id'] ? hr_val($conn, "SELECT name FROM hrm_departments WHERE id = ?", 'i', [(int)$existing['department_id']]) : 'none';
                    $n = $vals['department_id'] ? hr_val($conn, "SELECT name FROM hrm_departments WHERE id = ?", 'i', [(int)$vals['department_id']]) : 'none';
                    hr_log_emp($conn, 'Department Changed', $id, "$who: $o -> $n");
                }
                if ((string)$existing['designation_id'] !== (string)$vals['designation_id']) {
                    $o = $existing['designation_id'] ? hr_val($conn, "SELECT name FROM hrm_designations WHERE id = ?", 'i', [(int)$existing['designation_id']]) : 'none';
                    $n = $vals['designation_id'] ? hr_val($conn, "SELECT name FROM hrm_designations WHERE id = ?", 'i', [(int)$vals['designation_id']]) : 'none';
                    hr_log_emp($conn, 'Designation Changed', $id, "$who: $o -> $n");
                }
                if ((string)$existing['reporting_manager_id'] !== (string)$vals['reporting_manager_id']) {
                    $o = $existing['reporting_manager_id'] ? hr_val($conn, "SELECT CONCAT(full_name, ' (', emp_code, ')') FROM hrm_employees WHERE id = ?", 'i', [(int)$existing['reporting_manager_id']]) : 'none';
                    $n = $vals['reporting_manager_id'] ? hr_val($conn, "SELECT CONCAT(full_name, ' (', emp_code, ')') FROM hrm_employees WHERE id = ?", 'i', [(int)$vals['reporting_manager_id']]) : 'none';
                    hr_log_emp($conn, 'Reporting Manager Changed', $id, "$who: $o -> $n");
                }
                if ($sensChanged) hr_log_emp($conn, 'Sensitive Information Updated', $id, $who . '. Fields: ' . implode(', ', $sensChanged) . ' (values not logged)');
                if ($vals['probation_applicable'] === '1') hr_prob_ensure_started($conn, $id);                       // v26
                hr_flash('ok', 'Employee updated.'); hr_redirect('employee_profile.php?id=' . $id);
            }
            if ($newPhoto) hr_delete_file($newPhoto);
            $errors[] = 'Could not save the employee. Please try again.';
        } else {
            $ok = false; $newId = 0; $code = '';
            for ($try = 0; $try < 5 && !$ok; $try++) {          // the counter is atomic; the retry only covers an unexpected unique-key clash
                $code = hr_generate_employee_id($conn);
                if (!$code) break;
                $row = ['emp_code' => $code] + $vals;
                $colList = implode(', ', array_keys($row)); $ph = implode(', ', array_fill(0, count($row), '?'));
                $res = hr_exec($conn, "INSERT INTO hrm_employees ($colList) VALUES ($ph)", str_repeat('s', count($row)), array_values($row));
                if ($res !== false) { $ok = true; $newId = (int)$GLOBALS['hr_insert_id']; }
                elseif ($GLOBALS['hr_errno'] !== 1062) break;
                elseif ($vals['employee_code'] !== null && hr_val($conn, "SELECT id FROM hrm_employees WHERE employee_code = ? LIMIT 1", 's', [$vals['employee_code']])) { $errors[] = 'This Employee Code is already used by another employee.'; break; }
            }
            if ($ok) {
                $who = $code . ' ' . $vals['full_name'];
                hr_log_emp($conn, 'Employee Created', $newId, $who . ' (' . $vals['employee_type'] . ', status ' . $vals['status'] . ')');
                if ($vals['bank_account'] || $vals['pan_no'] || $vals['aadhaar_no'] || $vals['uan_no'] || $vals['esi_no']) hr_log_emp($conn, 'Sensitive Information Updated', $newId, $who . '. Identity/bank details added (values not logged)');
                if ($vals['probation_applicable'] === '1') hr_prob_ensure_started($conn, $newId);                    // v26
                hr_flash('ok', "Employee added with ID $code."); hr_redirect('employee_profile.php?id=' . $newId);
            }
            if ($newPhoto) hr_delete_file($newPhoto);
            if (!$errors) $errors[] = 'Could not save the employee. Please try again.';
        }
    }
}

// ---------------- lists for the form
$depts = hr_departments($conn, true);
if ($f['department_id'] !== '' && !in_array((int)$f['department_id'], array_map('intval', array_column($depts, 'id')), true)) $depts = hr_departments($conn, false);
$desigs = hr_designations($conn, true);
$curMgr = (int)($f['reporting_manager_id'] ?: 0);
$managers = hr_rows($conn, "SELECT id, emp_code, full_name, status FROM hrm_employees WHERE id <> ? AND (" . hr_working_sql() . " OR id = ?) ORDER BY full_name", 'ii', [$id, $curMgr]);
$statusList = $id > 0 ? array_values(array_unique(array_merge([$oldStatus], hr_status_allowed_next($oldStatus)))) : ['Offer Pending', 'Joining Pending', 'Active', 'Probation', 'Confirmed'];
$statusList = array_values(array_filter($statusList, function ($s) use ($HR) { return in_array($s, $HR['emp_status'], true); }));
if ($f['status'] !== '' && !in_array($f['status'], $statusList, true) && in_array($f['status'], $HR['emp_status'], true)) $statusList[] = $f['status'];

function fld($name, $label, $f, $opts = []) {
    $type = $opts['type'] ?? 'text'; $req = !empty($opts['req']); $ph = $opts['ph'] ?? ''; $max = $opts['max'] ?? 150;
    $extra = $opts['extra'] ?? '';
    echo '<div' . (!empty($opts['full']) ? ' class="full"' : '') . '><label for="f_' . $name . '"' . ($req ? ' class="req"' : '') . '>' . e($label) . '</label>';
    echo '<input id="f_' . $name . '" name="' . $name . '" type="' . $type . '" maxlength="' . $max . '" value="' . e($f[$name]) . '"' . ($ph ? ' placeholder="' . e($ph) . '"' : '') . ($req ? ' required' : '') . ' ' . $extra . '>';
    if (!empty($opts['hint'])) echo '<div class="hint">' . e($opts['hint']) . '</div>';
    echo '</div>';
}
function sel($name, $label, $f, $list, $opts = []) {
    $req = !empty($opts['req']);
    echo '<div><label for="f_' . $name . '"' . ($req ? ' class="req"' : '') . '>' . e($label) . '</label><select id="f_' . $name . '" name="' . $name . '"' . ($req ? ' required' : '') . '>';
    if (empty($opts['noblank'])) echo '<option value="">- Select -</option>';
    foreach ($list as $v) echo '<option' . ($f[$name] === $v ? ' selected' : '') . '>' . e($v) . '</option>';
    echo '</select>';
    if (!empty($opts['hint'])) echo '<div class="hint">' . e($opts['hint']) . '</div>';
    echo '</div>';
}

hr_head($id ? 'Edit Employee' : 'Add Employee', 'employees.php');
?>
<div class="pagehead"><h1><?= $id ? 'Edit Employee &mdash; ' . e($existing['emp_code']) : 'Add Employee' ?></h1>
    <div class="acts"><a class="btn alt" href="<?= $id ? 'employee_profile.php?id=' . $id : 'employees.php' ?>">&larr; Back</a></div></div>
<?= hr_errors_html($errors) ?>
<p class="hint" style="margin:-6px 0 12px">Fields marked <span class="req"></span> are required.
<?php if (!$id): ?> The Employee ID (<?= e(HR_EMP_PREFIX . date('Y')) ?>-0001, 0002 &hellip;) is generated automatically when you save.<?php endif; ?></p>

<form method="post" enctype="multipart/form-data" data-calc="employee" autocomplete="off">
<?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>">

<div class="panel"><h2>Personal Information</h2><div class="g3">
    <div><label>Employee ID</label><input value="<?= e($id ? $existing['emp_code'] : 'Auto-generated on save') ?>" readonly tabindex="-1"><div class="hint">System generated, cannot be edited.</div></div>
    <?php fld('employee_code', 'Employee Code', $f, ['max' => 30, 'hint' => 'Optional own/legacy code (e.g. biometric no.). Must be unique.']); ?>
    <?php fld('full_name', 'Full Name', $f, ['req' => 1]); ?>
    <?php fld('dob', 'Date of Birth', $f, ['type' => 'date', 'extra' => 'max="' . e(date('Y-m-d')) . '"']); ?>
    <?php sel('gender', 'Gender', $f, $HR['genders']); ?>
    <?php sel('marital_status', 'Marital Status', $f, $HR['marital']); ?>
    <?php sel('blood_group', 'Blood Group', $f, $HR['blood']); ?>
    <div class="full"><label for="f_photo">Profile Photo</label><input id="f_photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
        <div class="hint">JPG, PNG or WEBP, max 2 MB. The file is checked and stored privately.</div>
        <?php if ($existing && $existing['photo']): ?><label class="chk" style="margin-top:6px"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label><?php endif; ?></div>
</div></div>

<div class="panel"><h2>Contact Information</h2><div class="g3">
    <?php fld('mobile', 'Mobile Number', $f, ['req' => 1, 'type' => 'tel', 'max' => 20]); ?>
    <?php fld('alt_mobile', 'Alternate Mobile', $f, ['type' => 'tel', 'max' => 20]); ?>
    <?php fld('email', 'Email', $f, ['type' => 'email']); ?>
    <div class="full g2"><div><label for="f_current_address">Current Address</label><textarea id="f_current_address" name="current_address" rows="2" maxlength="300"><?= e($f['current_address']) ?></textarea></div>
        <div><label for="f_permanent_address">Permanent Address</label><textarea id="f_permanent_address" name="permanent_address" rows="2" maxlength="300"><?= e($f['permanent_address']) ?></textarea></div></div>
    <?php fld('city', 'City', $f, ['max' => 80]); ?>
    <?php fld('state', 'State', $f, ['max' => 80]); ?>
    <?php fld('pincode', 'PIN Code', $f, ['max' => 6, 'extra' => 'inputmode="numeric"']); ?>
</div></div>

<div class="panel"><h2>Emergency Contact</h2><div class="g3">
    <?php fld('emergency_name', 'Contact Name', $f); ?>
    <?php fld('emergency_relation', 'Relationship', $f, ['max' => 40]); ?>
    <?php fld('emergency_phone', 'Mobile Number', $f, ['type' => 'tel', 'max' => 20]); ?>
    <?php fld('emergency_alt_phone', 'Alternate Number', $f, ['type' => 'tel', 'max' => 20]); ?>
</div></div>

<div class="panel"><h2>Employment Information</h2><div class="g3">
    <?php sel('employee_type', 'Employee Type', $f, $HR['employee_types'], ['req' => 1, 'noblank' => 1]); ?>
    <?php fld('joining_date', 'Joining Date', $f, ['type' => 'date', 'req' => 1]); ?>
    <div><label class="req" for="f_department_id">Department</label><select id="f_department_id" name="department_id" required><option value="">- Select -</option>
        <?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (string)$d['id'] === $f['department_id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
        <?php if (!$depts): ?><div class="err-t">No departments yet &mdash; <a href="departments.php"><u>add one first</u></a>.</div><?php endif; ?></div>
    <div><label for="f_designation_id">Designation</label><select id="f_designation_id" name="designation_id"><option value="">- Select -</option>
        <?php foreach ($desigs as $d): if (!$d['is_active'] && (string)$d['id'] !== $f['designation_id']) continue; ?><option value="<?= (int)$d['id'] ?>" data-dept="<?= (int)$d['department_id'] ?: '' ?>"<?= (string)$d['id'] === $f['designation_id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
        <div class="hint">Shows the designations of the selected department.</div></div>
    <div><label for="f_reporting_manager_id">Reporting Manager</label><select id="f_reporting_manager_id" name="reporting_manager_id"><option value="">- None -</option>
        <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (string)$m['id'] === $f['reporting_manager_id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
        <div class="hint">Active employees only.</div></div>
    <?php fld('work_location', 'Work Location', $f, ['max' => 100]); ?>
    <?php sel('employment_type', 'Employment Type', $f, $HR['emp_types'], ['req' => 1, 'noblank' => 1, 'hint' => 'Working pattern, e.g. Full Time / Part Time.']); ?>
    <?php fld('notice_period_days', 'Notice Period (days)', $f, ['type' => 'number', 'max' => 3, 'extra' => 'min="0" max="365"']); ?>
    <?php sel('status', 'Employee Status', $f, $statusList, ['req' => 1, 'noblank' => 1, 'hint' => $id ? 'Only valid next statuses are listed. Changes are logged.' : '']); ?>
</div></div>

<div class="panel"><h2>Probation</h2><div class="g3" data-probation>
    <div><label for="f_probation_applicable">Probation Applicable</label><select id="f_probation_applicable" name="probation_applicable"><option value="0"<?= $f['probation_applicable'] !== '1' ? ' selected' : '' ?>>No</option><option value="1"<?= $f['probation_applicable'] === '1' ? ' selected' : '' ?>>Yes</option></select></div>
    <div class="pb"><label for="f_probation_months">Probation Period (months)</label><input id="f_probation_months" name="probation_months" type="number" min="1" max="24" value="<?= e($f['probation_months']) ?>"></div>
    <div class="pb"><label for="f_probation_start_date">Probation Start Date</label><input id="f_probation_start_date" name="probation_start_date" type="date" value="<?= e($f['probation_start_date']) ?>"><div class="hint">Defaults to the joining date.</div></div>
    <div class="pb"><label for="f_probation_end_date">Probation End Date</label><input id="f_probation_end_date" name="probation_end_date" type="date" value="<?= e($f['probation_end_date']) ?>"><div class="hint">Auto-calculated; edit to extend.</div></div>
    <div class="pb"><label for="f_confirmation_status">Confirmation Status</label><select id="f_confirmation_status" name="confirmation_status"><?php foreach ($HR['probation_status'] as $v): if ($v === 'Not Applicable') continue; ?><option<?= $f['confirmation_status'] === $v ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="pb"><label for="f_confirmation_date">Confirmation Date</label><input id="f_confirmation_date" name="confirmation_date" type="date" value="<?= e($f['confirmation_date']) ?>"></div>
</div></div>

<?php if ($canSalary): ?>
<div class="panel"><h2>Salary Information</h2>
    <p class="sub">Changing salary here only affects future payroll. Payroll already generated for earlier months is never changed.</p>
    <div class="g3">
    <?php fld('basic_salary', 'Basic Salary / Stipend (₹)', $f, ['type' => 'number', 'extra' => 'min="0" step="0.01"']); ?>
    <?php fld('allowances', 'Allowances (₹)', $f, ['type' => 'number', 'extra' => 'min="0" step="0.01"']); ?>
    <?php fld('deductions', 'Deductions (₹)', $f, ['type' => 'number', 'extra' => 'min="0" step="0.01"']); ?>
    <div><label>Gross Salary (auto)</label><div class="sumbox"><div class="big"><span>&#8377; <span data-gross>0.00</span></span></div></div></div>
    <div><label>Net Salary (auto)</label><div class="sumbox"><div class="big"><span>&#8377; <span data-net>0.00</span></span></div></div></div>
    <div></div>
    <?php sel('payment_cycle', 'Payment Cycle', $f, $HR['cycles'], ['noblank' => 1]); ?>
    <?php fld('salary_pay_day', 'Salary Payment Date (day of month)', $f, ['type' => 'number', 'extra' => 'min="1" max="31"', 'max' => 2]); ?>
</div></div>
<?php endif; ?>

<?php if ($canSensEdit): ?>
<div class="panel"><h2>Identity / Statutory Information</h2><p class="sub">Sensitive. Visible only to users with the sensitive-data permission; changes are logged without the values.</p><div class="g3">
    <?php fld('pan_no', 'PAN', $f, ['max' => 10, 'ph' => 'ABCDE1234F']); ?>
    <?php fld('aadhaar_no', 'Aadhaar Number', $f, ['max' => 14, 'extra' => 'inputmode="numeric" autocomplete="off"']); ?>
    <?php fld('uan_no', 'UAN', $f, ['max' => 20, 'extra' => 'inputmode="numeric"']); ?>
    <?php fld('esi_no', 'ESI Number', $f, ['max' => 25, 'extra' => 'inputmode="numeric"']); ?>
    <?php if (!empty($existing['uan_esi'])): ?><div class="full"><label>Earlier UAN / ESI note (old field)</label><input value="<?= e($existing['uan_esi']) ?>" readonly tabindex="-1"><div class="hint">Kept from the previous version. Move the numbers into the UAN / ESI fields above.</div></div><?php endif; ?>
</div></div>

<div class="panel"><h2>Bank Information</h2><div class="g3">
    <?php fld('bank_name', 'Bank Name', $f, ['max' => 100]); ?>
    <?php fld('bank_holder', 'Account Holder Name', $f); ?>
    <?php fld('bank_account', 'Account Number', $f, ['max' => 25, 'extra' => 'inputmode="numeric" autocomplete="off"']); ?>
    <?php fld('bank_ifsc', 'IFSC Code', $f, ['max' => 11, 'ph' => 'SBIN0001234']); ?>
    <?php fld('bank_branch', 'Branch', $f, ['max' => 100]); ?>
</div></div>
<?php elseif ($canSensView): ?>
<div class="flash" style="background:#fff7ec;color:#7a4a00">Identity and bank details are view-only for your account (masked on the profile page). Their saved values stay unchanged.</div>
<?php else: ?>
<div class="flash" style="background:#fff7ec;color:#7a4a00">Identity and bank fields are hidden because your account does not have the sensitive-data permission. Their saved values stay unchanged.</div>
<?php endif; ?>
<?php if (!$canSalary): ?><div class="flash" style="background:#fff7ec;color:#7a4a00">Salary fields are hidden because your account does not have the payroll permission. Their saved values stay unchanged.</div><?php endif; ?>

<div class="panel"><h2>Additional Information</h2><div class="g3">
    <?php fld('parent_name', "Father's / Mother's Name", $f); ?>
    <div class="full g1"><div><label for="f_remarks">Remarks</label><textarea id="f_remarks" name="remarks" rows="2" maxlength="500"><?= e($f['remarks']) ?></textarea></div></div>
</div></div>

<p><button class="btn" type="submit" style="padding:11px 28px"><?= $id ? 'Update Employee' : 'Save Employee' ?></button>
   <a class="btn alt" href="<?= $id ? 'employee_profile.php?id=' . $id : 'employees.php' ?>">Cancel</a></p>
</form>
<?php hr_foot();
