<?php
// HR & Employee Management - shared helpers (no output here).
// Uses the existing admin session ($_SESSION['admin_ok'], $_SESSION['csrf']) and the existing mysqli $conn.
// Tables are auto-created (CREATE TABLE IF NOT EXISTS) the first time an HR page opens - same convention as config/database.php.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/admin.php';

date_default_timezone_set('Asia/Kolkata');   // HR dates (today, attendance) follow Indian time

const HR_SCHEMA_VER  = '6';                // v26: joining forms, interns, probation history (config/hr_p1_schema.php)
const HR_EMP_PREFIX  = 'EMP-';              // new Employee IDs: EMP-YYYY-0001 (older NCA-EMP-#### codes are left untouched)
const HR_UPLOAD_DIR  = __DIR__ . '/../uploads/hr/';
function hr_cfg_int($k, $d, $min, $max) { if (!function_exists('inst')) return $d; $v = trim((string)inst($k)); return ($v !== '' && ctype_digit($v) && (int)$v >= $min && (int)$v <= $max) ? (int)$v : $d; }
define('HR_WEEKLY_OFF', hr_cfg_int('hr_weekly_off', 0, 0, 6));                    // 0 = Sunday (PHP date('w')); change to 6 for Saturday etc.

$HR = [
    'genders'    => ['Male', 'Female', 'Other'],
    'marital'    => ['Single', 'Married', 'Divorced', 'Widowed'],
    'blood'      => ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'],
    'employee_types' => ['Employee', 'Intern', 'Trainee', 'Contract', 'Freelancer'],   // WHO the person is (new in v23)
    'emp_types'  => ['Full Time', 'Part Time', 'Intern', 'Contract', 'Freelancer'],   // employment type / working pattern (existing values kept)
    'emp_status' => ['Offer Pending', 'Joining Pending', 'Active', 'Probation', 'Confirmed', 'On Leave', 'Notice Period', 'Resigned', 'Terminated', 'Inactive'],
    'probation_status' => ['Not Applicable', 'In Probation', 'Confirmed', 'Extended'],
    'cycles'     => ['Monthly', 'Weekly', 'Bi-Weekly', 'Daily'],
    'att_status' => ['Present', 'Absent', 'Half Day', 'Leave', 'Holiday'],
    'leave_types'=> ['Casual Leave', 'Sick Leave', 'Earned Leave', 'Emergency Leave', 'Unpaid Leave'],
    'leave_stat' => ['Pending', 'Approved', 'Rejected'],
    'pay_stat'   => ['Pending', 'Paid', 'Cancelled'],
    'pay_modes'  => ['Bank Transfer', 'UPI', 'Cash', 'Cheque'],
    'jf_status'  => ['Draft', 'Submitted', 'Under Review', 'Verified', 'Rejected', 'Completed'],               // v26 joining form
    'intern_status' => ['Applied', 'Selected', 'Offer Issued', 'Joining Pending', 'Active', 'Extended', 'Completed', 'Terminated'],   // v26 internship lifecycle
    'work_modes' => ['Onsite', 'Remote', 'Hybrid'],
    'exp_types'  => ['Fresher', 'Experienced'],
    'doc_types'  => ['Resume', 'Aadhaar', 'PAN', 'Joining Documents', 'Offer Letter', 'Appointment Letter', 'Salary Slip', 'Experience Letter', 'Relieving Letter', 'Educational Documents', 'Previous Experience Documents', 'Other Documents'],
];

