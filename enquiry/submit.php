<?php
ini_set('display_errors', '0');
ob_start();
session_start();
require_once __DIR__ . '/../config/helpers.php';
define('DB_JSON_MODE', true);
header('Content-Type: application/json; charset=utf-8');

function respond($ok, $msg, $code = 200, $extra = []) {
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request.', 405);
}

// Honeypot: bots fill this hidden field
if (!empty($_POST['website'])) {
    respond(true, 'Enquiry submitted successfully.');
}

// Simple throttle: max 1 enquiry per 20 seconds per session
if (isset($_SESSION['last_enquiry']) && time() - $_SESSION['last_enquiry'] < 20) {
    respond(false, 'Please wait a few seconds before submitting again.', 429);
}

$name    = trim($_POST['name'] ?? '');
$phone   = trim($_POST['phone'] ?? '');
$email   = trim($_POST['email'] ?? '');
$course  = trim($_POST['course'] ?? '');
$message = trim($_POST['message'] ?? '');
$source  = trim($_POST['source'] ?? 'Website');

$errors = [];
if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
    $errors[] = 'Please enter your name.';
}
$digits = preg_replace('/\D/', '', $phone);
if (!preg_match('/^[0-9+\-\s()]{8,20}$/', $phone) || strlen($digits) < 10 || strlen($digits) > 15) {
    $errors[] = 'Please enter a valid phone number.';
}
if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
    $errors[] = 'Please enter a valid email address.';
}
if ($course === '' || mb_strlen($course) > 100) {
    $errors[] = 'Please select a course.';
}
if (mb_strlen($message) > 1500) {
    $errors[] = 'Message is too long.';
}
if ($errors) {
    respond(false, implode(' ', $errors), 422);
}

$source = mb_substr($source, 0, 50);

require_once __DIR__ . '/../config/database.php';

$stmt = $conn->prepare(
    "INSERT INTO enquiries (name, phone, email, course, message, source) VALUES (?, ?, ?, ?, ?, ?)"
);
if (!$stmt) {
    error_log('Enquiry prepare failed: ' . $conn->error);
    respond(false, 'Server error. Please try again later.', 500);
}
$emailVal = $email === '' ? null : $email;
$stmt->bind_param('ssssss', $name, $phone, $emailVal, $course, $message, $source);

if (!$stmt->execute()) {
    error_log('Enquiry insert failed: ' . $stmt->error);
    respond(false, 'Server error. Please try again later.', 500);
}

$_SESSION['last_enquiry'] = time();
respond(true, 'Enquiry submitted successfully. Our team will contact you soon.');
