<?php
// Student account helpers (register / login / session). Included by admission/*.php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
define('DB_SOFT_FAIL', true);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/database.php';

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }


function student_csrf() {
    if (empty($_SESSION['stu_csrf'])) $_SESSION['stu_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['stu_csrf'];
}
function student_csrf_ok() {
    return isset($_POST['csrf'], $_SESSION['stu_csrf']) && hash_equals($_SESSION['stu_csrf'], (string)$_POST['csrf']);
}
function student_login_session($id) {
    session_regenerate_id(true);
    $_SESSION['student_id'] = (int)$id;
}
function student_current() {
    global $conn;
    if (empty($_SESSION['student_id']) || empty($conn)) return null;
    $st = $conn->prepare("SELECT id, name, email, phone, domains FROM students WHERE id = ?");
    if (!$st) return null;
    $st->bind_param('i', $_SESSION['student_id']);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row) unset($_SESSION['student_id']);
    return $row ?: null;
}
function student_clean_phone($p) {
    $d = preg_replace('/\D/', '', $p);
    if (strlen($d) === 12 && strpos($d, '91') === 0) $d = substr($d, 2);
    return $d;
}
function student_courses() {
    global $conn;
    $list = [];
    if (!empty($conn) && ($r = $conn->query("SELECT title FROM courses WHERE is_active = 1 ORDER BY sort_order ASC, id ASC"))) {
        while ($row = $r->fetch_assoc()) $list[] = $row['title'];
    }
    if (!$list) foreach (require __DIR__ . '/courses_seed.php' as $c) $list[] = $c['title'];
    return $list;
}

function student_page_start($title, $wide = false) { ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= h($title) ?> - NCA IT Solution</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="admission.css?v=<?= filemtime(__DIR__ . '/../admission/admission.css') ?>">
</head>
<body>
<header class="adm-top">
    <a class="adm-logo" href="../index.php"><strong>NCA</strong><span><b>IT SOLUTION</b><small>IT Training & Software Development</small></span></a>
    <a class="adm-home" href="../index.php">← Back to Home</a>
</header>
<main class="adm-wrap">
<div class="adm-card<?= $wide ? ' wide' : '' ?>">
<?php }
function student_page_end() { ?>
</div>
</main>
</body>
</html>
<?php }
