<?php
// HR > Letters & Documents (v24): Offer / Joining / Appointment / Other HR letters.
// Loaded from config/hr.php. Reuses: hrm_employees, hrm_sequences (atomic counters), hrm_activity_logs (hr_log), institute_settings (inst()),
// the hr_can() RBAC hook and the hr_* DB helpers. No new PDF library: letters are A4 print pages (same convention as receipt.php).
require_once __DIR__ . '/settings.php';

const HRL_ACCENT = '#1f4e8c';                      // letterhead colour (matches the supplied sample offer letter)
const HRL_STATUSES = ['Draft', 'Generated', 'Issued', 'Cancelled'];

// code = used inside document numbers and counter keys; accept = adds an "Employee Acceptance" block next to the signature
function hrl_types() {
    return [
        'offer'       => ['label' => 'Offer Letter',       'plural' => 'Offer Letters',       'code' => 'OL', 'title' => 'OFFER LETTER',       'accept' => 'I, {name}, accept the above offer.'],
        'joining'     => ['label' => 'Joining Letter',     'plural' => 'Joining Letters',     'code' => 'JL', 'title' => 'JOINING LETTER',     'accept' => ''],
        'appointment' => ['label' => 'Appointment Letter', 'plural' => 'Appointment Letters', 'code' => 'AL', 'title' => 'APPOINTMENT LETTER', 'accept' => 'I, {name}, accept the above terms of appointment.'],
        // v26: internship letters reuse this engine (numbering, templates, generate / issue / cancel, print) - only the fields differ
        'int_offer'   => ['label' => 'Internship Offer Letter',   'plural' => 'Internship Offer Letters',   'code' => 'IO', 'title' => 'INTERNSHIP OFFER LETTER',   'accept' => 'I, {name}, accept the above internship offer.'],
        'int_joining' => ['label' => 'Internship Joining Letter', 'plural' => 'Internship Joining Letters', 'code' => 'IJ', 'title' => 'INTERNSHIP JOINING LETTER', 'accept' => ''],
        'other'       => ['label' => 'Other HR Letter',    'plural' => 'Other HR Letters',    'code' => 'OT', 'title' => 'HR LETTER',          'accept' => ''],
    ];
}
function hrl_type_ok($t) { return isset(hrl_types()[$t]); }
function hrl_is_intern_type($t) { return $t === 'int_offer' || $t === 'int_joining'; }
// letter types that count as the same onboarding step (an internship offer is an offer, an internship joining letter is a joining letter)
function hrl_type_family($t) { return $t === 'offer' ? ['offer', 'int_offer'] : ($t === 'joining' ? ['joining', 'int_joining'] : [(string)$t]); }
function hrl_e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// ------------------------------------------------------------------ placeholders (the ONLY tokens a template may use)
function hrl_placeholders() {
    return [
        'company_name' => 'Company name', 'company_address' => 'Company address', 'company_phone' => 'Company phone', 'company_email' => 'Company e-mail',
        'company_website' => 'Company website', 'company_gstin' => 'Company GSTIN (blank if not configured)',
        'salutation' => 'Mr. / Ms.', 'employee_name' => 'Employee name', 'employee_id' => 'Employee ID', 'employee_address' => 'Employee address',
        'department' => 'Department', 'designation' => 'Designation', 'joining_date' => 'Joining date', 'employment_type' => 'Employment type',
        'work_location' => 'Work location', 'reporting_manager' => 'Reporting manager',
        'annual_ctc' => 'Annual CTC (e.g. Rs. 1,20,000)', 'annual_ctc_words' => 'Annual CTC in words', 'monthly_salary' => 'Monthly gross salary', 'salary_cycle' => 'Salary payment cycle',
        'probation_period' => 'Probation period', 'notice_period' => 'Notice period', 'working_days' => 'Weekly working days', 'weekly_off' => 'Weekly off',
        'working_hours' => 'Working hours', 'joining_deadline' => 'Joining deadline', 'joining_confirmation' => 'Joining confirmation text',
        'document_number' => 'Document number', 'issue_date' => 'Issue date', 'signatory_name' => 'Authorized signatory', 'signatory_designation' => 'Signatory designation',
        // v26 internship letters
        'intern_id' => 'Intern ID', 'internship_role' => 'Internship role', 'internship_start_date' => 'Internship start date', 'internship_end_date' => 'Internship end date',
        'internship_duration' => 'Internship duration', 'stipend' => 'Stipend', 'mentor' => 'Mentor', 'work_mode' => 'Work mode (Onsite / Remote / Hybrid)',
    ];
}
function hrl_blocks() {   // must sit alone on their own line
    return ['employment_table' => 'Table of employment details', 'responsibilities' => 'Bulleted roles & responsibilities', 'terms' => 'Numbered terms & conditions'];
}

// ------------------------------------------------------------------ schema (additive, idempotent; called from hr_boot)
function hrl_create_table($conn, $sql) {
    if ($conn->query($sql)) return true;
    $err = $conn->error;
    $q2 = preg_replace('/,\s*CONSTRAINT\s+\w+\s+FOREIGN KEY\s*\([^)]*\)\s*REFERENCES\s+\w+\s*\([^)]*\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:SET NULL|CASCADE|RESTRICT|NO ACTION))*/i', '', $sql);
    if ($q2 !== $sql && $conn->query($q2)) { error_log('HR letters: table created without foreign keys (' . $err . ')'); return true; }
    error_log('HR letters schema error: ' . $err);
    return false;
}
function hr_migrate_v24($conn) {
    $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $defs = [];
    $defs['hrm_doc_templates'] = "CREATE TABLE IF NOT EXISTS hrm_doc_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        doc_type VARCHAR(12) NOT NULL,
        name VARCHAR(100) NOT NULL,
        title VARCHAR(100) NOT NULL,
        subject VARCHAR(200) DEFAULT NULL,
        body TEXT NOT NULL,
        responsibilities TEXT DEFAULT NULL,
        terms TEXT DEFAULT NULL,
        version INT NOT NULL DEFAULT 1,
        is_default TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_by VARCHAR(60) DEFAULT NULL,
        updated_by VARCHAR(60) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_tpl_name (doc_type, name),
        KEY idx_tpl_type (doc_type, is_active)
    )$T";
    // Official records: employee FK is RESTRICT so letter history can never vanish with an employee (deactivate instead).
    $defs['hrm_documents'] = "CREATE TABLE IF NOT EXISTS hrm_documents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        doc_type VARCHAR(12) NOT NULL,
        document_number VARCHAR(60) DEFAULT NULL,
        title VARCHAR(190) DEFAULT NULL,
        issue_date DATE NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'Draft',
        template_id INT DEFAULT NULL,
        template_version INT DEFAULT NULL,
        data_json MEDIUMTEXT NOT NULL,
        content_html MEDIUMTEXT DEFAULT NULL,
        created_by VARCHAR(60) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        generated_by VARCHAR(60) DEFAULT NULL,
        generated_at DATETIME DEFAULT NULL,
        issued_by VARCHAR(60) DEFAULT NULL,
        issued_at DATETIME DEFAULT NULL,
        cancelled_by VARCHAR(60) DEFAULT NULL,
        cancelled_at DATETIME DEFAULT NULL,
        cancellation_reason VARCHAR(300) DEFAULT NULL,
        UNIQUE KEY uq_doc_number (document_number),
        KEY idx_doc_emp (employee_id, doc_type),
        KEY idx_doc_status (status),
        KEY idx_doc_date (issue_date),
        CONSTRAINT fk_doc_employee FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE RESTRICT ON UPDATE CASCADE,
        CONSTRAINT fk_doc_template FOREIGN KEY (template_id) REFERENCES hrm_doc_templates(id) ON DELETE SET NULL ON UPDATE CASCADE
    )$T";
    $defs['hrm_onboarding_items'] = "CREATE TABLE IF NOT EXISTS hrm_onboarding_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        item_key VARCHAR(30) NOT NULL,
        is_done TINYINT(1) NOT NULL DEFAULT 0,
        note VARCHAR(200) DEFAULT NULL,
        done_by VARCHAR(60) DEFAULT NULL,
        done_at DATETIME DEFAULT NULL,
        UNIQUE KEY uq_onb_item (employee_id, item_key),
        CONSTRAINT fk_onb_employee FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";
    $msgs = [];
    foreach ($defs as $tb => $q) if (!hrl_create_table($conn, $q)) $msgs[] = "Table `$tb` could not be created (see the PHP error log).";

    // onboarding columns on the EXISTING employee table (no new employee table)
    if (!hr_col_info($conn, 'hrm_employees', 'onboarding_status') && !$conn->query("ALTER TABLE hrm_employees ADD COLUMN onboarding_status VARCHAR(30) NOT NULL DEFAULT 'Offer Pending'"))
        error_log('HR v24: add onboarding_status failed: ' . $conn->error);
    if (!hr_col_info($conn, 'hrm_employees', 'offer_accepted_date') && !$conn->query("ALTER TABLE hrm_employees ADD COLUMN offer_accepted_date DATE DEFAULT NULL"))
        error_log('HR v24: add offer_accepted_date failed: ' . $conn->error);
    if (!hr_col_info($conn, 'hrm_employees', 'onboarding_status')) $msgs[] = 'Column hrm_employees.onboarding_status could not be added (the MySQL user needs ALTER rights).';
    if ($msgs) return $msgs;

    // one-time backfill: people already on the payroll are "Joined"; the others keep their current pre-joining stage
    if (!hr_val($conn, "SELECT COUNT(*) FROM hrm_activity_logs WHERE action = 'Migration v24'")) {
        hr_exec($conn, "UPDATE hrm_employees SET onboarding_status = CASE WHEN status = 'Joining Pending' THEN 'Joining Pending' WHEN status = 'Offer Pending' THEN 'Offer Pending' ELSE 'Joined' END");
        hr_exec($conn, "INSERT INTO hrm_activity_logs (actor, module, action, details) VALUES ('system', 'SYSTEM', 'Migration v24', 'HR letters, templates and onboarding applied')");
    }
    if ((int)hr_val($conn, "SELECT COUNT(*) FROM hrm_doc_templates") === 0) hrl_seed_templates($conn);
    return [];
}

