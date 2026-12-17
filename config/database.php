<?php
// Database connection (no output here - this file is included by other scripts)

$host     = "localhost";
$username = "root";
$password = "";
$database = "nca_it";
$port     = 3306;   // XAMPP/MySQL port (phpMyAdmin me 127.0.0.1:3307 dikh raha hai). Default hota hai 3306.

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($host, $username, $password, $database, $port);

if ($conn->connect_error) {
    error_log("DB connection failed: " . $conn->connect_error);
    if (defined('DB_SOFT_FAIL')) {   // public website: DB na chale to bhi page chale
        $conn = null;
        return;
    }
    http_response_code(500);
    if (!defined('DB_JSON_MODE')) {
        die("Database connection failed.");
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Server error. Please try again later.']);
    exit;
}

$conn->set_charset("utf8mb4");

// Table auto-create (safe to run every time)
$conn->query("CREATE TABLE IF NOT EXISTS enquiries (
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
) CHARACTER SET utf8mb4");

// Purani table me 'source' column na ho to add kar do
$chk = $conn->query("SHOW COLUMNS FROM enquiries LIKE 'source'");
if ($chk && $chk->num_rows === 0) {
    $conn->query("ALTER TABLE enquiries ADD COLUMN source VARCHAR(50) DEFAULT 'Website' AFTER message");
}

// ---------- Courses table (pehli baar banne par default courses seed hote hain) ----------
$coursesExisted = ($t = $conn->query("SHOW TABLES LIKE 'courses'")) && $t->num_rows > 0;
if (!$coursesExisted) {
    $conn->query("CREATE TABLE IF NOT EXISTS courses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        image VARCHAR(255) DEFAULT NULL,
        duration VARCHAR(60) DEFAULT NULL,
        level VARCHAR(30) NOT NULL DEFAULT 'Beginner',
        tags VARCHAR(255) DEFAULT NULL,
        rating DECIMAL(2,1) DEFAULT NULL,
        reviews INT DEFAULT NULL,
        students VARCHAR(20) DEFAULT NULL,
        price INT DEFAULT NULL,
        original_price INT DEFAULT NULL,
        lectures INT DEFAULT NULL,
        about TEXT,
        syllabus TEXT,
        benefits TEXT,
        outcomes TEXT,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_active_sort (is_active, sort_order)
    ) CHARACTER SET utf8mb4");

    $seed = require __DIR__ . '/courses_seed.php';
    $ins = $conn->prepare("INSERT INTO courses (title, image, duration, level, tags, rating, reviews, students, price, original_price, lectures, about, syllabus, benefits, outcomes, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($ins) {
        foreach ($seed as $i => $c) {
            $ord = $i + 1;
            $rating = $c['rating'] ?? null; $reviews = $c['reviews'] ?? null; $students = $c['students'] ?? null;
            $price = $c['price'] ?? null; $orig = $c['original_price'] ?? null; $lect = $c['lectures'] ?? null;
            $about = $c['about'] ?? null; $syl = $c['syllabus'] ?? null; $ben = $c['benefits'] ?? null; $out = $c['outcomes'] ?? null;
            $ins->bind_param('sssssdisiiissssi', $c['title'], $c['image'], $c['duration'], $c['level'], $c['tags'], $rating, $reviews, $students, $price, $orig, $lect, $about, $syl, $ben, $out, $ord);
            $ins->execute();
        }
    }
}

// Purani courses table me naye columns na hon to add kar do
$addCol = function ($name, $ddl) use ($conn) {
    $r = $conn->query("SHOW COLUMNS FROM courses LIKE '" . $name . "'");
    if ($r && $r->num_rows === 0) { $conn->query("ALTER TABLE courses ADD COLUMN " . $name . " " . $ddl); return true; }
    return false;
};
$addCol('rating', 'DECIMAL(2,1) DEFAULT NULL');
$addCol('reviews', 'INT DEFAULT NULL');
$addCol('students', 'VARCHAR(20) DEFAULT NULL');
$addCol('price', 'INT DEFAULT NULL');
$addCol('original_price', 'INT DEFAULT NULL');
$addCol('lectures', 'INT DEFAULT NULL');
$addCol('benefits', 'TEXT');
$addCol('outcomes', 'TEXT');
$addCol('syllabus', 'TEXT');
foreach (['projects', 'careers', 'duration_details', 'fees_details', 'faqs'] as $xc) $addCol($xc, 'TEXT');
if ($addCol('about', 'TEXT')) {
    // Ek baar: Mobile App Development ka poora data set karo
    foreach (require __DIR__ . '/courses_seed.php' as $c) {
        if ($c['title'] !== 'Mobile App Development') continue;
        $u = $conn->prepare("UPDATE courses SET duration=?, level=?, rating=?, reviews=?, students=?, price=?, original_price=?, lectures=?, about=?, syllabus=?, benefits=?, outcomes=? WHERE title=?");
        if ($u) {
            $u->bind_param('ssdisiiisssss', $c['duration'], $c['level'], $c['rating'], $c['reviews'], $c['students'], $c['price'], $c['original_price'], $c['lectures'], $c['about'], $c['syllabus'], $c['benefits'], $c['outcomes'], $c['title']);
            $u->execute();
        }
    }
}

// Ek baar: sabhi default courses ki khali details (about, syllabus, projects, FAQs, fees...) bhar do.
// Sirf khali fields bharte hain, isliye admin ne jo edit kiya hai wo kabhi overwrite nahi hota.
if ($addCol('details_seeded', 'TINYINT(1) NOT NULL DEFAULT 0')) {
    $txtCols = ['about', 'syllabus', 'benefits', 'outcomes', 'projects', 'careers', 'duration_details', 'fees_details', 'faqs'];
    foreach (require __DIR__ . '/courses_seed.php' as $c) {
        if (empty($c['about'])) continue;
        $sets = []; $types = ''; $vals = [];
        foreach ($txtCols as $col) {
            $sets[] = "$col = IF(COALESCE($col,'') = '', ?, $col)";
            $types .= 's'; $vals[] = (string)($c[$col] ?? '');
        }
        foreach (['students' => 's', 'rating' => 'd', 'reviews' => 'i', 'price' => 'i', 'original_price' => 'i', 'lectures' => 'i'] as $col => $t) {
            $sets[] = "$col = IF(COALESCE($col,'') IN ('', '0'), ?, $col)";
            $types .= $t; $vals[] = $c[$col] ?? null;
        }
        $types .= 's'; $vals[] = $c['title'];
        $u = $conn->prepare("UPDATE courses SET " . implode(', ', $sets) . ", details_seeded = 1 WHERE title = ?");
        if ($u) { $u->bind_param($types, ...$vals); $u->execute(); }
    }
}

// ---------- Certificates (issued from admin/certificates.php, verified on verify.php) ----------
$conn->query("CREATE TABLE IF NOT EXISTS certificates (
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
) CHARACTER SET utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS certificate_lookups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip, created_at)
) CHARACTER SET utf8mb4");