// ---------------------------------------------------------------- permissions (RBAC hook)
// The project has one admin today. Like admin/index.php, permissions are read from $_SESSION['admin_perms'] when that exists;
// when it does not exist the logged-in admin has full access. So the day roles are added, only fill that session array.
function hr_perm_catalog() {
    return [
        'hr.view'         => 'Open the HR module and view lists',
        'employee.create' => 'Add employees',
        'employee.view'   => 'View employee profiles',
        'employee.edit'   => 'Edit employees, departments, designations; view sensitive IDs',
        'employee.delete' => 'Deactivate / delete employees',
        'employee.sensitive.view' => 'See masked bank / PAN / Aadhaar / UAN / ESI details',
        'employee.sensitive.edit' => 'View in full and edit bank / PAN / Aadhaar / UAN / ESI details',
        'attendance.manage' => 'Mark and edit attendance',
        'leave.manage'    => 'Create and approve/reject leave',
        'payroll.manage'  => 'View and manage payroll and salary details',
        'documents.manage'=> 'Upload / view / delete employee documents',
        // v24 - Letters & Documents
        'hr.documents.view'     => 'View HR letters (offer / joining / appointment / other) and their history',
        'hr.documents.create'   => 'Create letter drafts and generate (number) letters',
        'hr.documents.edit'     => 'Edit draft letters, delete drafts, update the onboarding checklist',
        'hr.documents.issue'    => 'Issue generated letters (makes them official)',
        'hr.documents.cancel'   => 'Cancel generated / issued letters',
        'hr.documents.download' => 'Download / print letters as PDF',
        'hr.documents.override' => 'Override the joining date on a joining letter',
        'hr.templates.manage'   => 'Manage letter templates and document-number formats',
        // v25 - Employee ID cards
        'hr.idcard.view'  => 'View / download employee ID cards',
        'hr.idcard.issue' => 'Generate, re-issue and cancel employee ID cards; change card validity',
        // v26 - Joining forms, interns, probation
        'joining_form.view'   => 'View joining forms (identity / bank numbers stay masked without the sensitive-data permission)',
        'joining_form.create' => 'Create joining forms',
        'joining_form.edit'   => 'Edit draft / rejected joining forms, upload their documents and submit them',
        'joining_form.verify' => 'Review, verify or reject joining forms (verification updates the employee profile)',
        'joining_form.delete' => 'Delete draft / rejected joining forms',
        'intern.view'   => 'View interns and their internship history',
        'intern.create' => 'Add interns',
        'intern.edit'   => 'Edit interns; change status, extend, complete or terminate an internship; evaluations; certificates',
        'intern.delete' => 'Delete interns that have no letters or ID card',
        'probation.view'    => 'View the probation dashboard and probation history',
        'probation.manage'  => 'Add probation remarks / reviews and end probation (end employment)',
        'probation.confirm' => 'Confirm an employee after probation',
        'probation.extend'  => 'Extend a probation period',
    ];
}
function hr_can($perm) {
    if (!isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms'])) return true;
    return in_array($perm, $_SESSION['admin_perms'], true) || in_array('hr.*', $_SESSION['admin_perms'], true);
}

// Sensitive identity + bank data: editing implies viewing. (Salary figures stay behind payroll.manage.)
function hr_can_sensitive_view() { return hr_can('employee.sensitive.view') || hr_can('employee.sensitive.edit'); }
function hr_can_sensitive_edit() { return hr_can('employee.sensitive.edit'); }

// ---------------------------------------------------------------- flash + redirect
function hr_flash($type, $msg) { $_SESSION['hr_flash'] = [$type, $msg]; }
function hr_redirect($url) { header('Location: ' . $url); exit; }

// ---------------------------------------------------------------- DB helpers (prepared statements only)
$GLOBALS['hr_errno'] = 0;
function hr_stmt($conn, $sql, $types = '', $params = []) {
    $GLOBALS['hr_errno'] = 0;
    $st = $conn->prepare($sql);
    if (!$st) { $GLOBALS['hr_errno'] = $conn->errno; error_log('HR prepare failed: ' . $conn->error . ' | ' . $sql); return null; }
    if ($types !== '' && $params) $st->bind_param($types, ...$params);
    if (!$st->execute()) { $GLOBALS['hr_errno'] = $st->errno; error_log('HR execute failed: ' . $st->error . ' | ' . $sql); $st->close(); return null; }
    return $st;
}
function hr_rows($conn, $sql, $types = '', $params = []) {
    $st = hr_stmt($conn, $sql, $types, $params);
    if (!$st) return [];
    $res = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $rows;
}
function hr_row($conn, $sql, $types = '', $params = []) { $r = hr_rows($conn, $sql, $types, $params); return $r[0] ?? null; }
function hr_val($conn, $sql, $types = '', $params = []) { $r = hr_row($conn, $sql, $types, $params); return $r ? reset($r) : null; }
// returns affected rows (int) or false on error (error number in $GLOBALS['hr_errno'], 1062 = duplicate key)
function hr_exec($conn, $sql, $types = '', $params = []) {
    $st = hr_stmt($conn, $sql, $types, $params);
    if (!$st) return false;
    $n = $st->affected_rows; $GLOBALS['hr_insert_id'] = $st->insert_id; $st->close();
    return $n;
}

// ---------------------------------------------------------------- schema
function hr_boot($conn) {
    if (($_SESSION['hr_schema_ok'] ?? '') === HR_SCHEMA_VER) return true;
    $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $sql = [];
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_departments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        description VARCHAR(255) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_dept_name (name)
    )$T";
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_designations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        department_id INT DEFAULT NULL,
        description VARCHAR(255) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_desig (name, department_id),
        KEY idx_desig_dept (department_id),
        CONSTRAINT fk_desig_dept FOREIGN KEY (department_id) REFERENCES hrm_departments(id) ON DELETE SET NULL ON UPDATE CASCADE
    )$T";
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_employees (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emp_code VARCHAR(20) NOT NULL,
        full_name VARCHAR(120) NOT NULL,
        photo VARCHAR(120) DEFAULT NULL,
        parent_name VARCHAR(120) DEFAULT NULL,
        dob DATE DEFAULT NULL,
        gender VARCHAR(10) DEFAULT NULL,
        marital_status VARCHAR(12) DEFAULT NULL,
        blood_group VARCHAR(4) DEFAULT NULL,
        mobile VARCHAR(20) NOT NULL,
        alt_mobile VARCHAR(20) DEFAULT NULL,
        email VARCHAR(150) DEFAULT NULL,
        current_address VARCHAR(300) DEFAULT NULL,
        permanent_address VARCHAR(300) DEFAULT NULL,
        city VARCHAR(80) DEFAULT NULL,
        state VARCHAR(80) DEFAULT NULL,
        pincode VARCHAR(10) DEFAULT NULL,
        emergency_name VARCHAR(120) DEFAULT NULL,
        emergency_phone VARCHAR(20) DEFAULT NULL,
        emergency_relation VARCHAR(40) DEFAULT NULL,
        joining_date DATE NOT NULL,
        department_id INT DEFAULT NULL,
        designation_id INT DEFAULT NULL,
        employment_type VARCHAR(20) NOT NULL DEFAULT 'Full Time',
        work_location VARCHAR(100) DEFAULT NULL,
        reporting_manager_id INT DEFAULT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'Active',
        basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        allowances DECIMAL(12,2) NOT NULL DEFAULT 0,
        deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
        gross_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        net_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        payment_cycle VARCHAR(12) NOT NULL DEFAULT 'Monthly',
        salary_pay_day TINYINT DEFAULT NULL,
        pan_no VARCHAR(10) DEFAULT NULL,
        aadhaar_no VARCHAR(12) DEFAULT NULL,
        uan_esi VARCHAR(40) DEFAULT NULL,
        bank_name VARCHAR(100) DEFAULT NULL,
        bank_holder VARCHAR(120) DEFAULT NULL,
        bank_account VARCHAR(25) DEFAULT NULL,
        bank_ifsc VARCHAR(11) DEFAULT NULL,
        bank_branch VARCHAR(100) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_emp_code (emp_code),
        KEY idx_emp_status (status),
        KEY idx_emp_dept (department_id),
        KEY idx_emp_desig (designation_id),
        KEY idx_emp_name (full_name),
        KEY idx_emp_join (joining_date),
        CONSTRAINT fk_emp_dept FOREIGN KEY (department_id) REFERENCES hrm_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_emp_desig FOREIGN KEY (designation_id) REFERENCES hrm_designations(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_emp_mgr FOREIGN KEY (reporting_manager_id) REFERENCES hrm_employees(id) ON DELETE SET NULL ON UPDATE CASCADE
    )$T";
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_leave_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        leave_type VARCHAR(20) NOT NULL,
        from_date DATE NOT NULL,
        to_date DATE NOT NULL,
        days DECIMAL(5,1) NOT NULL DEFAULT 1,
        reason VARCHAR(500) DEFAULT NULL,
        applied_on DATE NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'Pending',
        admin_remarks VARCHAR(255) DEFAULT NULL,
        decided_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_leave_status (status),
        KEY idx_leave_emp (employee_id, from_date),
        CONSTRAINT fk_leave_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        att_date DATE NOT NULL,
        check_in TIME DEFAULT NULL,
        check_out TIME DEFAULT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'Present',
        remarks VARCHAR(255) DEFAULT NULL,
        leave_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_att_emp_date (employee_id, att_date),
        KEY idx_att_date (att_date),
        KEY idx_att_status (status),
        CONSTRAINT fk_att_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_att_leave FOREIGN KEY (leave_id) REFERENCES hrm_leave_requests(id) ON DELETE SET NULL ON UPDATE CASCADE
    )$T";
    // Payroll rows are a monthly snapshot (salary copied in at generation time) so later salary changes never rewrite history.
    // ON DELETE RESTRICT: an employee that has payroll history cannot be deleted (deactivate instead).
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_payroll (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        pay_month CHAR(7) NOT NULL,
        basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        allowances DECIMAL(12,2) NOT NULL DEFAULT 0,
        bonus DECIMAL(12,2) NOT NULL DEFAULT 0,
        overtime DECIMAL(12,2) NOT NULL DEFAULT 0,
        deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
        advance DECIMAL(12,2) NOT NULL DEFAULT 0,
        gross_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        net_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
        payment_date DATE DEFAULT NULL,
        payment_mode VARCHAR(20) DEFAULT NULL,
        payment_status VARCHAR(12) NOT NULL DEFAULT 'Pending',
        remarks VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pay_emp_month (employee_id, pay_month),
        KEY idx_pay_month (pay_month),
        KEY idx_pay_status (payment_status),
        CONSTRAINT fk_pay_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE RESTRICT ON UPDATE CASCADE
    )$T";
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_employee_documents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        doc_type VARCHAR(30) NOT NULL,
        title VARCHAR(120) DEFAULT NULL,
        file_path VARCHAR(160) NOT NULL,
        original_name VARCHAR(190) NOT NULL,
        mime_type VARCHAR(100) DEFAULT NULL,
        file_size INT NOT NULL DEFAULT 0,
        uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_doc_emp (employee_id),
        KEY idx_doc_type (doc_type),
        CONSTRAINT fk_doc_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";
    // Central, never-decreasing counters (Employee ID per year). Row is bumped atomically, so an ID is never reused or duplicated.
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_sequences (
        seq_key VARCHAR(40) NOT NULL PRIMARY KEY,
        last_value INT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
    )$T";
    // The project had no activity log, so this small generic one is created (HR writes to it; other modules can reuse it).
    $sql[] = "CREATE TABLE IF NOT EXISTS hrm_activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        actor VARCHAR(60) NOT NULL,
        module VARCHAR(30) NOT NULL,
        action VARCHAR(60) NOT NULL,
        entity_id INT DEFAULT NULL,
        details VARCHAR(500) DEFAULT NULL,
        ip VARCHAR(45) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_log_module (module, created_at)
    )$T";

    // Create every table. If a CREATE fails (often a foreign-key problem on an older MySQL/MariaDB), retry once without the FK clauses
    // (the code below then does the cascading deletes itself) and remember the real MySQL error so it can be shown.
    $problems = [];
    foreach ($sql as $q) {
        preg_match('/EXISTS\s+(\w+)/', $q, $m); $tb = $m[1] ?? '?';
        if ($conn->query($q)) continue;
        $err = $conn->error; error_log("HR schema error ($tb): $err");
        $q2 = preg_replace('/,\s*CONSTRAINT\s+\w+\s+FOREIGN KEY\s*\([^)]*\)\s*REFERENCES\s+\w+\s*\([^)]*\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:SET NULL|CASCADE|RESTRICT|NO ACTION))*/i', '', $q);
        if ($q2 !== $q && $conn->query($q2)) { error_log("HR schema: $tb created without foreign keys"); continue; }
        $problems[$tb] = $conn->error ?: $err;
    }

    // A table that exists with a different layout must never be silently used
    $sig = ['hrm_departments' => 'is_active', 'hrm_designations' => 'department_id', 'hrm_employees' => 'emp_code', 'hrm_leave_requests' => 'leave_type',
            'hrm_attendance' => 'att_date', 'hrm_payroll' => 'pay_month', 'hrm_employee_documents' => 'file_path', 'hrm_activity_logs' => 'module',
            'hrm_sequences' => 'last_value'];
    $msgs = [];
    foreach ($sig as $tb => $col) {
        $c = $conn->query("SHOW COLUMNS FROM $tb LIKE '$col'");
        if ($c && $c->num_rows > 0) continue;
        $ex = ($t = $conn->query("SHOW TABLES LIKE '$tb'")) && $t->num_rows > 0;
        $msgs[] = $ex ? "Table `$tb` already exists with a different structure (rename or drop it, then reload)."
                      : "Table `$tb` could not be created" . (isset($problems[$tb]) ? ': ' . $problems[$tb] : ' (see the PHP error log).');
    }

    // ---- v23 migration: add ONLY the missing columns to the existing tables (nothing is dropped or renamed; old rows are preserved)
    if (!$msgs) { $mm = hr_migrate_v23($conn); if ($mm) $msgs = array_merge($msgs, $mm); }
    if (!$msgs) { $mm = hr_migrate_v24($conn); if ($mm) $msgs = array_merge($msgs, $mm); }     // letters, templates, onboarding (config/hr_letters.php)
    if (!$msgs) { $mm = hr_migrate_v26($conn); if ($mm) $msgs = array_merge($msgs, $mm); }     // joining forms, interns, probation history (config/hr_p1_schema.php)
    $ok = !$msgs;
    if ($msgs) $GLOBALS['hr_schema_error'] = implode(' | ', $msgs);
    // Seed the default departments exactly once. A marker row in hrm_activity_logs records that it happened, so this still works
    // when an earlier run created the tables but failed later, and it never re-adds departments the admin deliberately deleted.
    if ($ok && !hr_val($conn, "SELECT COUNT(*) FROM hrm_activity_logs WHERE action = 'Defaults Seeded'")) {
        $ins = $conn->prepare("INSERT IGNORE INTO hrm_departments (name) VALUES (?)");
        if ($ins) {
            foreach (['Software Development', 'Training', 'HR', 'Sales', 'Accounts', 'Administration', 'Management'] as $n) { $ins->bind_param('s', $n); $ins->execute(); }
            hr_exec($conn, "INSERT INTO hrm_activity_logs (actor, module, action, details) VALUES ('system', 'HR', 'Defaults Seeded', 'Default departments added')");
        }
    }
    if ($ok) $_SESSION['hr_schema_ok'] = HR_SCHEMA_VER;
    return $ok;
}