function hrl_seed_templates($conn) {
    $respo = "Perform duties related to the assigned {{designation}} position.\nComplete assigned tasks within the given deadlines.\nMaintain professional conduct and workplace discipline.\nFollow company policies and procedures.\nMaintain confidentiality of company and client information.\nWork collaboratively with team members and management.";
    $T = [];
    $T[] = ['offer', 'Standard Offer Letter', 'OFFER LETTER', 'Offer of Employment for the Position of {{designation}}',
"Dear {{employee_name}},

We are pleased to offer you the position of **{{designation}}** at **{{company_name}}**. We believe that your skills, qualifications, and experience will be valuable to our organization.

Your employment will be subject to the following terms and conditions:

{{employment_table}}

## Roles & Responsibilities
{{responsibilities}}

## Terms & Conditions
{{terms}}

We welcome you to **{{company_name}}** and look forward to a successful professional association with you.

Please sign and return a copy of this letter as confirmation of your acceptance of the offer. You are requested to report for duty on {{joining_date}}; this offer will lapse if you do not join on or before {{joining_deadline}}.",
        $respo,
"Confidentiality :: You shall maintain confidentiality regarding company, employee, client, and project information, during and after your employment.
Company Policies :: You shall follow the rules, policies, and professional standards of {{company_name}}, as amended from time to time.
Code of Conduct :: You are expected to maintain professional conduct and workplace discipline at all times.
Company Property :: You shall return all company property provided to you upon separation from the organization.
Performance Review :: Employment may be subject to performance review from time to time.
Leave Policy :: Leave must be taken with prior approval from the concerned authority, as per the company leave policy.
Notice & Termination :: Either party may terminate the employment by providing notice as per company policy and applicable law (notice period: {{notice_period}})."];
    $T[] = ['joining', 'Standard Joining Letter', 'JOINING LETTER', 'Confirmation of Joining - {{designation}}',
"Dear {{employee_name}},

{{joining_confirmation}}

{{employment_table}}

We wish you a successful and rewarding career with **{{company_name}}**.", '', ''];
    $T[] = ['appointment', 'Standard Appointment Letter', 'APPOINTMENT LETTER', 'Letter of Appointment - {{designation}}',
"Dear {{employee_name}},

With reference to your application and the subsequent discussions, we are pleased to appoint you as **{{designation}}** in the **{{department}}** department of **{{company_name}}**, with effect from **{{joining_date}}**, on the following terms and conditions:

{{employment_table}}

## Roles & Responsibilities
{{responsibilities}}

## Terms & Conditions
{{terms}}

Please sign and return a copy of this letter as a token of your acceptance of the above terms of appointment.",
        $respo,
"Probation :: Probation period applicable to you: {{probation_period}}. Confirmation of your services will be communicated in writing.
Salary :: Your gross salary will be {{monthly_salary}} per month (annual CTC {{annual_ctc}}), paid {{salary_cycle}}, subject to statutory deductions.
Working Hours :: Your working hours are {{working_hours}}, {{working_days}} a week, with {{weekly_off}} as the weekly off.
Leave Policy :: Leave must be taken with prior approval from the concerned authority, as per the company leave policy.
Confidentiality :: You shall maintain strict confidentiality regarding company, employee, client, and project information, during and after your employment.
Company Rules :: You shall abide by the rules, policies, code of conduct and professional standards of {{company_name}}, as amended from time to time.
Termination :: Either party may terminate the employment by providing notice as per company policy and applicable law (notice period: {{notice_period}}).
Other Terms :: Any other terms will be communicated in writing by the management."];
    $T[] = ['other', 'General HR Letter', 'HR LETTER', 'Letter from HR',
"Dear {{employee_name}},

This letter is issued by **{{company_name}}** with reference to your employment as {{designation}} (Employee ID {{employee_id}}).

[Write the content of this letter here.]

Regards,", '', ''];
    foreach ($T as $t) {
        hr_exec($conn, "INSERT IGNORE INTO hrm_doc_templates (doc_type, name, title, subject, body, responsibilities, terms, version, is_default, is_active, created_by, updated_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, 1, 'system', 'system')", 'sssssss', [$t[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6]]);
    }
    hr_exec($conn, "INSERT INTO hrm_activity_logs (actor, module, action, details) VALUES ('system', 'HR', 'Template Created', 'Default letter templates added')");
}

// ------------------------------------------------------------------ company data (always from the existing Institute Settings)
function hrl_company() {
    $S = inst_all();
    $phone = trim($S['phone'] . ($S['alt_phone'] !== '' ? ', ' . $S['alt_phone'] : ''));
    return ['name' => $S['institute_name'], 'tagline' => $S['tagline'], 'address' => $S['address'], 'phone' => $phone, 'email' => $S['email'],
            'website' => $S['website'], 'gstin' => $S['gst']];
}
function hrl_set($key, $default = '') { $v = trim((string)inst($key)); return $v !== '' ? $v : $default; }
function hrl_prefix() {
    $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)inst('hr_doc_prefix')));
    if ($p === '') { $b = inst_brand(); $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$b[0])); }
    return $p !== '' ? mb_substr($p, 0, 12) : 'HR';
}
function hrl_default_format($type) { return '{PREFIX}/HR/' . hrl_types()[$type]['code'] . '/{YYYY}/{SEQ}'; }
function hrl_number_format($type) { $f = trim((string)inst('hr_numfmt_' . $type)); return $f !== '' ? $f : hrl_default_format($type); }
// null = valid, otherwise an error text
function hrl_format_check($f) {
    if ($f === '' || mb_strlen($f) > 60) return 'Number format must be 1-60 characters.';
    if (strpos($f, '{SEQ}') === false) return 'Number format must contain {SEQ} (the running number).';
    $rest = str_replace(['{PREFIX}', '{YYYY}', '{YY}', '{SEQ}'], '', $f);
    if (!preg_match('~^[A-Za-z0-9/_.\-]*$~', $rest)) return 'Number format may contain only letters, digits, / - _ . and the tokens {PREFIX} {YYYY} {YY} {SEQ}.';
    return null;
}
function hrl_format_example($type, $year = null, $n = 1) {
    $year = (int)($year ?: date('Y'));
    return strtr(hrl_number_format($type), ['{PREFIX}' => hrl_prefix(), '{YYYY}' => (string)$year, '{YY}' => substr((string)$year, 2), '{SEQ}' => str_pad((string)$n, 4, '0', STR_PAD_LEFT)]);
}

