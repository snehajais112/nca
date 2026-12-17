-- HR & Employee Management module - manual schema (optional).
-- The tables are ALSO created automatically the first time any HR page opens (config/hr.php), so running this file is not required.
-- Safe to run more than once (CREATE TABLE IF NOT EXISTS). Run against the same database as the rest of the project (nca_it).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_departments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        description VARCHAR(255) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_dept_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_designations (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_employees (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_leave_requests (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_attendance (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_payroll (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_employee_documents (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        actor VARCHAR(60) NOT NULL,
        module VARCHAR(30) NOT NULL,
        action VARCHAR(60) NOT NULL,
        entity_id INT DEFAULT NULL,
        details VARCHAR(500) DEFAULT NULL,
        ip VARCHAR(45) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_log_module (module, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO hrm_departments (name) VALUES ('Software Development'),('Training'),('HR'),('Sales'),('Accounts'),('Administration'),('Management');