// ---------------------------------------------------------------- v23 schema migration (idempotent, additive only)
function hr_col_info($conn, $table, $col) {
    return hr_row($conn, "SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?", 'ss', [$table, $col]);
}
function hr_idx_exists($conn, $table, $idx) {
    return (bool)hr_val($conn, "SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1", 'ss', [$table, $idx]);
}
// Returns a list of problem messages (empty = fine)
function hr_migrate_v23($conn) {
    // [column => definition]; table names / definitions are literals defined here, never user input
    $add = [
        'hrm_employees' => [
            'employee_type'        => "VARCHAR(20) NOT NULL DEFAULT 'Employee' AFTER emp_code",
            'employee_code'        => "VARCHAR(30) DEFAULT NULL AFTER employee_type",
            'emergency_alt_phone'  => "VARCHAR(20) DEFAULT NULL AFTER emergency_relation",
            'probation_applicable' => "TINYINT(1) NOT NULL DEFAULT 0",
            'probation_months'     => "TINYINT UNSIGNED DEFAULT NULL",
            'probation_start_date' => "DATE DEFAULT NULL",
            'probation_end_date'   => "DATE DEFAULT NULL",
            'confirmation_date'    => "DATE DEFAULT NULL",
            'confirmation_status'  => "VARCHAR(16) NOT NULL DEFAULT 'Not Applicable'",
            'notice_period_days'   => "SMALLINT UNSIGNED DEFAULT NULL",
            'uan_no'               => "VARCHAR(20) DEFAULT NULL",
            'esi_no'               => "VARCHAR(25) DEFAULT NULL",
            'remarks'              => "VARCHAR(500) DEFAULT NULL",
        ],
        'hrm_activity_logs' => [
            'employee_id' => "INT DEFAULT NULL AFTER entity_id",
        ],
    ];
    foreach ($add as $table => $cols) {
        foreach ($cols as $col => $def) {
            if (hr_col_info($conn, $table, $col)) continue;
            if (!$conn->query("ALTER TABLE $table ADD COLUMN $col $def")) error_log("HR migrate: add $table.$col failed: " . $conn->error);
        }
    }
    // status must hold 'Joining Pending' / 'Notice Period' (older column was VARCHAR(12))
    $c = hr_col_info($conn, 'hrm_employees', 'status');
    if ($c && (int)$c['len'] < 20 && !$conn->query("ALTER TABLE hrm_employees MODIFY status VARCHAR(20) NOT NULL DEFAULT 'Active'")) error_log('HR migrate: widen status failed: ' . $conn->error);
    // indexes
    if (!hr_idx_exists($conn, 'hrm_employees', 'idx_emp_type'))     $conn->query("ALTER TABLE hrm_employees ADD INDEX idx_emp_type (employee_type)");
    if (!hr_idx_exists($conn, 'hrm_employees', 'idx_emp_prob_end')) $conn->query("ALTER TABLE hrm_employees ADD INDEX idx_emp_prob_end (probation_end_date)");
    if (!hr_idx_exists($conn, 'hrm_employees', 'uq_emp_custom_code')) $conn->query("ALTER TABLE hrm_employees ADD UNIQUE INDEX uq_emp_custom_code (employee_code)");
    if (!hr_idx_exists($conn, 'hrm_activity_logs', 'idx_log_emp'))  $conn->query("ALTER TABLE hrm_activity_logs ADD INDEX idx_log_emp (employee_id, id)");

    // One-time data backfill (marker row so it never runs twice and never overwrites later edits)
    if (!hr_val($conn, "SELECT COUNT(*) FROM hrm_activity_logs WHERE action = 'Migration v23'")) {
        hr_exec($conn, "UPDATE hrm_employees SET employee_type = employment_type WHERE employment_type IN ('Intern', 'Contract', 'Freelancer')");
        hr_exec($conn, "UPDATE hrm_activity_logs SET employee_id = entity_id WHERE employee_id IS NULL AND entity_id IS NOT NULL AND action LIKE 'Employee %'");
        // Employee-ID counters: seed each year's counter from the highest EMP-YYYY-#### already present
        foreach (hr_rows($conn, "SELECT SUBSTRING(emp_code, 5, 4) AS yr, MAX(CAST(SUBSTRING(emp_code, 10) AS UNSIGNED)) AS mx FROM hrm_employees WHERE emp_code REGEXP '^EMP-[0-9]{4}-[0-9]+$' GROUP BY yr") as $r)
            hr_exec($conn, "INSERT INTO hrm_sequences (seq_key, last_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE last_value = GREATEST(last_value, VALUES(last_value))", 'si', ['emp_' . $r['yr'], (int)$r['mx']]);
        hr_exec($conn, "INSERT INTO hrm_activity_logs (actor, module, action, details) VALUES ('system', 'SYSTEM', 'Migration v23', 'Employee core upgrade applied')");
    }
    $msgs = [];
    foreach (['employee_type', 'employee_code', 'probation_end_date', 'confirmation_status', 'esi_no'] as $col)
        if (!hr_col_info($conn, 'hrm_employees', $col)) $msgs[] = "Column hrm_employees.$col could not be added (the MySQL user needs ALTER rights).";
    if (!hr_col_info($conn, 'hrm_activity_logs', 'employee_id')) $msgs[] = 'Column hrm_activity_logs.employee_id could not be added.';
    return $msgs;
}

