<?php
// HR Settings: admin profile, password, and HR working rules. Values live in institute_settings (keys hr_* / admin_pass_hash).
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.view');
inst_ensure_table();

function hs_save($conn, $k, $v) {
    $st = $conn->prepare("INSERT INTO institute_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)");
    $st->bind_param('ss', $k, $v);
    return $st->execute();
}
$cur = inst_all(true);
$errors = [];
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $act = $_POST['action'] ?? '';
    if ($act === 'profile') {
        $f = ['hr_admin_name' => trim((string)($_POST['hr_admin_name'] ?? '')), 'hr_admin_role' => trim((string)($_POST['hr_admin_role'] ?? '')),
              'hr_admin_email' => trim((string)($_POST['hr_admin_email'] ?? '')), 'hr_admin_phone' => trim((string)($_POST['hr_admin_phone'] ?? ''))];
        if ($f['hr_admin_name'] === '' || mb_strlen($f['hr_admin_name']) > 60) $errors[] = 'Name is required (up to 60 characters).';
        if (mb_strlen($f['hr_admin_role']) > 60) $errors[] = 'Role is too long (max 60 characters).';
        if ($f['hr_admin_email'] !== '' && !filter_var($f['hr_admin_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
        if ($f['hr_admin_phone'] !== '' && !preg_match('/^\+?[0-9][0-9\s\-]{6,18}$/', $f['hr_admin_phone'])) $errors[] = 'Phone number looks invalid.';
        if (!$errors) { foreach ($f as $k => $v) hs_save($conn, $k, $v); hr_flash('ok', 'Profile saved.'); header('Location: hr_settings.php'); exit; }
        $cur = $f + $cur;
    } elseif ($act === 'rules') {
        $wo = (string)($_POST['hr_weekly_off'] ?? '0'); $pd = (string)($_POST['hr_prob_soon_days'] ?? '30');
        if (!ctype_digit($wo) || (int)$wo > 6) $errors[] = 'Choose a valid weekly off day.';
        if (!ctype_digit($pd) || (int)$pd < 7 || (int)$pd > 90) $errors[] = 'Probation reminder must be between 7 and 90 days.';
        if (!$errors) { hs_save($conn, 'hr_weekly_off', $wo); hs_save($conn, 'hr_prob_soon_days', $pd); hr_flash('ok', 'Working rules saved. They apply to attendance and probation from now on.'); header('Location: hr_settings.php#rules'); exit; }
        $cur['hr_weekly_off'] = $wo; $cur['hr_prob_soon_days'] = $pd;
    } elseif ($act === 'password') {
        $old = (string)($_POST['old_pass'] ?? ''); $new = (string)($_POST['new_pass'] ?? ''); $new2 = (string)($_POST['new_pass2'] ?? '');
        $hash = $cur['admin_pass_hash'] !== '' ? $cur['admin_pass_hash'] : ADMIN_PASS_HASH;
        if (!password_verify($old, $hash)) $errors[] = 'Current password is not correct.';
        if (strlen($new) < 8) $errors[] = 'New password must be at least 8 characters.';
        if ($new !== $new2) $errors[] = 'New password and confirmation do not match.';
        if (!$errors) { hs_save($conn, 'admin_pass_hash', password_hash($new, PASSWORD_DEFAULT)); hr_flash('ok', 'Password changed. Use the new password next time you log in.'); header('Location: hr_settings.php#password'); exit; }
    }
}
$wo = ctype_digit((string)$cur['hr_weekly_off']) ? (int)$cur['hr_weekly_off'] : 0;
$pd = ctype_digit((string)$cur['hr_prob_soon_days']) && $cur['hr_prob_soon_days'] !== '' ? (int)$cur['hr_prob_soon_days'] : 30;
hr_head('HR Settings', 'hr_settings.php');
?>
<div class="pagehead"><h1>HR Settings</h1></div>
<?= hr_errors_html($errors) ?>
<div class="setgrid">
    <div class="panel idcard"><span class="pav"><?= e(hr_initials(hr_admin_name())) ?></span><h2><?= e(hr_admin_name()) ?></h2><p><?= e(hr_admin_role()) ?></p>
        <?php if (trim($cur['hr_admin_email']) !== ''): ?><p><?= e($cur['hr_admin_email']) ?></p><?php endif; ?><?php if (trim($cur['hr_admin_phone']) !== ''): ?><p><?= e($cur['hr_admin_phone']) ?></p><?php endif; ?></div>
    <div>
        <form class="panel" id="profile" method="post"><h2>My Profile</h2><?= hr_csrf_field() ?><input type="hidden" name="action" value="profile">
            <div class="g2">
                <div><label for="p_n" class="req">Full name</label><input id="p_n" name="hr_admin_name" maxlength="60" required value="<?= e($cur['hr_admin_name']) ?>" placeholder="e.g. Iris Sharma"></div>
                <div><label for="p_r">Role</label><input id="p_r" name="hr_admin_role" maxlength="60" value="<?= e($cur['hr_admin_role']) ?>" placeholder="e.g. HR Manager"></div>
                <div><label for="p_e">Email</label><input id="p_e" type="email" name="hr_admin_email" maxlength="150" value="<?= e($cur['hr_admin_email']) ?>"></div>
                <div><label for="p_p">Phone</label><input id="p_p" name="hr_admin_phone" maxlength="20" value="<?= e($cur['hr_admin_phone']) ?>"></div>
            </div>
            <p class="hint">Your name and role show in the top bar and in the dashboard greeting. The login username stays <b><?= e(ADMIN_USER) ?></b>.</p>
            <p style="margin-top:12px"><button class="btn" type="submit">Save profile</button></p>
        </form>
        <form class="panel" id="rules" method="post"><h2>Working Rules</h2><?= hr_csrf_field() ?><input type="hidden" name="action" value="rules">
            <div class="g2">
                <div><label for="r_w">Weekly off day</label><select id="r_w" name="hr_weekly_off"><?php foreach ($days as $i => $d): ?><option value="<?= $i ?>"<?= $i === $wo ? ' selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select><div class="hint">Not counted as a working day in attendance and payroll.</div></div>
                <div><label for="r_p">Probation reminder (days before end)</label><input id="r_p" type="number" name="hr_prob_soon_days" min="7" max="90" value="<?= $pd ?>"><div class="hint">Probation shows as "Due Soon" and appears in alerts inside this window.</div></div>
            </div>
            <p style="margin-top:12px"><button class="btn" type="submit">Save rules</button></p>
        </form>
        <form class="panel" id="password" method="post" autocomplete="off"><h2>Change Password</h2><?= hr_csrf_field() ?><input type="hidden" name="action" value="password">
            <div class="g3">
                <div><label for="w_o" class="req">Current password</label><input id="w_o" type="password" name="old_pass" required autocomplete="current-password"></div>
                <div><label for="w_n" class="req">New password</label><input id="w_n" type="password" name="new_pass" minlength="8" required autocomplete="new-password"></div>
                <div><label for="w_c" class="req">Confirm new password</label><input id="w_c" type="password" name="new_pass2" minlength="8" required autocomplete="new-password"></div>
            </div>
            <p class="hint">Use at least 8 characters. This is the same login used for the whole admin panel.</p>
            <p style="margin-top:12px"><button class="btn" type="submit">Change password</button></p>
        </form>
    </div>
</div>
<?php hr_foot();