// ------------------------------------------------------------------ document numbering
// One counter row per (type, year) in hrm_sequences, bumped with the LAST_INSERT_ID(expr) trick: atomic, so concurrent requests get different
// numbers, and the counter never goes down, so a number is never handed out twice (cancelled letters keep theirs). Call inside a transaction.
function hrl_next_number($conn, $type, $issueDate) {
    $year = (int)substr((string)$issueDate, 0, 4);
    if ($year < 2000 || $year > 2100) $year = (int)date('Y');
    $fmt = hrl_number_format($type);
    $perYear = strpos($fmt, '{YYYY}') !== false || strpos($fmt, '{YY}') !== false;
    $key = 'doc_' . hrl_types()[$type]['code'] . '_' . ($perYear ? $year : 'all');
    if (hr_exec($conn, "INSERT INTO hrm_sequences (seq_key, last_value) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_value = last_value", 's', [$key]) === false) return null;
    if (hr_exec($conn, "UPDATE hrm_sequences SET last_value = LAST_INSERT_ID(last_value + 1) WHERE seq_key = ?", 's', [$key]) === false) return null;
    $n = (int)hr_val($conn, "SELECT LAST_INSERT_ID()");
    if ($n < 1) return null;
    return strtr($fmt, ['{PREFIX}' => hrl_prefix(), '{YYYY}' => (string)$year, '{YY}' => substr((string)$year, 2), '{SEQ}' => str_pad((string)$n, 4, '0', STR_PAD_LEFT)]);
}

// ------------------------------------------------------------------ small formatters
function hrl_date($ymd) { return ($ymd && $ymd !== '0000-00-00' && hr_date_ok($ymd)) ? date('d/m/Y', strtotime($ymd)) : ''; }
function hrl_money($n) {
    if ($n === '' || $n === null || !is_numeric($n)) return '';
    return preg_replace('/\.00$/', '', fmt_rs((float)$n));          // "Rs. 1,20,000" - plain "Rs." prints in every PDF font (the rupee glyph does not)
}
function hrl_weekday_name($w) { return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][(int)$w % 7]; }
function hrl_status_pill($s) { return hr_pill($s); }

// ------------------------------------------------------------------ employee data -> letter defaults
function hrl_employee($conn, $id) {
    return hr_row($conn, "SELECT e.*, d.name AS dept_name, g.name AS desig_name, m.full_name AS mgr_name
                          FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id LEFT JOIN hrm_designations g ON g.id = e.designation_id
                          LEFT JOIN hrm_employees m ON m.id = e.reporting_manager_id WHERE e.id = ?", 'i', [(int)$id]);
}
function hrl_salutation($gender) { return $gender === 'Male' ? 'Mr.' : ($gender === 'Female' ? 'Ms.' : ''); }
function hrl_address($e) {
    $a = trim((string)($e['current_address'] ?: $e['permanent_address']));
    $parts = array_filter([$a, trim((string)$e['city']), trim((string)$e['state'])], 'strlen');
    $s = implode(', ', $parts);
    $pin = trim((string)$e['pincode']);
    return $pin !== '' ? ($s !== '' ? $s . ' - ' . $pin : $pin) : $s;
}
// Which statuses may receive which letter. Returns null when fine, else a message.
function hrl_check_employee($conn, $type, $e) {
    $st = $e['status'];
    if (in_array($st, ['Terminated', 'Inactive', 'Resigned'], true) && $type !== 'other') return "Onboarding letters cannot be created for an employee whose status is \"$st\".";
    if (hrl_is_intern_type($type) && !hr_intern_by_employee($conn, (int)$e['id'])) return 'Internship letters can only be created for interns (HR > Interns).';
    if ($type === 'joining' || $type === 'appointment' || $type === 'int_joining') {
        if (hr_onb_index(hr_onb_effective($e)) < hr_onb_index('Joined')) return 'This person has not joined yet. Move the intern / employee to Active (Joined) first.';
        if (($type === 'joining' || $type === 'int_joining') && $e['joining_date'] > date('Y-m-d')) return 'The joining date (' . hr_fmt_date($e['joining_date']) . ') is in the future, so a joining letter cannot be generated yet.';
    }
    return null;
}
// Fields shown in the form, pre-filled from the employee record (salary only when the user may see payroll data)
function hrl_defaults($conn, $type, $e, $tpl) {
    $f = [];
    $f['salutation'] = hrl_salutation((string)$e['gender']);
    $f['employee_name'] = $e['full_name']; $f['employee_id'] = $e['emp_code'];
    $f['employee_address'] = hrl_address($e);
    $f['designation'] = (string)$e['desig_name']; $f['department'] = (string)$e['dept_name'];
    $f['employment_type'] = (string)$e['employment_type'];
    $co = hrl_company();
    $f['work_location'] = trim((string)$e['work_location']) !== '' ? $e['work_location'] : $co['address'];
    $f['reporting_manager'] = (string)$e['mgr_name'];
    $f['joining_date'] = (string)$e['joining_date'];
    $f['monthly_salary'] = ''; $f['annual_ctc'] = ''; $f['salary_cycle'] = '';
    if (hr_can('payroll.manage')) {
        $g = (float)$e['gross_salary'];
        if ($g > 0) { $f['monthly_salary'] = rtrim(rtrim(number_format($g, 2, '.', ''), '0'), '.'); $f['annual_ctc'] = rtrim(rtrim(number_format($g * 12, 2, '.', ''), '0'), '.'); }
        $f['salary_cycle'] = (string)$e['payment_cycle'];
    }
    $f['probation_period'] = ((int)$e['probation_applicable'] === 1 && $e['probation_months']) ? $e['probation_months'] . ' months' : 'Not applicable';
    $f['notice_period'] = ($e['notice_period_days'] !== null && $e['notice_period_days'] !== '') ? $e['notice_period_days'] . ' days' : '';
    $f['working_days'] = hrl_set('hr_work_days', '6 days');
    $f['weekly_off'] = hrl_weekday_name(HR_WEEKLY_OFF);
    $f['working_hours'] = hrl_set('hr_work_hours', '10:00 AM to 6:00 PM');
    $f['joining_deadline'] = ($type === 'offer' || $type === 'int_offer') ? (string)$e['joining_date'] : '';
    $f['signatory_name'] = trim((string)inst('director_name'));
    $f['signatory_designation'] = trim((string)inst('signatory_designation'));
    if (hrl_is_intern_type($type)) $f = array_merge($f, hrl_intern_letter_fields($conn, $e));       // v26 (config/hr_interns.php)
    $vars = hrl_vars(['fields' => $f], ['issue_date' => date('Y-m-d'), 'document_number' => ''], $co);
    $f['joining_confirmation'] = $type === 'joining'
        ? hrl_inline_plain('This is to confirm that you have joined {{company_name}} as {{designation}} in the {{department}} department on {{joining_date}}. Your Employee ID is {{employee_id}}.', $vars)
        : ($type === 'int_joining' ? hrl_inline_plain('This is to confirm that you have joined {{company_name}} as {{internship_role}} intern in the {{department}} department on {{joining_date}}. Your Intern ID is {{intern_id}}.', $vars) : '');
    $f['subject'] = $tpl ? hrl_inline_plain((string)$tpl['subject'], $vars) : '';
    return $f;
}

// ------------------------------------------------------------------ template language (safe: everything is escaped, nothing is evaluated)
// Syntax: blank line = new paragraph, "## " heading, "- " bullet, **bold**, {{placeholder}}; {{employment_table}}, {{responsibilities}}, {{terms}} alone on a line.
function hrl_inline_plain($text, $vars) {                // plain-text substitution (used for subjects / default texts)
    return preg_replace_callback('/\{\{(\w+)\}\}/', function ($m) use ($vars) { return $vars[$m[1]] ?? ''; }, (string)$text);
}
function hrl_inline($text, $vars) {                      // -> safe HTML
    $h = hrl_e($text);
    $h = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $h);                         // bold first, so a value containing ** can never inject markup
    return preg_replace_callback('/\{\{(\w+)\}\}/', function ($m) use ($vars) { return hrl_e($vars[$m[1]] ?? ''); }, $h);
}
function hrl_placeholders_used($text) {
    preg_match_all('/\{\{(\w+)\}\}/', (string)$text, $m);
    return array_values(array_unique($m[1]));
}
// Returns null when valid, else a message. $what is only used in the message.
function hrl_template_text_check($text, $what, $allowBlocks) {
    $text = (string)$text;
    if (preg_match('/<\?|<script|<iframe|javascript:/i', $text)) return "$what contains code or script content, which is not allowed.";
    $inline = hrl_placeholders(); $blocks = hrl_blocks();
    foreach (preg_split('/\R/', $text) as $line) {
        $alone = preg_match('/^\s*\{\{(\w+)\}\}\s*$/', $line, $am) ? $am[1] : null;
        foreach (hrl_placeholders_used($line) as $p) {
            if (isset($blocks[$p])) {
                if (!$allowBlocks || $alone !== $p) return "$what: {{" . $p . "}} must be on a line by itself" . ($allowBlocks ? '.' : ' and is only valid in the letter body.');
            } elseif (!isset($inline[$p])) return "$what uses an unknown placeholder {{" . $p . "}}.";
        }
    }
    return null;
}
function hrl_parse_terms($text) {            // "Title :: text" per line
    $out = [];
    foreach (preg_split('/\R/', (string)$text) as $line) {
        $line = trim($line); if ($line === '') continue;
        if (strpos($line, '::') !== false) { [$t, $b] = array_map('trim', explode('::', $line, 2)); $out[] = [$t, $b]; } else $out[] = ['', $line];
    }
    return $out;
}
function hrl_lines($text) { return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$text)), 'strlen')); }