// ---------------------------------------------------------------- activity log
// $employeeId links the entry to an employee's Activity tab. Never pass passwords / full bank, PAN or Aadhaar numbers in $details.
function hr_log($conn, $action, $entityId = null, $details = '', $employeeId = null, $module = 'HR') {
    $actor = $_SESSION['admin_name'] ?? (defined('ADMIN_USER') ? ADMIN_USER : 'admin');
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    hr_exec($conn, "INSERT INTO hrm_activity_logs (actor, module, action, entity_id, employee_id, details, ip) VALUES (?, ?, ?, ?, ?, ?, ?)",
        'sssiiss', [$actor, mb_substr((string)$module, 0, 30), $action, $entityId, $employeeId, mb_substr($details, 0, 500), $ip]);
}
function hr_log_emp($conn, $action, $empId, $details = '') { hr_log($conn, $action, $empId, $details, $empId); }

// ---------------------------------------------------------------- employee status rules
// "Working" = people who are on the payroll today (used by attendance, payroll generation, dashboard, manager list).
function hr_working_statuses() { return ['Active', 'Probation', 'Confirmed', 'On Leave', 'Notice Period']; }
function hr_working_sql($alias = '') {            // literal list, safe to embed in SQL
    $a = $alias !== '' ? $alias . '.' : '';
    return $a . "status IN ('" . implode("','", hr_working_statuses()) . "')";
}
// Which status may follow which. Anything not listed is refused.
function hr_status_allowed_next($from) {
    global $HR;
    $all = $HR['emp_status'];
    $map = [
        'Offer Pending'   => ['Joining Pending', 'Active', 'Probation', 'Inactive', 'Terminated'],
        'Joining Pending' => ['Active', 'Probation', 'Offer Pending', 'Inactive', 'Terminated'],
        'Active'          => ['Probation', 'Confirmed', 'On Leave', 'Notice Period', 'Resigned', 'Terminated', 'Inactive'],
        'Probation'       => ['Active', 'Confirmed', 'On Leave', 'Notice Period', 'Resigned', 'Terminated', 'Inactive'],
        'Confirmed'       => ['Active', 'On Leave', 'Notice Period', 'Resigned', 'Terminated', 'Inactive'],
        'On Leave'        => ['Active', 'Probation', 'Confirmed', 'Notice Period', 'Resigned', 'Terminated', 'Inactive'],
        'Notice Period'   => ['Active', 'Probation', 'Confirmed', 'Resigned', 'Terminated', 'Inactive'],
        'Resigned'        => ['Active', 'Inactive'],              // Active = re-hired / resignation withdrawn
        'Terminated'      => ['Inactive'],
        'Inactive'        => ['Active', 'Probation', 'Joining Pending'],
    ];
    return in_array($from, $all, true) ? ($map[$from] ?? []) : $all;   // unknown legacy value: allow any valid status
}
// Returns null when OK, otherwise an error message.
function hr_status_check($from, $to) {
    global $HR;
    if (!in_array($to, $HR['emp_status'], true)) return 'Select a valid employee status.';
    if ($from === $to || $from === '' || $from === null) return null;
    if (!in_array($to, hr_status_allowed_next($from), true)) return "Status cannot change directly from \"$from\" to \"$to\".";
    return null;
}
// The single place that changes an existing employee's status (validates + logs). Returns null on success or an error string.
function hr_change_status($conn, $empId, $new, $reason = '') {
    $e = hr_row($conn, "SELECT id, emp_code, full_name, status FROM hrm_employees WHERE id = ?", 'i', [$empId]);
    if (!$e) return 'Employee not found.';
    if ($e['status'] === $new) return null;
    if ($err = hr_status_check($e['status'], $new)) return $err;
    if (hr_exec($conn, "UPDATE hrm_employees SET status = ? WHERE id = ?", 'si', [$new, $empId]) === false) return 'Could not change the status. Please try again.';
    $why = $reason !== '' ? ' Reason: ' . mb_substr($reason, 0, 200) : '';
    hr_log_emp($conn, 'Employee Status Changed', $empId, $e['emp_code'] . ' ' . $e['full_name'] . ': ' . $e['status'] . ' -> ' . $new . '.' . $why);
    if ($new === 'Inactive') hr_log_emp($conn, 'Employee Deactivated', $empId, $e['emp_code'] . ' ' . $e['full_name']);
    return null;
}

