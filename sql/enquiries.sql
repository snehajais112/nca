CREATE TABLE IF NOT EXISTS enquiries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(150) DEFAULT NULL,
    course VARCHAR(100) DEFAULT NULL,
    message TEXT,
    source VARCHAR(50) DEFAULT 'Website',
    status VARCHAR(30) NOT NULL DEFAULT 'New',
    admin_note TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_created (created_at)
) CHARACTER SET utf8mb4;