function hrl_terms_html($text, $vars) {
    $items = hrl_parse_terms($text); if (!$items) return '';
    $h = '<ol class="terms">';
    foreach ($items as [$t, $b]) $h .= '<li>' . ($t !== '' ? '<b>' . hrl_inline($t, $vars) . ':</b> ' : '') . hrl_inline($b, $vars) . '</li>';
    return $h . '</ol>';
}
function hrl_bullets_html($text, $vars) {
    $items = hrl_lines($text); if (!$items) return '';
    $h = '<ul class="resp">';
    foreach ($items as $l) $h .= '<li>' . hrl_inline($l, $vars) . '</li>';
    return $h . '</ul>';
}
function hrl_table_rows($type, $f, $vars) {
    $rows = [];
    $add = function ($label, $val) use (&$rows) { if (trim((string)$val) !== '') $rows[] = [$label, $val]; };
    if (hrl_is_intern_type($type)) {
        $add('Intern ID', $vars['intern_id']); $add('Internship Role', $vars['internship_role']); $add('Department', $vars['department']);
        $add('Start Date', $vars['internship_start_date']); $add('End Date', $vars['internship_end_date']); $add('Duration', $vars['internship_duration']);
        $add('Stipend', $vars['stipend']); $add('Mentor', $vars['mentor']); $add('Work Mode', $vars['work_mode']); $add('Work Location', $vars['work_location']);
        if ($type === 'int_offer') { $add('Working Hours', $vars['working_hours']); $add('Joining Deadline', $vars['joining_deadline']); }
        return $rows;
    }
    if ($type === 'joining') {
        $add('Employee ID', $vars['employee_id']); $add('Designation', $vars['designation']); $add('Department', $vars['department']);
        $add('Employment Type', $vars['employment_type']); $add('Joining Date', $vars['joining_date']); $add('Reporting Manager', $vars['reporting_manager']);
        $add('Work Location', $vars['work_location']);
        return $rows;
    }
    $add('Designation', $vars['designation']); $add('Department', $vars['department']); $add('Employee ID', $vars['employee_id']);
    $add('Employment Type', $vars['employment_type']); $add('Joining Date', $vars['joining_date']); $add('Work Location', $vars['work_location']);
    $add('Reporting Manager', $vars['reporting_manager']); $add('Working Hours', $vars['working_hours']);
    $add('Weekly Working Days', $vars['working_days']); $add('Weekly Off', $vars['weekly_off']);
    $add('Monthly Gross Salary', $vars['monthly_salary'] !== '' ? $vars['monthly_salary'] . ' per month' : '');
    $add('Annual CTC', $vars['annual_ctc'] !== '' ? $vars['annual_ctc'] . ' per annum' . ($vars['annual_ctc_words'] !== '' ? ' (' . $vars['annual_ctc_words'] . ')' : '') : '');
    $add('Salary Payment Cycle', $vars['salary_cycle']); $add('Probation Period', $vars['probation_period']); $add('Notice Period', $vars['notice_period']);
    if ($type === 'offer') $add('Joining Deadline', $vars['joining_deadline']);
    return $rows;
}
function hrl_table_html($type, $f, $vars) {
    $rows = hrl_table_rows($type, $f, $vars); if (!$rows) return '';
    $h = '<table class="kv">';
    foreach ($rows as [$k, $v]) $h .= '<tr><th>' . hrl_e($k) . '</th><td>' . hrl_e($v) . '</td></tr>';
    return $h . '</table>';
}

// ------------------------------------------------------------------ variables for placeholder substitution
function hrl_vars($d, $doc, $company) {
    $f = $d['fields'];
    $g = function ($k) use ($f) { return trim((string)($f[$k] ?? '')); };
    $annual = $g('annual_ctc');
    return [
        'company_name' => $company['name'], 'company_address' => $company['address'], 'company_phone' => $company['phone'], 'company_email' => $company['email'],
        'company_website' => $company['website'], 'company_gstin' => $company['gstin'],
        'salutation' => $g('salutation'), 'employee_name' => $g('employee_name'), 'employee_id' => $g('employee_id'), 'employee_address' => $g('employee_address'),
        'department' => $g('department'), 'designation' => $g('designation'), 'joining_date' => hrl_date($g('joining_date')), 'employment_type' => $g('employment_type'),
        'work_location' => $g('work_location'), 'reporting_manager' => $g('reporting_manager'),
        'annual_ctc' => hrl_money($annual), 'annual_ctc_words' => (is_numeric($annual) && (float)$annual > 0) ? inr_words((float)$annual) : '',
        'monthly_salary' => hrl_money($g('monthly_salary')), 'salary_cycle' => $g('salary_cycle'),
        'probation_period' => $g('probation_period'), 'notice_period' => $g('notice_period'), 'working_days' => $g('working_days'), 'weekly_off' => $g('weekly_off'),
        'working_hours' => $g('working_hours'), 'joining_deadline' => hrl_date($g('joining_deadline')), 'joining_confirmation' => $g('joining_confirmation'),
        'document_number' => ($doc['document_number'] ?? '') !== '' ? $doc['document_number'] : '(assigned on generation)',
        'issue_date' => hrl_date($doc['issue_date'] ?? ''), 'signatory_name' => $g('signatory_name'), 'signatory_designation' => $g('signatory_designation'),
        'intern_id' => $g('intern_id'), 'internship_role' => $g('internship_role'), 'internship_start_date' => hrl_date($g('internship_start_date')), 'internship_end_date' => hrl_date($g('internship_end_date')),
        'internship_duration' => $g('internship_duration'), 'stipend' => hrl_stipend_text($g('stipend')), 'mentor' => $g('mentor'), 'work_mode' => $g('work_mode'),
    ];
}
// Placeholders that the letter actually uses but that have no value -> would print a broken sentence, so Generate refuses.
function hrl_missing($type, $d, $vars) {
    $names = hrl_placeholders();
    $text = (string)($d['body'] ?? '') . "\n" . (string)($d['terms'] ?? '') . "\n" . (string)($d['responsibilities'] ?? '');
    $used = hrl_placeholders_used($text);
    $miss = [];
    foreach ($used as $p) if (isset($names[$p]) && $p !== 'document_number' && $p !== 'company_gstin' && trim((string)($vars[$p] ?? '')) === '') $miss[] = $names[$p];
    if (trim((string)($d['fields']['subject'] ?? '')) === '') $miss[] = 'Subject';
    return array_values(array_unique($miss));
}

