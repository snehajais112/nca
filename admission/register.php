<?php
require_once __DIR__ . '/../config/student_auth.php';

if (student_current()) { header('Location: form.php'); exit; }

$errors = [];
$v = ['name' => '', 'email' => '', 'phone' => '', 'domains' => []];
$courses = student_courses();
$allowed = array_merge($courses, ['Other']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['name']  = trim($_POST['name'] ?? '');
    $v['email'] = strtolower(trim($_POST['email'] ?? ''));
    $v['phone'] = trim($_POST['phone'] ?? '');
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');
    $picked = array_values(array_intersect($allowed, (array)($_POST['domains'] ?? [])));
    $v['domains'] = $picked;
    $phone = student_clean_phone($v['phone']);

    if (!empty($_POST['website'])) { header('Location: register.php'); exit; }   // honeypot
    if (empty($conn))                       $errors[] = 'Server error. Please try again later.';
    if (!student_csrf_ok())                 $errors[] = 'Session expired. Please try again.';
    if (mb_strlen($v['name']) < 2 || mb_strlen($v['name']) > 100) $errors[] = 'Please enter your full name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 150) $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) $errors[] = 'Please enter a valid 10-digit mobile number.';
    if (strlen($pass) < 6)                  $errors[] = 'Password must be at least 6 characters.';
    if ($pass !== $pass2)                   $errors[] = 'Passwords do not match.';
    if (!$picked)                           $errors[] = 'Please select at least one domain you are interested in.';

    if (!$errors) {
        $chk = $conn->prepare("SELECT email, phone FROM students WHERE email = ? OR phone = ? LIMIT 1");
        $chk->bind_param('ss', $v['email'], $phone);
        $chk->execute();
        if ($dup = $chk->get_result()->fetch_assoc()) {
            $errors[] = ($dup['email'] === $v['email'])
                ? 'This email is already registered. Please login.'
                : 'This mobile number is already registered. Please login.';
        }
    }
    if (!$errors) {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $domains = mb_substr(implode(', ', $picked), 0, 500);
        $ins = $conn->prepare("INSERT INTO students (name, email, phone, password_hash, domains, last_login) VALUES (?, ?, ?, ?, ?, NOW())");
        $ins->bind_param('sssss', $v['name'], $v['email'], $phone, $hash, $domains);
        if ($ins->execute()) {
            student_login_session($conn->insert_id);
            header('Location: form.php');
            exit;
        }
        $errors[] = 'Could not create account. Please try again.';
    }
}
student_page_start('Create Account');
?>
<h1>Create your account</h1>
<p class="sub">Register once, then continue to your admission form.</p>

<?php if ($errors): ?><div class="adm-err"><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div><?php endif; ?>

<form method="post" novalidate autocomplete="on">
    <input type="hidden" name="csrf" value="<?= h(student_csrf()) ?>">
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">

    <label for="name">Full Name *</label>
    <input id="name" name="name" type="text" maxlength="100" value="<?= h($v['name']) ?>" placeholder="Enter your full name" required>

    <div class="row">
        <div>
            <label for="phone">Mobile Number *</label>
            <input id="phone" name="phone" type="tel" maxlength="15" value="<?= h($v['phone']) ?>" placeholder="10-digit mobile number" required>
        </div>
        <div>
            <label for="email">Email *</label>
            <input id="email" name="email" type="email" maxlength="150" value="<?= h($v['email']) ?>" placeholder="you@example.com" required>
        </div>
    </div>

    <div class="row">
        <div>
            <label for="password">Password *</label>
            <input id="password" name="password" type="password" minlength="6" placeholder="Min 6 characters" autocomplete="new-password" required>
        </div>
        <div>
            <label for="password2">Confirm Password *</label>
            <input id="password2" name="password2" type="password" minlength="6" placeholder="Re-enter password" autocomplete="new-password" required>
        </div>
    </div>

    <label>Domains you are interested in * <small>(select one or more)</small></label>
    <div class="chips">
        <?php foreach ($allowed as $i => $d): ?>
        <label class="chip">
            <input type="checkbox" name="domains[]" value="<?= h($d) ?>" <?= in_array($d, $v['domains'], true) ? 'checked' : '' ?>>
            <span><?= h($d) ?></span>
        </label>
        <?php endforeach; ?>
    </div>

    <button type="submit" class="adm-btn">Create Account &amp; Continue →</button>
</form>
<p class="alt">Already have an account? <a href="login.php">Login</a></p>
<?php student_page_end();