// ---------------------------------------------------------------- employee id: EMP-YYYY-0001
// Atomic counter in hrm_sequences (LAST_INSERT_ID(expr) trick) => concurrent requests get different numbers and a number is never handed out twice,
// even if the employee is later deleted. The unique key on emp_code stays as the final safety net.
function hr_generate_employee_id($conn, $year = null) {
    $year = (int)($year ?: date('Y'));
    $key = 'emp_' . $year;
    $prefix = HR_EMP_PREFIX . $year . '-';
    $seed = (int)hr_val($conn, "SELECT COALESCE(MAX(CAST(SUBSTRING(emp_code, ?) AS UNSIGNED)), 0) FROM hrm_employees WHERE emp_code LIKE ?", 'is', [strlen($prefix) + 1, $prefix . '%']);
    hr_exec($conn, "INSERT INTO hrm_sequences (seq_key, last_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE last_value = GREATEST(last_value, VALUES(last_value))", 'si', [$key, $seed]);
    if (hr_exec($conn, "UPDATE hrm_sequences SET last_value = LAST_INSERT_ID(last_value + 1) WHERE seq_key = ?", 's', [$key]) === false) return null;
    $n = (int)hr_val($conn, "SELECT LAST_INSERT_ID()");
    return $n > 0 ? $prefix . str_pad((string)$n, 4, '0', STR_PAD_LEFT) : null;
}
function hr_next_emp_code($conn) { return hr_generate_employee_id($conn); }   // kept for backward compatibility

