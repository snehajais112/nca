-- HR Letters & Documents + Onboarding (v24) - OPTIONAL manual migration.
-- The same changes are applied AUTOMATICALLY the first time any HR page opens (config/hr_letters.php -> hr_migrate_v24); the 4 default
-- templates are also added automatically on that first page load. Idempotent, additive only. phpMyAdmin: SQL tab -> paste all -> Go.
-- Requires the earlier HR tables (hrm_employees, hrm_sequences ...) to exist already - open any HR page once first.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_doc_templates (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_documents (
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
    generated_by VARCHAR(60) DEFAULT NULL, generated_at DATETIME DEFAULT NULL,
    issued_by VARCHAR(60) DEFAULT NULL, issued_at DATETIME DEFAULT NULL,
    cancelled_by VARCHAR(60) DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, cancellation_reason VARCHAR(300) DEFAULT NULL,
    UNIQUE KEY uq_doc_number (document_number),
    KEY idx_doc_emp (employee_id, doc_type), KEY idx_doc_status (status), KEY idx_doc_date (issue_date),
    CONSTRAINT fk_doc_employee FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_doc_template FOREIGN KEY (template_id) REFERENCES hrm_doc_templates(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hrm_onboarding_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    item_key VARCHAR(30) NOT NULL,
    is_done TINYINT(1) NOT NULL DEFAULT 0,
    note VARCHAR(200) DEFAULT NULL,
    done_by VARCHAR(60) DEFAULT NULL,
    done_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_onb_item (employee_id, item_key),
    CONSTRAINT fk_onb_employee FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP PROCEDURE IF EXISTS hrm_v24_add_col;
DELIMITER $$
CREATE PROCEDURE hrm_v24_add_col(IN tbl VARCHAR(64), IN col VARCHAR(64), IN def VARCHAR(255))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND COLUMN_NAME = col) THEN
        SET @s = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', def);
        PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
    END IF;
END$$
DELIMITER ;
CALL hrm_v24_add_col('hrm_employees', 'onboarding_status',   "VARCHAR(30) NOT NULL DEFAULT 'Offer Pending'");
CALL hrm_v24_add_col('hrm_employees', 'offer_accepted_date', "DATE DEFAULT NULL");
DROP PROCEDURE hrm_v24_add_col;

-- one-time backfill (skipped if it already ran): people already on the payroll are "Joined"
UPDATE hrm_employees SET onboarding_status = CASE WHEN status = 'Joining Pending' THEN 'Joining Pending' WHEN status = 'Offer Pending' THEN 'Offer Pending' ELSE 'Joined' END
 WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM hrm_activity_logs WHERE action = 'Migration v24' LIMIT 1) x);
INSERT INTO hrm_activity_logs (actor, module, action, details)
SELECT 'system', 'SYSTEM', 'Migration v24', 'HR letters, templates and onboarding applied'
 WHERE NOT EXISTS (SELECT 1 FROM hrm_activity_logs WHERE action = 'Migration v24');
