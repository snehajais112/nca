<?php
// Secure file delivery for HR uploads (employee photos + documents). Files live in uploads/hr/ which is blocked from direct web access.
//   hr_file.php?t=photo&id=<employee id>          -> employee photo (needs employee.view)
//   hr_file.php?t=doc&id=<document id>[&dl=1]     -> document view / download (needs documents.manage)
//   hr_file.php?t=jfphoto&id=<joining form id>    -> joining form photo (needs joining_form.view)
//   hr_file.php?t=jfdoc&id=<form document id>     -> joining form document (needs joining_form.view; Aadhaar / PAN / bank proof also need the sensitive-data permission)
//   hr_file.php?t=ipphoto&id=<intern id>          -> intern photo (needs intern.view)
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/hr.php';

if (!isset($_SESSION['admin_ok'])) { http_response_code(403); exit('Forbidden'); }
$t = $_GET['t'] ?? ''; $id = (int)($_GET['id'] ?? 0);
$rel = null; $name = 'file'; $mime = 'application/octet-stream';

if ($t === 'photo' && hr_can('hr.view') && hr_can('employee.view')) {
    $r = hr_row($conn, "SELECT photo, emp_code FROM hrm_employees WHERE id = ?", 'i', [$id]);
    if ($r && $r['photo']) { $rel = $r['photo']; $name = $r['emp_code']; }
} elseif ($t === 'doc' && hr_can('hr.view') && hr_can('documents.manage')) {
    $r = hr_row($conn, "SELECT file_path, original_name, mime_type FROM hrm_employee_documents WHERE id = ?", 'i', [$id]);
    if ($r) { $rel = $r['file_path']; $name = $r['original_name']; $mime = $r['mime_type'] ?: $mime; }
}
elseif ($t === 'jfphoto' && hr_can('hr.view') && hr_can('joining_form.view')) {
    $r = hr_row($conn, "SELECT photo, form_no FROM hrm_joining_forms WHERE id = ?", 'i', [$id]);
    if ($r && $r['photo']) { $rel = $r['photo']; $name = $r['form_no']; }
} elseif ($t === 'jfdoc' && hr_can('hr.view') && hr_can('joining_form.view')) {
    $r = hr_row($conn, "SELECT file_path, original_name, mime_type, doc_key FROM hrm_joining_form_documents WHERE id = ?", 'i', [$id]);
    $sens = $r && (in_array($r['doc_key'], ['aadhaar', 'pan', 'bank_proof', 'signature'], true));
    if ($r && $r['file_path'] && (!$sens || hr_can_sensitive_view())) { $rel = $r['file_path']; $name = $r['original_name']; $mime = $r['mime_type'] ?: $mime; }
} elseif ($t === 'ipphoto' && hr_can('hr.view') && hr_can('intern.view')) {
    $r = hr_row($conn, "SELECT photo, intern_code FROM hrm_interns WHERE id = ?", 'i', [$id]);
    if ($r && $r['photo']) { $rel = $r['photo']; $name = $r['intern_code']; }
}
$path = $rel ? hr_safe_path($rel) : null;
if (!$path || !is_file($path)) { http_response_code(404); exit('File not found'); }

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
          'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
if (!isset($types[$ext])) { http_response_code(404); exit('File not found'); }
$inlineOk = in_array($ext, ['pdf', 'jpg', 'png', 'webp'], true) && empty($_GET['dl']);
$safeName = preg_replace('/[^\w.\- ]+/u', '_', $name);
if (pathinfo($safeName, PATHINFO_EXTENSION) === "") $safeName .= "." . $ext;

header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');
header('Content-Disposition: ' . ($inlineOk ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
readfile($path);