// ---------------------------------------------------------------- probation helpers
function hr_add_months($ymd, $months) {
    $d = DateTime::createFromFormat('Y-m-d', $ymd);
    if (!$d) return null;
    $day = (int)$d->format('j');
    $d->modify('first day of this month')->modify('+' . (int)$months . ' months');
    $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));
    return $d->format('Y-m-d');
}
// Walks up the manager chain: would making $mgrId the manager of $empId create a loop?
function hr_manager_cycle($conn, $empId, $mgrId) {
    $seen = [];
    $cur = (int)$mgrId;
    while ($cur > 0 && count($seen) < 50) {
        if ($cur === (int)$empId) return true;
        if (isset($seen[$cur])) return true;
        $seen[$cur] = 1;
        $cur = (int)hr_val($conn, "SELECT reporting_manager_id FROM hrm_employees WHERE id = ?", 'i', [$cur]);
    }
    return false;
}

// ---------------------------------------------------------------- small utilities
function hr_in($k, $max = 255) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
function hr_get($k, $max = 100) { return mb_substr(trim((string)($_GET[$k] ?? '')), 0, $max); }
function hr_date_ok($s) { $d = DateTime::createFromFormat('Y-m-d', (string)$s); return $d && $d->format('Y-m-d') === $s; }
function hr_month_ok($s) { return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$s); }
function hr_time_norm($s) {
    $s = trim((string)$s);
    if ($s === '') return null;
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $s, $m)) return $m[1] . ':' . $m[2] . ':00';
    return false;
}
function hr_money($n) { return '&#8377; ' . number_format((float)$n, 2); }
function hr_num($s) { $s = str_replace(',', '', trim((string)$s)); return ($s !== '' && is_numeric($s)) ? round((float)$s, 2) : null; }
function hr_mask($s, $keep = 4) {
    $s = (string)$s; $n = strlen($s);
    if ($n === 0) return '';
    return $n <= $keep ? str_repeat('*', $n) : str_repeat('*', $n - $keep) . substr($s, -$keep);
}
function hr_fmt_date($d) { return ($d && $d !== '0000-00-00') ? date('d M Y', strtotime($d)) : '-'; }
function hr_fmt_time($t) { return $t ? date('h:i A', strtotime($t)) : '-'; }
function hr_initials($name) {
    $p = preg_split('/\s+/', trim((string)$name)); $a = mb_substr($p[0] ?? '', 0, 1);
    $b = count($p) > 1 ? mb_substr($p[count($p) - 1], 0, 1) : '';
    return strtoupper($a . $b);
}
function hr_pill_class($s) {
    static $map = ['Active' => 'ok', 'Present' => 'ok', 'Approved' => 'ok', 'Paid' => 'ok', 'Confirmed' => 'ok',
        'Inactive' => 'mute', 'Holiday' => 'info', 'Leave' => 'info', 'On Leave' => 'info', 'Offer Pending' => 'info', 'Joining Pending' => 'info',
        'Not Applicable' => 'mute', 'In Probation' => 'warn', 'Extended' => 'warn', 'Probation' => 'warn', 'Notice Period' => 'warn',
        'Pending' => 'warn', 'Half Day' => 'warn', 'Resigned' => 'warn',
        'Absent' => 'bad', 'Rejected' => 'bad', 'Terminated' => 'bad', 'Cancelled' => 'bad',
        // v26: joining form / intern / probation statuses
        'Draft' => 'mute', 'Submitted' => 'info', 'Under Review' => 'warn', 'Verified' => 'ok', 'Completed' => 'ok',
        'Applied' => 'mute', 'Selected' => 'info', 'Offer Issued' => 'info', 'Received' => 'info',
        'Not Started' => 'mute', 'Due Soon' => 'warn', 'Due Today' => 'warn', 'Overdue' => 'bad', 'Failed/Terminated' => 'bad'];
    return $map[$s] ?? 'mute';
}
function hr_pill($s) { return '<span class="pill ' . hr_pill_class($s) . '">' . htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8') . '</span>'; }

// Inclusive day count between two Y-m-d dates
function hr_days_between($from, $to) { return (int)((strtotime($to) - strtotime($from)) / 86400) + 1; }

// Pager links (keeps the current filters)
function hr_pager($page, $pages, $base, $qs) {
    if ($pages <= 1) return '';
    unset($qs['page']);
    $h = '<p class="pager noprint">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($pages > 12 && $i !== 1 && $i !== $pages && abs($i - $page) > 2) { if ($i === 2 || $i === $pages - 1) $h .= '<span>&hellip;</span>'; continue; }
        $h .= '<a class="btn ' . ($i === $page ? '' : 'alt') . ' sm" href="' . htmlspecialchars($base . '?' . http_build_query($qs + ['page' => $i]), ENT_QUOTES, 'UTF-8') . '">' . $i . '</a> ';
    }
    return $h . '</p>';
}