// Letter body (inside the page): template body with every placeholder replaced. Returns safe HTML.
function hrl_body_html($type, $d, $vars) {
    $html = '';
    $lines = preg_split('/\R/', (string)($d['body'] ?? ''));
    $para = []; $bul = [];
    $flushPara = function () use (&$para, &$html, $vars) { if ($para) { $html .= '<p>' . implode('<br>', array_map(function ($l) use ($vars) { return hrl_inline($l, $vars); }, $para)) . '</p>'; $para = []; } };
    $flushBul = function () use (&$bul, &$html, $vars) { if ($bul) { $html .= '<ul class="resp">'; foreach ($bul as $l) $html .= '<li>' . hrl_inline($l, $vars) . '</li>'; $html .= '</ul>'; $bul = []; } };
    foreach ($lines as $line) {
        $t = trim($line);
        if ($t === '') { $flushPara(); $flushBul(); continue; }
        if (preg_match('/^\{\{(\w+)\}\}$/', $t, $m) && isset(hrl_blocks()[$m[1]])) {
            $flushPara(); $flushBul();
            if ($m[1] === 'employment_table') $html .= hrl_table_html($type, $d['fields'], $vars);
            elseif ($m[1] === 'responsibilities') $html .= hrl_bullets_html($d['responsibilities'] ?? '', $vars);
            else $html .= hrl_terms_html($d['terms'] ?? '', $vars);
            continue;
        }
        if (strncmp($t, '## ', 3) === 0) { $flushPara(); $flushBul(); $html .= '<h3>' . hrl_inline(substr($t, 3), $vars) . '</h3>'; continue; }
        if (strncmp($t, '- ', 2) === 0) { $flushPara(); $bul[] = substr($t, 2); continue; }
        $flushBul(); $para[] = $t;
    }
    $flushPara(); $flushBul();
    return $html;
}
// The frozen part of an issued letter: To-block + subject + body.
function hrl_content_html($type, $d, $vars) {
    $f = $d['fields'];
    $sal = trim((string)($f['salutation'] ?? '')); $name = trim((string)($f['employee_name'] ?? ''));
    $to = '<div class="to"><b>To,</b><br><b>' . hrl_e(trim($sal . ' ' . $name)) . '</b>';
    if (trim((string)($f['employee_address'] ?? '')) !== '') $to .= '<br>' . hrl_e($f['employee_address']);
    $to .= '</div>';
    $subj = '<p class="subj"><b>Subject: ' . hrl_e(trim((string)($f['subject'] ?? ''))) . '</b></p>';
    return $to . $subj . hrl_body_html($type, $d, $vars);
}