// ---------- Students (account) + Admissions (form, approval, enrollment number) ----------
$conn->query("CREATE TABLE IF NOT EXISTS students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    domains VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_email (email),
    UNIQUE KEY uq_phone (phone)
) CHARACTER SET utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS admissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    course VARCHAR(120) NOT NULL,
    mode VARCHAR(20) NOT NULL DEFAULT 'Offline',
    timing VARCHAR(30) DEFAULT NULL,
    full_name VARCHAR(100) NOT NULL,
    father_name VARCHAR(100) NOT NULL,
    mother_name VARCHAR(100) DEFAULT NULL,
    dob DATE NOT NULL,
    gender VARCHAR(15) NOT NULL,
    guardian_phone VARCHAR(20) DEFAULT NULL,
    address VARCHAR(300) NOT NULL,
    city VARCHAR(80) NOT NULL,
    state VARCHAR(80) NOT NULL,
    pincode VARCHAR(10) NOT NULL,
    qualification VARCHAR(60) NOT NULL,
    college VARCHAR(150) DEFAULT NULL,
    passing_year VARCHAR(10) DEFAULT NULL,
    source VARCHAR(60) DEFAULT NULL,
    photo VARCHAR(80) DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    reject_reason VARCHAR(255) DEFAULT NULL,
    admin_note VARCHAR(255) DEFAULT NULL,
    enrollment_no VARCHAR(40) DEFAULT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    approved_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_student (student_id),
    UNIQUE KEY uq_enrollment (enrollment_no),
    INDEX idx_status (status)
) CHARACTER SET utf8mb4");

// ---------- Issued ID cards (admin issues from admin/idcards.php; student sees / downloads it in the dashboard) ----------
$conn->query("CREATE TABLE IF NOT EXISTS id_cards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admission_id INT NOT NULL,
    enrollment_no VARCHAR(40) NOT NULL,
    theme VARCHAR(12) NOT NULL DEFAULT 'teal',
    valid_till VARCHAR(7) DEFAULT NULL,
    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_admission (admission_id)
) CHARACTER SET utf8mb4");

// ---------- Fee receipts (created in admin/receipts.php, shown in the student dashboard) ----------
$conn->query("CREATE TABLE IF NOT EXISTS fee_receipts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    receipt_no VARCHAR(30) NOT NULL,
    enrollment_no VARCHAR(40) NOT NULL,
    student_name VARCHAR(120) NOT NULL,
    father_name VARCHAR(120) DEFAULT NULL,
    mobile VARCHAR(20) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    course VARCHAR(150) NOT NULL,
    batch VARCHAR(40) DEFAULT NULL,
    payment_date DATE NOT NULL,
    payment_mode VARCHAR(20) NOT NULL DEFAULT 'Cash',
    transaction_id VARCHAR(80) DEFAULT NULL,
    course_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    registration_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    material_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    other_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
    discount DECIMAL(10,2) NOT NULL DEFAULT 0,
    cgst_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
    sgst_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
    cgst_amt DECIMAL(10,2) NOT NULL DEFAULT 0,
    sgst_amt DECIMAL(10,2) NOT NULL DEFAULT 0,
    grand_total DECIMAL(10,2) NOT NULL DEFAULT 0,
    previously_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
    amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
    balance_due DECIMAL(10,2) NOT NULL DEFAULT 0,
    status VARCHAR(12) NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_receipt_no (receipt_no),
    INDEX idx_enroll (enrollment_no),
    INDEX idx_date (payment_date)
) CHARACTER SET utf8mb4");

// gst_mode: 0 = old receipts (GST added on top), 1 = GST included in the fee
$chk = $conn->query("SHOW COLUMNS FROM fee_receipts LIKE 'gst_mode'");
if ($chk && $chk->num_rows === 0) $conn->query("ALTER TABLE fee_receipts ADD COLUMN gst_mode TINYINT(1) NOT NULL DEFAULT 0");