// ---------------------------------------------------------------- uploads
function hr_ensure_dirs() {
    foreach (['', 'photos/', 'docs/'] as $d) if (!is_dir(HR_UPLOAD_DIR . $d)) @mkdir(HR_UPLOAD_DIR . $d, 0755, true);
    if (!is_file(HR_UPLOAD_DIR . '.htaccess')) @file_put_contents(HR_UPLOAD_DIR . '.htaccess', "Require all denied\nOptions -Indexes\n");
}
function hr_safe_path($rel) {          // only ever resolve inside uploads/hr/photos|docs
    $rel = (string)$rel;
    if (!preg_match('#^(photos|docs)/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $rel)) return null;
    return HR_UPLOAD_DIR . $rel;
}
function hr_delete_file($rel) { $p = hr_safe_path($rel); if ($p && is_file($p)) @unlink($p); }

// Returns null (no file chosen) | ['error'=>msg] | ['path','orig','mime','size']
function hr_store_upload($file, $kind) {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) return ['error' => 'Upload failed. Please try again (file may be too large for the server).'];
    if (!is_uploaded_file($file['tmp_name'])) return ['error' => 'Invalid upload.'];
    $orig = preg_replace('/[^\w.\- ]+/u', '_', basename((string)$file['name']));
    $orig = mb_substr($orig, 0, 150);
    $ext  = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (preg_match('/\.(php\d?|phtml|phar|pl|py|cgi|sh|bat|cmd|exe|com|msi|scr|jar|js|html?|svg|htaccess)(\.|$)/i', $orig)) return ['error' => 'This file type is not allowed.'];
    $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 8);
    if ($kind === 'photo') {
        if ($file['size'] > 2 * 1024 * 1024) return ['error' => 'Photo must be smaller than 2 MB.'];
        $info = @getimagesize($file['tmp_name']);
        $ext  = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
        if (!$ext) return ['error' => 'Photo must be a JPG, PNG or WEBP image.'];
        $dir = 'photos/'; $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext];
    } else {
        if ($file['size'] > 5 * 1024 * 1024) return ['error' => 'File must be smaller than 5 MB.'];
        $ok = false;
        if ($ext === 'pdf')                          { $ok = strncmp($head, '%PDF', 4) === 0; $mime = 'application/pdf'; }
        elseif ($ext === 'jpg' || $ext === 'jpeg')   { $ok = strncmp($head, "\xFF\xD8\xFF", 3) === 0; $mime = 'image/jpeg'; $ext = 'jpg'; }
        elseif ($ext === 'png')                      { $ok = strncmp($head, "\x89PNG", 4) === 0; $mime = 'image/png'; }
        elseif ($ext === 'doc')                      { $ok = strncmp($head, "\xD0\xCF\x11\xE0", 4) === 0; $mime = 'application/msword'; }
        elseif ($ext === 'docx')                     { $ok = strncmp($head, 'PK', 2) === 0; $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'; }
        if (!$ok) return ['error' => 'Allowed files: PDF, JPG, PNG, DOC, DOCX (the file content must match its type).'];
        $dir = 'docs/';
    }
    hr_ensure_dirs();
    $rel = $dir . bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], HR_UPLOAD_DIR . $rel)) return ['error' => 'Could not save the file. Check folder permissions on uploads/hr/.'];
    return ['path' => $rel, 'orig' => $orig, 'mime' => $mime, 'size' => (int)$file['size']];
}