// ------------------------------------------------------------------ the printable A4 page
// $mode: 'embed' (no toolbar, used in the preview frame) | 'view' (toolbar) | 'print' | 'dl' (toolbar + auto print)
function hrl_page($doc, $d, $mode = 'view', $back = 'letters.php') {
    $type = $doc['doc_type']; $T = hrl_types()[$type];
    $status = $doc['status'];
    $frozen = $status !== 'Draft' && !empty($doc['content_html']);
    $company = ($frozen && !empty($d['company'])) ? $d['company'] : hrl_company();
    $vars = hrl_vars($d, $doc, $company);
    $content = $frozen ? $doc['content_html'] : hrl_content_html($type, $d, $vars);
    $tplTitle = trim((string)($d['title'] ?? '')) !== '' ? $d['title'] : $T['title'];
    $f = $d['fields'];
    $wm = ['Draft' => 'DRAFT', 'Cancelled' => 'CANCELLED'][$status] ?? '';
    if (!empty($doc['_sample'])) $wm = 'SAMPLE';
    $logo = inst_img('logo', '../');
    $sign = inst_img('signature', '../'); $stamp = inst_img('stamp', '../');
    $showSeal = $status === 'Issued' && trim((string)inst('director_name')) !== '' && strcasecmp(trim((string)inst('director_name')), trim((string)($f['signatory_name'] ?? ''))) === 0;
    $number = ($doc['document_number'] ?? '') !== '' ? $doc['document_number'] : 'Not yet assigned (assigned on generation)';
    $filename = ($doc['document_number'] ?? '') !== '' ? preg_replace('/[^A-Za-z0-9_.-]+/', '-', $doc['document_number']) : 'HR-Letter';
    $contact = [];
    if ($company['phone'] !== '') $contact[] = 'Tel: ' . $company['phone'];
    if ($company['email'] !== '') $contact[] = $company['email'];
    if ($company['website'] !== '') $contact[] = preg_replace('#^https?://#i', '', $company['website']);
    if ($company['gstin'] !== '') $contact[] = 'GSTIN: ' . $company['gstin'];
    $A = HRL_ACCENT;
    ob_start(); ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title><?= hrl_e($filename) ?></title>
<style>
*{box-sizing:border-box}
html,body{margin:0;padding:0}
body{font-family:"Segoe UI",Arial,Helvetica,sans-serif;font-size:10.5pt;line-height:1.5;color:#1b1f24;background:#e9ecf1;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{max-width:210mm;margin:0 auto;padding:10px 12px;text-align:right}
.bar a,.bar button{display:inline-block;padding:8px 16px;margin-left:6px;border:1px solid <?= $A ?>;border-radius:18px;background:#fff;color:<?= $A ?>;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none}
.bar .pri{background:<?= $A ?>;color:#fff}
.bar .note{display:block;margin:6px 0 0;color:#5b6572;font-size:11px;font-weight:400}
.sheet{width:210mm;max-width:100%;margin:0 auto 20px;background:#fff;box-shadow:0 2px 12px rgba(0,0,0,.15);padding:14mm 16mm;position:relative}
.wm{position:absolute;top:42%;left:0;right:0;text-align:center;font-size:84pt;font-weight:800;letter-spacing:6px;transform:rotate(-28deg);color:rgba(190,30,30,.10);pointer-events:none;z-index:0}
.wm.draft{color:rgba(80,90,110,.12)}
.in{position:relative;z-index:1}
table.lh{width:100%;border-collapse:collapse;border-bottom:3px solid <?= $A ?>;margin-bottom:10px}
table.lh td{vertical-align:middle;padding:0 0 8px}
.lh .lg{width:78px}.lh .lg img{max-width:70px;max-height:70px;display:block}
.lh .mk{width:62px;height:62px;line-height:62px;text-align:center;background:<?= $A ?>;color:#fff;font-weight:800;font-size:20px;border-radius:8px}
.lh .nm{font-size:19pt;font-weight:800;color:<?= $A ?>;line-height:1.1}
.lh .tg{font-size:9pt;color:#4b5563;margin-top:2px}
.lh .ct{width:36%;font-size:8.5pt;color:#374151;text-align:right;line-height:1.45}
h1.ttl{margin:10px 0 8px;text-align:center;font-size:15pt;letter-spacing:1px;color:<?= $A ?>}
table.ref{width:100%;border-collapse:collapse;margin-bottom:10px;font-size:9.5pt}
table.ref td{padding:0}table.ref td.r{text-align:right}
.to{margin:8px 0 8px}
p{margin:0 0 8px;text-align:justify}
p.subj{margin:8px 0}
h3{margin:12px 0 4px;font-size:10.5pt;color:<?= $A ?>;page-break-after:avoid}
table.kv{width:100%;border-collapse:collapse;margin:6px 0 10px;font-size:10pt}
table.kv th,table.kv td{padding:4px 8px;text-align:left;vertical-align:top;border-bottom:1px solid #e5e9f0;page-break-inside:avoid}
table.kv th{width:34%;color:<?= $A ?>;font-weight:700;background:#f2f6fb}
ul.resp{margin:2px 0 8px;padding-left:20px}ul.resp li{margin:0 0 2px}
ol.terms{margin:2px 0 8px;padding-left:22px}ol.terms li{margin:0 0 3px;text-align:justify;page-break-inside:avoid}
table.sg{width:100%;border-collapse:collapse;margin-top:16px;page-break-inside:avoid}
table.sg td{width:50%;vertical-align:top;padding:0 10px 0 0;font-size:10pt}
table.sg .h{font-weight:700;color:<?= $A ?>;margin-bottom:4px}
.sgimg{height:46px}.sgimg img{max-height:46px;max-width:150px}
.sgl{border-bottom:1px solid #111;height:34px;margin:2px 0 5px;width:80%}
.ft{margin-top:14px;border-top:1px solid #c9d3e0;padding-top:5px;text-align:center;font-size:8pt;color:#566170}
@page{size:A4;margin:12mm 0 14mm 0;@bottom-right{content:"Page " counter(page) " of " counter(pages);font-size:8pt;color:#566170;margin-right:16mm}}
@media print{
 body{background:#fff}.bar{display:none!important}
 .sheet{width:auto;margin:0;box-shadow:none;padding:2mm 16mm 0}
 .wm{position:fixed}
}
@media screen and (max-width:700px){
 .sheet{padding:14px 12px}.lh .ct{display:none}.lh .nm{font-size:15pt}.wm{font-size:44pt}
}
</style></head><body>
<?php if ($mode !== 'embed'): ?>
<div class="bar"><a href="<?= hrl_e($back) ?>">&larr; Back</a>
<?php if (!empty($doc['_can_download'])): ?>
 <a href="letter_print.php?id=<?= (int)$doc['id'] ?>&amp;print=1">Print</a><a class="pri" href="letter_print.php?id=<?= (int)$doc['id'] ?>&amp;dl=1">Download PDF</a>
 <span class="note">Tip: in the print window choose <b>Save as PDF</b> as the destination. The file is named after the document number.</span>
<?php elseif ($status === 'Draft'): ?><span class="note">Draft preview &mdash; generate the letter to get a document number and a printable copy.</span><?php endif; ?>
</div>
<?php endif; ?>
<div class="sheet"><?php if ($wm !== ''): ?><div class="wm<?= $status === 'Draft' || $wm === 'SAMPLE' ? ' draft' : '' ?>"><?= hrl_e($wm) ?></div><?php endif; ?>
<div class="in">
<table class="lh"><tr>
 <td class="lg"><?php if ($logo): ?><img src="<?= hrl_e($logo) ?>" alt=""><?php else: $b = inst_brand(); ?><div class="mk"><?= hrl_e(mb_substr((string)$b[0], 0, 3)) ?></div><?php endif; ?></td>
 <td><div class="nm"><?= hrl_e($company['name']) ?></div><?php if ($company['tagline'] !== ''): ?><div class="tg"><?= hrl_e($company['tagline']) ?></div><?php endif; ?></td>
 <td class="ct"><?= hrl_e($company['address']) ?><?php foreach ($contact as $c): ?><br><?= hrl_e($c) ?><?php endforeach; ?></td>
</tr></table>
<h1 class="ttl"><?= hrl_e($tplTitle) ?></h1>
<table class="ref"><tr><td><b>Ref. No.:</b> <?= hrl_e($number) ?></td><td class="r"><b>Date:</b> <?= hrl_e(hrl_date($doc['issue_date'])) ?></td></tr></table>
<?= $content ?>
<table class="sg"><tr>
 <td><div class="h">For <?= hrl_e($company['name']) ?></div>Authorized Signatory
  <div class="sgimg"><?php if ($showSeal && $sign): ?><img src="<?= hrl_e($sign) ?>" alt=""><?php endif; ?></div>
  <div class="sgl"></div>
  Name: <b><?= hrl_e($f['signatory_name'] ?? '') ?></b><br>Designation: <?= hrl_e($f['signatory_designation'] ?? '') ?>
  <?php if ($showSeal && $stamp): ?><div class="sgimg" style="margin-top:4px"><img src="<?= hrl_e($stamp) ?>" alt=""></div><?php endif; ?></td>
 <?php if ($T['accept'] !== ''): ?>
 <td><div class="h">Employee Acceptance</div><?= hrl_e(str_replace('{name}', (string)($f['employee_name'] ?? ''), $T['accept'])) ?>
  <div class="sgimg"></div><div class="sgl"></div>
  Employee Signature<br>Name: <b><?= hrl_e($f['employee_name'] ?? '') ?></b><br>Date: ____ / ____ / ________</td>
 <?php else: ?><td></td><?php endif; ?>
</tr></table>
<div class="ft"><?= hrl_e($company['name']) ?><?php if ($company['address'] !== ''): ?> &bull; <?= hrl_e($company['address']) ?><?php endif; ?><?php if ($status === 'Issued' || $status === 'Generated'): ?><br>This is a computer-generated document. Document No. <?= hrl_e($doc['document_number']) ?>.<?php endif; ?></div>
</div></div>
<?php if ($mode === 'print' || $mode === 'dl'): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},350);});</script><?php endif; ?>
</body></html>
<?php
    return ob_get_clean();
}

// ------------------------------------------------------------------ documents: read / validate / lifecycle
function hrl_doc($conn, $id) {
    $r = hr_row($conn, "SELECT x.*, e.full_name, e.emp_code, e.status AS emp_status FROM hrm_documents x JOIN hrm_employees e ON e.id = x.employee_id WHERE x.id = ?", 'i', [(int)$id]);
    if ($r) { $r['data'] = json_decode((string)$r['data_json'], true); if (!is_array($r['data']) || !isset($r['data']['fields'])) $r['data'] = ['fields' => []]; }
    return $r;
}
function hrl_template($conn, $id) { return hr_row($conn, "SELECT * FROM hrm_doc_templates WHERE id = ?", 'i', [(int)$id]); }
function hrl_templates_for($conn, $type, $onlyActive = true) {
    return hr_rows($conn, "SELECT * FROM hrm_doc_templates WHERE doc_type = ?" . ($onlyActive ? " AND is_active = 1" : "") . " ORDER BY is_default DESC, name", 's', [$type]);
}
function hrl_default_template($conn, $type) {
    $t = hrl_templates_for($conn, $type, true);
    return $t ? $t[0] : null;
}
// Editable form fields per letter type (whitelist for POST)
function hrl_field_keys($type) {
    $base = ['employee_address', 'designation', 'department', 'employment_type', 'work_location', 'reporting_manager', 'joining_date', 'subject', 'signatory_name', 'signatory_designation'];
    if ($type === 'offer' || $type === 'appointment') $base = array_merge($base, ['annual_ctc', 'monthly_salary', 'salary_cycle', 'probation_period', 'notice_period', 'working_days', 'weekly_off', 'working_hours']);
    if ($type === 'offer') $base[] = 'joining_deadline';
    if ($type === 'joining') $base[] = 'joining_confirmation';
    if (hrl_is_intern_type($type)) {                                                  // v26: internship letters have no CTC / probation fields
        $base = array_merge($base, ['intern_id', 'stipend', 'internship_role', 'internship_start_date', 'internship_end_date', 'internship_duration', 'mentor', 'work_mode', 'working_days', 'weekly_off', 'working_hours']);
        $base[] = $type === 'int_offer' ? 'joining_deadline' : 'joining_confirmation';
    }
    return $base;
}
// Validate + normalise posted input. Returns [errors[], fields[], terms, responsibilities, body, issue_date]
function hrl_read_post($conn, $type, $emp, $tpl, $existing = null) {
    global $HR;
    $err = []; $P = (isset($_POST['f']) && is_array($_POST['f'])) ? $_POST['f'] : [];
    $f = [];
    // identity always comes from the employee record, never from the browser
    $f['employee_name'] = $emp['full_name']; $f['employee_id'] = $emp['emp_code']; $f['salutation'] = hrl_salutation((string)$emp['gender']);
    foreach (hrl_field_keys($type) as $k) $f[$k] = mb_substr(trim((string)($P[$k] ?? '')), 0, $k === 'joining_confirmation' ? 1000 : 300);
    $f['joining_confirmation'] = $f['joining_confirmation'] ?? '';
    if (hrl_is_intern_type($type)) { $ri = hr_intern_by_employee($conn, (int)$emp['id']); $f['intern_id'] = $ri ? (string)$ri['intern_code'] : ''; }      // v26: from the record, never from the browser
    $issue = trim((string)($_POST['issue_date'] ?? ''));
    if (!hr_date_ok($issue)) $err[] = 'Letter date is not valid.';
    elseif ($issue < '2000-01-01' || $issue > date('Y-m-d', strtotime('+1 year'))) $err[] = 'Letter date looks wrong. Please check it.';
    if ($f['subject'] === '') $err[] = 'Subject is required.';
    foreach (['signatory_name' => 'Authorized signatory name', 'signatory_designation' => 'Signatory designation'] as $k => $l) if ($f[$k] === '') $err[] = "$l is required.";
    // joining letter: the joining date comes from the employee record unless the user holds the override permission (decided before validation)
    if (($type === 'joining' || $type === 'int_joining') && !hr_can('hr.documents.override')) $f['joining_date'] = (string)$emp['joining_date'];
    if ($type !== 'other') {
        foreach (['designation' => 'Designation', 'department' => 'Department', 'employment_type' => 'Employment type', 'work_location' => 'Work location'] as $k => $l) if ($f[$k] === '') $err[] = "$l is required.";
        if (!hr_date_ok($f['joining_date'])) $err[] = 'Joining date is required.';
    } else {
        foreach (['joining_date'] as $k) if ($f[$k] !== '' && !hr_date_ok($f[$k])) $err[] = 'Joining date is not valid.';
    }
    if ($type === 'joining' || $type === 'int_joining') {
        if (hr_can('hr.documents.override') && hr_date_ok($f['joining_date']) && $f['joining_date'] > date('Y-m-d')) $err[] = 'The joining date cannot be in the future for a joining letter.';
        if ($f['joining_confirmation'] === '') $err[] = 'Joining confirmation text is required.';
    }
    if ($type === 'offer' || $type === 'appointment') {
        foreach (['annual_ctc' => 'Annual CTC', 'monthly_salary' => 'Monthly gross salary'] as $k => $l) {
            $n = hr_num($f[$k]);
            if ($n === null || $n <= 0 || $n > 100000000) $err[] = "$l must be a positive amount.";
            else $f[$k] = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        }
        if (is_numeric($f['annual_ctc']) && is_numeric($f['monthly_salary']) && (float)$f['annual_ctc'] + 0.01 < (float)$f['monthly_salary'] * 12 - 0.5)
            $err[] = 'Annual CTC cannot be less than 12 x the monthly gross salary.';
        if (!in_array($f['salary_cycle'], $HR['cycles'], true)) $err[] = 'Select a valid salary payment cycle.';
        foreach (['probation_period' => 'Probation period', 'notice_period' => 'Notice period', 'working_days' => 'Weekly working days', 'weekly_off' => 'Weekly off', 'working_hours' => 'Working hours'] as $k => $l)
            if ($f[$k] === '') $err[] = "$l is required.";
    }
    if ($type === 'offer' || $type === 'int_offer') {
        if (!hr_date_ok($f['joining_deadline'])) $err[] = 'Joining deadline is required.';
        elseif (hr_date_ok($f['joining_date']) && $f['joining_deadline'] < $f['joining_date']) $err[] = 'Joining deadline cannot be before the joining date.';
    }
    if (hrl_is_intern_type($type)) $err = array_merge($err, hrl_intern_letter_check($conn, $emp, $f));            // v26 (config/hr_interns.php)
    $terms = ($type === 'other') ? '' : str_replace("\r", '', mb_substr(trim((string)($_POST['terms'] ?? '')), 0, 8000));
    $resp  = ($type === 'offer' || $type === 'appointment' || $type === 'int_offer') ? str_replace("\r", '', mb_substr(trim((string)($_POST['responsibilities'] ?? '')), 0, 4000)) : '';
    // body: frozen from the template at creation; only "other" letters let HR edit the wording
    $body = $existing ? (string)($existing['data']['body'] ?? '') : (string)($tpl['body'] ?? '');
    if ($type === 'other') { $body = str_replace("\r", '', mb_substr(trim((string)($_POST['body'] ?? '')), 0, 20000)); if ($body === '') $err[] = 'Letter content is required.'; }
    if ($m = hrl_template_text_check($terms, 'Terms', false)) $err[] = $m;
    if ($m = hrl_template_text_check($resp, 'Responsibilities', false)) $err[] = $m;
    if ($m = hrl_template_text_check($body, 'Letter content', true)) $err[] = $m;
    foreach (hrl_parse_terms($terms) as [$t, $b]) if ($b === '') { $err[] = 'Every term needs some text after "::".'; break; }
    return [$err, $f, $terms, $resp, $body, $issue];
}
// Only one live (Draft / Generated / Issued) onboarding letter of each kind per employee; cancel it first to issue a new version.
function hrl_duplicate_check($conn, $type, $empId, $exceptId = 0) {
    if ($type === 'other') return null;
    $r = hr_row($conn, "SELECT id, document_number, status FROM hrm_documents WHERE employee_id = ? AND doc_type = ? AND status <> 'Cancelled' AND id <> ? LIMIT 1", 'isi', [$empId, $type, (int)$exceptId]);
    if (!$r) return null;
    return 'This employee already has a ' . hrl_types()[$type]['label'] . ' (' . ($r['document_number'] ?: 'draft') . ', ' . $r['status'] . '). '
         . ($r['status'] === 'Draft' ? 'Edit that draft instead.' : 'Cancel it first if a new version is needed.');
}
function hrl_data_json($type, $f, $terms, $resp, $body, $tpl, $company = null) {
    $d = ['fields' => $f, 'terms' => $terms, 'responsibilities' => $resp, 'body' => $body, 'title' => (string)($tpl['title'] ?? hrl_types()[$type]['title'])];
    if ($company) $d['company'] = $company;
    return json_encode($d, JSON_UNESCAPED_UNICODE);
}

function hrl_log_doc($conn, $action, $doc, $extra = '') {
    $T = hrl_types()[$doc['doc_type']]['label'];
    hr_log($conn, $action, (int)$doc['id'], trim($T . ' ' . ($doc['document_number'] ?: '(draft)') . ' | ' . $doc['emp_code'] . ' ' . $doc['full_name'] . ($extra !== '' ? ' | ' . $extra : '')), (int)$doc['employee_id']);
}
function hrl_doc_actions() {
    $a = ['Document Cancelled', 'Draft Document Deleted', 'Document Downloaded', 'Document Printed'];
    foreach (hrl_types() as $t) foreach (['Created', 'Updated', 'Generated', 'Issued'] as $s) $a[] = $t['label'] . ' ' . $s;
    return $a;
}

// Draft -> Generated: assigns the unique number, freezes the wording. Returns [bool ok, string message]
function hrl_generate($conn, $id) {
    $conn->begin_transaction();
    $doc = hr_row($conn, "SELECT x.*, e.full_name, e.emp_code FROM hrm_documents x JOIN hrm_employees e ON e.id = x.employee_id WHERE x.id = ? FOR UPDATE", 'i', [(int)$id]);
    if (!$doc) { $conn->rollback(); return [false, 'Document not found.']; }
    if ($doc['status'] !== 'Draft' || $doc['document_number'] !== null) { $conn->rollback(); return [false, 'Only a draft can be generated (it may already have been generated).']; }
    $d = json_decode((string)$doc['data_json'], true);
    if (!is_array($d) || !isset($d['fields'])) { $conn->rollback(); return [false, 'The draft data is damaged. Please create the letter again.']; }
    $type = $doc['doc_type'];
    $emp = hrl_employee($conn, $doc['employee_id']);
    if (!$emp) { $conn->rollback(); return [false, 'Employee not found.']; }
    if ($m = hrl_check_employee($conn, $type, $emp)) { $conn->rollback(); return [false, $m]; }
    if ($m = hrl_duplicate_check($conn, $type, (int)$doc['employee_id'], (int)$doc['id'])) { $conn->rollback(); return [false, $m]; }
    $company = hrl_company();
    $vars0 = hrl_vars($d, $doc, $company);
    if ($miss = hrl_missing($type, $d, $vars0)) { $conn->rollback(); return [false, 'These values are used by the letter but are empty: ' . implode(', ', $miss) . '. Edit the draft and fill them in.']; }
    $d['company'] = $company;
    for ($try = 0; $try < 5; $try++) {
        $no = hrl_next_number($conn, $type, $doc['issue_date']);
        if ($no === null) { $conn->rollback(); return [false, 'Could not allocate a document number. Please try again.']; }
        $docN = $doc; $docN['document_number'] = $no;
        $content = hrl_content_html($type, $d, hrl_vars($d, $docN, $company));
        $r = hr_exec($conn, "UPDATE hrm_documents SET document_number = ?, status = 'Generated', content_html = ?, data_json = ?, generated_by = ?, generated_at = NOW()
                             WHERE id = ? AND status = 'Draft' AND document_number IS NULL",
                     'ssssi', [$no, $content, json_encode($d, JSON_UNESCAPED_UNICODE), hr_actor(), (int)$id]);
        if ($r === false && (int)$GLOBALS['hr_errno'] === 1062) continue;                 // that number string already exists (e.g. a format was reused): take the next one
        if ($r === false || $r < 1) { $conn->rollback(); return [false, 'Could not generate the document. Please try again.']; }
        $conn->commit();
        $doc['document_number'] = $no;
        hrl_log_doc($conn, hrl_types()[$type]['label'] . ' Generated', $doc);
        hr_onb_on_letter($conn, $type, 'Generated', (int)$doc['employee_id']);
        return [true, $no];
    }
    $conn->rollback();
    return [false, 'Could not find a free document number. Please check the number format in Templates.'];
}
function hr_actor() { return $_SESSION['admin_name'] ?? (defined('ADMIN_USER') ? ADMIN_USER : 'admin'); }

function hrl_issue($conn, $id) {
    $doc = hrl_doc($conn, $id);
    if (!$doc) return [false, 'Document not found.'];
    $emp = hrl_employee($conn, $doc['employee_id']);
    $r = hr_exec($conn, "UPDATE hrm_documents SET status = 'Issued', issued_by = ?, issued_at = NOW() WHERE id = ? AND status = 'Generated'", 'si', [hr_actor(), (int)$id]);
    if ($r === false || $r < 1) return [false, 'Only a generated document can be issued (it may already be issued or cancelled).'];
    hrl_log_doc($conn, hrl_types()[$doc['doc_type']]['label'] . ' Issued', $doc);
    hr_onb_on_letter($conn, $doc['doc_type'], 'Issued', (int)$doc['employee_id']);
    return [true, $doc['document_number']];
}
function hrl_cancel($conn, $id, $reason) {
    $reason = mb_substr(trim($reason), 0, 300);
    if (mb_strlen($reason) < 5) return [false, 'Please give a reason for cancelling (at least 5 characters).'];
    $doc = hrl_doc($conn, $id);
    if (!$doc) return [false, 'Document not found.'];
    $r = hr_exec($conn, "UPDATE hrm_documents SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancellation_reason = ? WHERE id = ? AND status IN ('Generated', 'Issued')", 'ssi', [hr_actor(), $reason, (int)$id]);
    if ($r === false || $r < 1) return [false, 'Only generated or issued documents can be cancelled. Delete a draft instead.'];
    hrl_log_doc($conn, 'Document Cancelled', $doc, 'Reason: ' . $reason);
    hr_onb_on_letter($conn, $doc['doc_type'], 'Cancelled', (int)$doc['employee_id']);
    return [true, $doc['document_number']];
}
// Drafts have no number and no legal standing, so (only) they can be removed
function hrl_delete_draft($conn, $id) {
    $doc = hrl_doc($conn, $id);
    if (!$doc) return [false, 'Document not found.'];
    $r = hr_exec($conn, "DELETE FROM hrm_documents WHERE id = ? AND status = 'Draft' AND document_number IS NULL", 'i', [(int)$id]);
    if ($r === false || $r < 1) return [false, 'Only an un-numbered draft can be deleted.'];
    hrl_log_doc($conn, 'Draft Document Deleted', $doc);
    return [true, ''];
}
// Sample data for template previews
function hrl_sample_doc($type, $tpl) {
    $f = ['salutation' => 'Mr.', 'employee_name' => 'Sample Employee', 'employee_id' => 'EMP-2026-0000', 'employee_address' => '12 Sample Street, Noida, Uttar Pradesh - 201301',
          'designation' => 'UI/UX Designer', 'department' => 'Software Development', 'employment_type' => 'Full Time', 'work_location' => hrl_company()['address'],
          'reporting_manager' => 'Sample Manager', 'joining_date' => date('Y-m-d'), 'annual_ctc' => '240000', 'monthly_salary' => '20000', 'salary_cycle' => 'Monthly',
          'probation_period' => '3 months', 'notice_period' => '30 days', 'working_days' => '6 days', 'weekly_off' => 'Sunday', 'working_hours' => '10:00 AM to 6:00 PM',
          'joining_deadline' => date('Y-m-d', strtotime('+7 days')), 'joining_confirmation' => 'This is to confirm that you have joined us on the date mentioned above.',
          'intern_id' => 'INT-2026-0000', 'internship_role' => 'Web Development Intern', 'internship_start_date' => date('Y-m-d'), 'internship_end_date' => date('Y-m-d', strtotime('+3 months')),
          'internship_duration' => '3 months', 'stipend' => '5000', 'mentor' => 'Sample Mentor', 'work_mode' => 'Onsite',
          'subject' => (string)$tpl['subject'], 'signatory_name' => hrl_set('director_name', 'Authorized Signatory'), 'signatory_designation' => hrl_set('signatory_designation', 'Director')];
    $f['subject'] = hrl_inline_plain($f['subject'], hrl_vars(['fields' => $f], ['issue_date' => date('Y-m-d')], hrl_company()));
    $doc = ['id' => 0, 'doc_type' => $type, 'status' => 'Draft', 'document_number' => '', 'issue_date' => date('Y-m-d'), '_sample' => 1, 'content_html' => null];
    $d = ['fields' => $f, 'terms' => (string)$tpl['terms'], 'responsibilities' => (string)$tpl['responsibilities'], 'body' => (string)$tpl['body'], 'title' => (string)$tpl['title']];
    return [$doc, $d];
}
