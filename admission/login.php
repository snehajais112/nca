<?php
require_once __DIR__ . '/../config/student_auth.php';

if (student_current()) { header('Location: form.php'); exit; }

$error = '';
$id = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id   = trim($_POST['identifier'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    if (empty($conn)) {
        $error = 'Server error. Please try again later.';
    } elseif (!student_csrf_ok()) {
        $error = 'Session expired. Please try again.';
    } elseif (($_SESSION['stu_wait'] ?? 0) > time()) {
        $error = 'Too many attempts. Please wait a minute and try again.';
    } else {
        $email = strtolower($id);
        $phone = student_clean_phone($id);
        $st = $conn->prepare("SELECT id, password_hash FROM students WHERE email = ? OR phone = ? LIMIT 1");
        $st->bind_param('ss', $email, $phone);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if ($row && password_verify($pass, $row['password_hash'])) {
            unset($_SESSION['stu_fails'], $_SESSION['stu_wait']);
            $conn->query("UPDATE students SET last_login = NOW() WHERE id = " . (int)$row['id']);
            student_login_session($row['id']);
            header('Location: form.php');
            exit;
        }
        $fails = ($_SESSION['stu_fails'] ?? 0) + 1;
        $_SESSION['stu_fails'] = $fails;
        if ($fails >= 5) { $_SESSION['stu_wait'] = time() + 60; $_SESSION['stu_fails'] = 0; }
        $error = 'Invalid email/mobile or password.';
    }
}
student_page_start('Student Login');
?>
<h1>Student Login</h1>
<p class="sub">Login to continue to your admission form.</p>

<?php if ($error): ?><div class="adm-err"><?= h($error) ?></div><?php endif; ?>

<form method="post" novalidate>
    <input type="hidden" name="csrf" value="<?= h(student_csrf()) ?>">
    <label for="identifier">Email or Mobile Number</label>
    <input id="identifier" name="identifier" type="text" value="<?= h($id) ?>" placeholder="Enter email or mobile number" autocomplete="username" required>

    <label for="password">Password</label>
    <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required>

    <button type="submit" class="adm-btn">Login →</button>
</form>
<p class="alt">New student? <a href="register.php">Create an account</a></p>
<?php student_page_end();
