-- Reference only: these tables are created automatically by config/database.php
CREATE TABLE IF NOT EXISTS certificates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    certificate_no VARCHAR(30) NOT NULL,
    verification_id VARCHAR(30) NOT NULL,
    enrollment_id VARCHAR(40) NOT NULL,
    student_name VARCHAR(120) NOT NULL,
    cert_type VARCHAR(30) NOT NULL DEFAULT 'Internship',
    program VARCHAR(150) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    issued_on DATE NOT NULL,
    student_email VARCHAR(150) DEFAULT NULL,
    student_phone VARCHAR(20) DEFAULT NULL,
    admin_note VARCHAR(255) DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Active',
    revoke_reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cert_no (certificate_no),
    UNIQUE KEY uq_verify (verification_id),
    INDEX idx_enroll (enrollment_id),
    INDEX idx_name (student_name),
    INDEX idx_status (status)
) CHARACTER SET utf8mb4;

CREATE TABLE IF NOT EXISTS certificate_lookups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip, created_at)
) CHARACTER SET utf8mb4;
