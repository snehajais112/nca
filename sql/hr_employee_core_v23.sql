-- HR Employee Core upgrade (v23) - OPTIONAL manual migration.
-- The same changes are applied AUTOMATICALLY the first time any HR page opens (config/hr.php -> hr_migrate_v23),
-- so you only need this file if you prefer running the migration by hand in phpMyAdmin.
-- It is idempotent (safe to run more than once), additive only, and never deletes or renames anything.
-- phpMyAdmin: SQL tab -> paste all -> Go.   (Needs ALTER / CREATE / INSERT rights.)

CREATE TABLE IF NOT EXISTS hrm_sequences (
    seq_key VARCHAR(40) NOT NULL PRIMARY KEY,
    last_value INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP PROCEDURE IF EXISTS hrm_v23_add_col;
DROP PROCEDURE IF EXISTS hrm_v23_add_idx;
DELIMITER $$
CREATE PROCEDURE hrm_v23_add_col(IN tbl VARCHAR(64), IN col VARCHAR(64), IN def VARCHAR(255))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND COLUMN_NAME = col) THEN
        SET @s = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', def);
        PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
    END IF;
END$$
CREATE PROCEDURE hrm_v23_add_idx(IN tbl VARCHAR(64), IN idx VARCHAR(64), IN ddl VARCHAR(255))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND INDEX_NAME = idx) THEN
        SET @s = CONCAT('ALTER TABLE `', tbl, '` ', ddl);
        PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
    END IF;
END$$
DELIMITER ;

-- 1) new employee columns
CALL hrm_v23_add_col('hrm_employees', 'employee_type',        "VARCHAR(20) NOT NULL DEFAULT 'Employee' AFTER emp_code");
CALL hrm_v23_add_col('hrm_employees', 'employee_code',        "VARCHAR(30) DEFAULT NULL AFTER employee_type");
CALL hrm_v23_add_col('hrm_employees', 'emergency_alt_phone',  "VARCHAR(20) DEFAULT NULL AFTER emergency_relation");
CALL hrm_v23_add_col('hrm_employees', 'probation_applicable', "TINYINT(1) NOT NULL DEFAULT 0");
CALL hrm_v23_add_col('hrm_employees', 'probation_months',     "TINYINT UNSIGNED DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'probation_start_date', "DATE DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'probation_end_date',   "DATE DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'confirmation_date',    "DATE DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'confirmation_status',  "VARCHAR(16) NOT NULL DEFAULT 'Not Applicable'");
CALL hrm_v23_add_col('hrm_employees', 'notice_period_days',   "SMALLINT UNSIGNED DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'uan_no',               "VARCHAR(20) DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'esi_no',               "VARCHAR(25) DEFAULT NULL");
CALL hrm_v23_add_col('hrm_employees', 'remarks',              "VARCHAR(500) DEFAULT NULL");
CALL hrm_v23_add_col('hrm_activity_logs', 'employee_id',      "INT DEFAULT NULL AFTER entity_id");

-- 2) status must be able to hold 'Joining Pending' / 'Notice Period' (was VARCHAR(12)); widening is lossless
ALTER TABLE hrm_employees MODIFY status VARCHAR(20) NOT NULL DEFAULT 'Active';

-- 3) indexes
CALL hrm_v23_add_idx('hrm_employees', 'idx_emp_type',      'ADD INDEX idx_emp_type (employee_type)');
CALL hrm_v23_add_idx('hrm_employees', 'idx_emp_prob_end',  'ADD INDEX idx_emp_prob_end (probation_end_date)');
CALL hrm_v23_add_idx('hrm_employees', 'uq_emp_custom_code','ADD UNIQUE INDEX uq_emp_custom_code (employee_code)');
CALL hrm_v23_add_idx('hrm_activity_logs', 'idx_log_emp',   'ADD INDEX idx_log_emp (employee_id, id)');

DROP PROCEDURE hrm_v23_add_col;
DROP PROCEDURE hrm_v23_add_idx;

-- 4) one-time data backfill (skipped automatically if it already ran)
UPDATE hrm_employees SET employee_type = employment_type
 WHERE employment_type IN ('Intern', 'Contract', 'Freelancer')
   AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM hrm_activity_logs WHERE action = 'Migration v23' LIMIT 1) x);
UPDATE hrm_activity_logs SET employee_id = entity_id
 WHERE employee_id IS NULL AND entity_id IS NOT NULL AND action LIKE 'Employee %';

-- 5) Employee-ID counters, seeded from the highest EMP-YYYY-#### already present (older NCA-EMP-#### codes are never touched)
INSERT INTO hrm_sequences (seq_key, last_value)
SELECT CONCAT('emp_', SUBSTRING(emp_code, 5, 4)), MAX(CAST(SUBSTRING(emp_code, 10) AS UNSIGNED))
  FROM hrm_employees WHERE emp_code REGEXP '^EMP-[0-9]{4}-[0-9]+$' GROUP BY SUBSTRING(emp_code, 5, 4)
ON DUPLICATE KEY UPDATE last_value = GREATEST(last_value, VALUES(last_value));

INSERT INTO hrm_activity_logs (actor, module, action, details)
SELECT 'system', 'SYSTEM', 'Migration v23', 'Employee core upgrade applied'
 WHERE NOT EXISTS (SELECT 1 FROM hrm_activity_logs WHERE action = 'Migration v23');
