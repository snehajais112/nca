<?php
// HR Phase 1 (v26) schema: Joining Forms, Interns, Probation history. Called from hr_boot().
// Additive + idempotent (CREATE TABLE IF NOT EXISTS, one-time marker rows). NOTHING existing is altered or dropped:
//   - hrm_employees keeps every column; probation uses the columns that already exist (probation_applicable, probation_months,
//     probation_start_date, probation_end_date, confirmation_date, confirmation_status).
//   - hrm_activity_logs, hrm_documents, hrm_employee_documents, hrm_id_cards, hrm_onboarding_items, hrm_sequences are reused as they are.
// New tables: hrm_joining_forms, hrm_joining_form_documents, hrm_interns, hrm_internship_history, hrm_internship_evaluations, hrm_probation_history.

function hr_migrate_v26($conn) {
    $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $defs = [];

    // One joining form per employee (UNIQUE employee_id). employee_id stays NULL until the form is linked / verified.
    $defs['hrm_joining_forms'] = "CREATE TABLE IF NOT EXISTS hrm_joining_forms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        form_no VARCHAR(20) NOT NULL,
        employee_id INT DEFAULT NULL,
        status VARCHAR(14) NOT NULL DEFAULT 'Draft',
        full_name VARCHAR(120) NOT NULL,
        parent_name VARCHAR(120) DEFAULT NULL,
        dob DATE DEFAULT NULL,
        gender VARCHAR(10) DEFAULT NULL,
        mobile VARCHAR(20) NOT NULL,
        email VARCHAR(150) DEFAULT NULL,
        photo VARCHAR(120) DEFAULT NULL,
        current_address VARCHAR(300) DEFAULT NULL,
        permanent_address VARCHAR(300) DEFAULT NULL,
        city VARCHAR(80) DEFAULT NULL,
        state VARCHAR(80) DEFAULT NULL,
        pincode VARCHAR(10) DEFAULT NULL,
        em_name VARCHAR(120) DEFAULT NULL,
        em_relation VARCHAR(40) DEFAULT NULL,
        em_phone VARCHAR(20) DEFAULT NULL,
        em_address VARCHAR(300) DEFAULT NULL,
        pan_no VARCHAR(10) DEFAULT NULL,
        aadhaar_no VARCHAR(12) DEFAULT NULL,
        uan_no VARCHAR(20) DEFAULT NULL,
        esi_no VARCHAR(25) DEFAULT NULL,
        edu_qualification VARCHAR(80) DEFAULT NULL,
        edu_university VARCHAR(150) DEFAULT NULL,
        edu_passing_year VARCHAR(4) DEFAULT NULL,
        edu_details VARCHAR(500) DEFAULT NULL,
        exp_type VARCHAR(12) NOT NULL DEFAULT 'Fresher',
        prev_company VARCHAR(150) DEFAULT NULL,
        prev_designation VARCHAR(100) DEFAULT NULL,
        prev_experience VARCHAR(60) DEFAULT NULL,
        prev_salary DECIMAL(12,2) DEFAULT NULL,
        joining_date DATE DEFAULT NULL,
        department_id INT DEFAULT NULL,
        designation_id INT DEFAULT NULL,
        reporting_manager_id INT DEFAULT NULL,
        employment_type VARCHAR(20) NOT NULL DEFAULT 'Full Time',
        employee_type VARCHAR(20) NOT NULL DEFAULT 'Employee',
        work_location VARCHAR(100) DEFAULT NULL,
        work_mode VARCHAR(10) NOT NULL DEFAULT 'Onsite',
        probation_applicable TINYINT(1) NOT NULL DEFAULT 0,
        probation_months TINYINT UNSIGNED DEFAULT NULL,
        notice_period_days SMALLINT UNSIGNED DEFAULT NULL,
        bank_holder VARCHAR(120) DEFAULT NULL,
        bank_name VARCHAR(100) DEFAULT NULL,
        bank_account VARCHAR(25) DEFAULT NULL,
        bank_ifsc VARCHAR(11) DEFAULT NULL,
        bank_branch VARCHAR(100) DEFAULT NULL,
        declaration_accepted TINYINT(1) NOT NULL DEFAULT 0,
        terms_accepted TINYINT(1) NOT NULL DEFAULT 0,
        signature_name VARCHAR(120) DEFAULT NULL,
        signature_date DATE DEFAULT NULL,
        identity_verified TINYINT(1) NOT NULL DEFAULT 0,
        bank_verified TINYINT(1) NOT NULL DEFAULT 0,
        documents_verified TINYINT(1) NOT NULL DEFAULT 0,
        hr_remarks VARCHAR(500) DEFAULT NULL,
        rejection_reason VARCHAR(300) DEFAULT NULL,
        submitted_at DATETIME DEFAULT NULL,
        submitted_by VARCHAR(60) DEFAULT NULL,
        review_started_at DATETIME DEFAULT NULL,
        review_started_by VARCHAR(60) DEFAULT NULL,
        verified_at DATETIME DEFAULT NULL,
        verified_by VARCHAR(60) DEFAULT NULL,
        rejected_at DATETIME DEFAULT NULL,
        rejected_by VARCHAR(60) DEFAULT NULL,
        completed_at DATETIME DEFAULT NULL,
        created_by VARCHAR(60) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_jf_no (form_no),
        UNIQUE KEY uq_jf_emp (employee_id),
        KEY idx_jf_status (status),
        KEY idx_jf_join (joining_date),
        KEY idx_jf_email (email),
        KEY idx_jf_mobile (mobile),
        KEY idx_jf_name (full_name),
        CONSTRAINT fk_jf_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_jf_dept FOREIGN KEY (department_id) REFERENCES hrm_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_jf_desig FOREIGN KEY (designation_id) REFERENCES hrm_designations(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_jf_mgr FOREIGN KEY (reporting_manager_id) REFERENCES hrm_employees(id) ON DELETE SET NULL ON UPDATE CASCADE
    )$T";

    // Document checklist of a joining form (one row per checklist item; a missing row = still pending). file_path is NULL for "Not Applicable".
    $defs['hrm_joining_form_documents'] = "CREATE TABLE IF NOT EXISTS hrm_joining_form_documents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        joining_form_id INT NOT NULL,
        doc_key VARCHAR(20) NOT NULL,
        status VARCHAR(14) NOT NULL DEFAULT 'Received',
        file_path VARCHAR(160) DEFAULT NULL,
        original_name VARCHAR(190) DEFAULT NULL,
        mime_type VARCHAR(100) DEFAULT NULL,
        file_size INT NOT NULL DEFAULT 0,
        remarks VARCHAR(200) DEFAULT NULL,
        employee_doc_id INT DEFAULT NULL,
        verified_by VARCHAR(60) DEFAULT NULL,
        verified_at DATETIME DEFAULT NULL,
        uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_jfd_item (joining_form_id, doc_key),
        KEY idx_jfd_status (status),
        CONSTRAINT fk_jfd_form FOREIGN KEY (joining_form_id) REFERENCES hrm_joining_forms(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";

    // Internship lifecycle. employee_id links to the employee record that carries letters / ID card / documents / attendance
    // (the existing letter, ID-card and document systems are keyed on hrm_employees.id, so they are reused instead of duplicated).
    $defs['hrm_interns'] = "CREATE TABLE IF NOT EXISTS hrm_interns (
        id INT AUTO_INCREMENT PRIMARY KEY,
        intern_code VARCHAR(20) NOT NULL,
        employee_id INT DEFAULT NULL,
        full_name VARCHAR(120) NOT NULL,
        photo VARCHAR(120) DEFAULT NULL,
        email VARCHAR(150) DEFAULT NULL,
        phone VARCHAR(20) NOT NULL,
        college VARCHAR(150) DEFAULT NULL,
        department_id INT DEFAULT NULL,
        internship_role VARCHAR(100) NOT NULL,
        mentor_id INT DEFAULT NULL,
        start_date DATE DEFAULT NULL,
        end_date DATE DEFAULT NULL,
        original_end_date DATE DEFAULT NULL,
        stipend DECIMAL(10,2) NOT NULL DEFAULT 0,
        work_mode VARCHAR(10) NOT NULL DEFAULT 'Onsite',
        status VARCHAR(16) NOT NULL DEFAULT 'Applied',
        joining_date DATE DEFAULT NULL,
        completion_date DATE DEFAULT NULL,
        remarks VARCHAR(500) DEFAULT NULL,
        created_by VARCHAR(60) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_intern_code (intern_code),
        UNIQUE KEY uq_intern_emp (employee_id),
        UNIQUE KEY uq_intern_email (email),
        UNIQUE KEY uq_intern_phone (phone),
        KEY idx_intern_status (status),
        KEY idx_intern_dept (department_id),
        KEY idx_intern_end (end_date),
        KEY idx_intern_name (full_name),
        CONSTRAINT fk_intern_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_intern_dept FOREIGN KEY (department_id) REFERENCES hrm_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT fk_intern_mentor FOREIGN KEY (mentor_id) REFERENCES hrm_employees(id) ON DELETE SET NULL ON UPDATE CASCADE
    )$T";

    // Internship timeline: every status change, extension (old + new end date), completion, termination, evaluation. Never rewritten.
    $defs['hrm_internship_history'] = "CREATE TABLE IF NOT EXISTS hrm_internship_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        intern_id INT NOT NULL,
        event VARCHAR(30) NOT NULL,
        from_status VARCHAR(16) DEFAULT NULL,
        to_status VARCHAR(16) DEFAULT NULL,
        old_end_date DATE DEFAULT NULL,
        new_end_date DATE DEFAULT NULL,
        reason VARCHAR(300) DEFAULT NULL,
        remarks VARCHAR(500) DEFAULT NULL,
        actor VARCHAR(60) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ih_intern (intern_id, id),
        CONSTRAINT fk_ih_intern FOREIGN KEY (intern_id) REFERENCES hrm_interns(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";

    $defs['hrm_internship_evaluations'] = "CREATE TABLE IF NOT EXISTS hrm_internship_evaluations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        intern_id INT NOT NULL,
        evaluated_on DATE NOT NULL,
        evaluator VARCHAR(60) NOT NULL,
        technical TINYINT UNSIGNED NOT NULL,
        communication TINYINT UNSIGNED NOT NULL,
        punctuality TINYINT UNSIGNED NOT NULL,
        teamwork TINYINT UNSIGNED NOT NULL,
        recommendation VARCHAR(30) DEFAULT NULL,
        comments VARCHAR(1000) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ie_intern (intern_id, evaluated_on),
        CONSTRAINT fk_ie_intern FOREIGN KEY (intern_id) REFERENCES hrm_interns(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";

    // Probation history. The CURRENT probation state stays in the existing hrm_employees columns; this table only keeps what happened
    // (start, every extension with the old + new dates and the reason, confirmation, end of employment, reviews / HR remarks).
    $defs['hrm_probation_history'] = "CREATE TABLE IF NOT EXISTS hrm_probation_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        event VARCHAR(20) NOT NULL,
        old_start_date DATE DEFAULT NULL,
        old_end_date DATE DEFAULT NULL,
        new_end_date DATE DEFAULT NULL,
        confirmation_date DATE DEFAULT NULL,
        reason VARCHAR(300) DEFAULT NULL,
        remarks VARCHAR(500) DEFAULT NULL,
        actor VARCHAR(60) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ph_emp (employee_id, id),
        KEY idx_ph_event (event),
        CONSTRAINT fk_ph_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";

    $msgs = [];
    foreach ($defs as $tb => $q) if (!hrl_create_table($conn, $q)) $msgs[] = "Table `$tb` could not be created (see the PHP error log).";
    if ($msgs) return $msgs;

    // One-time: employees that are already in probation get a 'Started' history row (no activity-log spam, no data changed).
    if (!hr_val($conn, "SELECT COUNT(*) FROM hrm_activity_logs WHERE action = 'Migration v26'")) {
        hr_exec($conn, "INSERT INTO hrm_probation_history (employee_id, event, old_start_date, new_end_date, remarks, actor)
                        SELECT e.id, 'Started', e.probation_start_date, e.probation_end_date, 'Existing probation (imported)', 'system'
                        FROM hrm_employees e WHERE e.probation_applicable = 1 AND NOT EXISTS (SELECT 1 FROM hrm_probation_history h WHERE h.employee_id = e.id AND h.event = 'Started')");
        hr_exec($conn, "INSERT INTO hrm_activity_logs (actor, module, action, details) VALUES ('system', 'SYSTEM', 'Migration v26', 'HR Phase 1: joining forms, interns and probation history applied')");
    }

    // Internship letter templates (the existing template table + letter engine are reused; two new letter types: int_offer, int_joining)
    if ((int)hr_val($conn, "SELECT COUNT(*) FROM hrm_doc_templates WHERE doc_type IN ('int_offer', 'int_joining')") === 0) hr_seed_intern_templates($conn);
    return [];
}

function hr_seed_intern_templates($conn) {
    $respo = "Carry out the tasks assigned by your mentor as a {{internship_role}} intern.\nComplete assigned work within the given deadlines.\nMaintain professional conduct and punctuality.\nFollow company policies and procedures.\nMaintain confidentiality of company, client and project information.";
    $terms = "Duration :: The internship runs from {{internship_start_date}} to {{internship_end_date}} ({{internship_duration}}).\n"
           . "Stipend :: {{stipend}}.\n"
           . "Mentor :: You will work under {{mentor}}.\n"
           . "Confidentiality :: You shall keep company, client and project information confidential during and after the internship.\n"
           . "Company Policies :: You shall follow the rules, policies and professional standards of {{company_name}}.\n"
           . "Nature of Internship :: This is a learning engagement and does not guarantee employment with {{company_name}}.\n"
           . "Termination :: Either party may end the internship earlier by giving written notice.";
    $rows = [
        ['int_offer', 'Standard Internship Offer Letter', 'INTERNSHIP OFFER LETTER', 'Internship Offer - {{internship_role}}',
"Dear {{employee_name}},

We are pleased to offer you an internship as **{{internship_role}}** in the **{{department}}** department at **{{company_name}}**. We believe this internship will be a valuable learning experience for you.

Your internship will be subject to the following terms:

{{employment_table}}

## Roles & Responsibilities
{{responsibilities}}

## Terms & Conditions
{{terms}}

Please sign and return a copy of this letter as confirmation of your acceptance. You are requested to report on {{internship_start_date}}; this offer will lapse if you do not join on or before {{joining_deadline}}.", $respo, $terms],
        ['int_joining', 'Standard Internship Joining Letter', 'INTERNSHIP JOINING LETTER', 'Internship Joining Confirmation - {{internship_role}}',
"Dear {{employee_name}},

{{joining_confirmation}}

{{employment_table}}

We wish you a rewarding internship with **{{company_name}}**.", '', ''],
    ];
    foreach ($rows as $r) {
        hr_exec($conn, "INSERT IGNORE INTO hrm_doc_templates (doc_type, name, title, subject, body, responsibilities, terms, is_default, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 'system')",
            'sssssss', [$r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6]]);
    }
}

// ---------------------------------------------------------------- shared helpers for the Phase 1 modules
function hr_table_exists($conn, $table) {
    static $cache = [];
    if (!isset($cache[$table])) $cache[$table] = (bool)hr_val($conn, "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1", 's', [$table]);
    return $cache[$table];
}
// Atomic never-decreasing counter in hrm_sequences (same technique as employee IDs / document numbers). Returns int or null.
function hr_seq_next($conn, $key) {
    if (hr_exec($conn, "INSERT INTO hrm_sequences (seq_key, last_value) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_value = last_value", 's', [$key]) === false) return null;
    if (hr_exec($conn, "UPDATE hrm_sequences SET last_value = LAST_INSERT_ID(last_value + 1) WHERE seq_key = ?", 's', [$key]) === false) return null;
    $n = (int)hr_val($conn, "SELECT LAST_INSERT_ID()");
    return $n > 0 ? $n : null;
}
// Copy an uploaded HR file to a NEW random name (so deleting one record's file never breaks another record). Returns the new relative path or null.
function hr_copy_file($rel) {
    $src = hr_safe_path($rel);
    if (!$src || !is_file($src)) return null;
    $dir = strncmp((string)$rel, 'photos/', 7) === 0 ? 'photos/' : 'docs/';
    $ext = strtolower(pathinfo((string)$rel, PATHINFO_EXTENSION));
    hr_ensure_dirs();
    $new = $dir . bin2hex(random_bytes(16)) . '.' . $ext;
    return @copy($src, HR_UPLOAD_DIR . $new) ? $new : null;
}
// Phone / ID normalisers shared by the joining form and the intern form (same rules as admin/employee_form.php)
function hr_clean_phone($s) { return preg_replace('/[\s\-()]/', '', (string)$s); }
function hr_phone_ok($s) { return (bool)preg_match('/^\+?\d{10,15}$/', (string)$s); }