// Lookup lists (always from the database)
function hr_departments($conn, $onlyActive = true) {
    return hr_rows($conn, "SELECT id, name, is_active FROM hrm_departments" . ($onlyActive ? " WHERE is_active = 1" : "") . " ORDER BY name");
}
function hr_designations($conn, $onlyActive = true) {
    return hr_rows($conn, "SELECT id, name, department_id, is_active FROM hrm_designations" . ($onlyActive ? " WHERE is_active = 1" : "") . " ORDER BY name");
}
function hr_employee_options($conn, $onlyActive = true) {
    return hr_rows($conn, "SELECT id, emp_code, full_name FROM hrm_employees" . ($onlyActive ? " WHERE " . hr_working_sql() : "") . " ORDER BY full_name");
}

// ---------------------------------------------------------------- attendance maths (shared by attendance + profile + reports)
function hr_month_bounds($month) { $s = $month . '-01'; return [$s, date('Y-m-t', strtotime($s))]; }
function hr_count_weekly_off($start, $end) {
    $n = 0;
    for ($t = strtotime($start), $e = strtotime($end); $t <= $e; $t += 86400) if ((int)date('w', $t) === HR_WEEKLY_OFF) $n++;
    return $n;
}
// $rows = [['att_date'=>..., 'status'=>...], ...] for ONE employee and the month
function hr_summarize($rows, $start, $end) {
    $c = ['Present' => 0, 'Absent' => 0, 'Half Day' => 0, 'Leave' => 0, 'Holiday' => 0];
    $holidayWorking = 0;
    foreach ($rows as $r) {
        if (isset($c[$r['status']])) $c[$r['status']]++;
        if ($r['status'] === 'Holiday' && (int)date('w', strtotime($r['att_date'])) !== HR_WEEKLY_OFF) $holidayWorking++;
    }
    $working = max(0, hr_days_between($start, $end) - hr_count_weekly_off($start, $end) - $holidayWorking);
    $marked = $c['Present'] + $c['Absent'] + $c['Half Day'] + $c['Leave'];
    return ['working' => $working, 'present' => $c['Present'], 'absent' => $c['Absent'], 'half' => $c['Half Day'],
            'leave' => $c['Leave'], 'holiday' => $c['Holiday'], 'unmarked' => max(0, $working - $marked)];
}

// ---------------------------------------------------------------- v24: Letters & Documents + Onboarding (kept in their own files)
require_once __DIR__ . '/hr_letters.php';
require_once __DIR__ . '/hr_onboarding.php';
// ---------------------------------------------------------------- v26: Joining forms, interns, probation (Phase 1)
require_once __DIR__ . '/hr_p1_schema.php';
require_once __DIR__ . '/hr_joining.php';
require_once __DIR__ . '/hr_interns.php';
require_once __DIR__ . '/hr_probation.php';
