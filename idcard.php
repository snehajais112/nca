<?php
// Student: view / download MY ID card (only after the admin has issued it).
//   idcard.php               -> full page with Download button
//   idcard.php?download=1    -> opens "Save as PDF" straight away
//   idcard.php?embed=1       -> just the cards (used as a preview inside the dashboard)
require_once __DIR__ . '/config/student_auth.php';   // session + DB
require_once __DIR__ . '/config/settings.php';
require_once __DIR__ . '/config/idcard_render.php';

header('X-Robots-Tag: noindex, nofollow');
$stu = student_current();
if (!$stu) { header('Location: admission/login.php'); exit; }

$card = null;
if (!empty($conn)) {
    $st = $conn->prepare("SELECT a.id, a.full_name, a.course, a.timing, a.mode, a.dob, a.father_name, a.guardian_phone, a.photo, a.enrollment_no, a.approved_at, s.phone, s.email,
                                 ic.theme AS ic_theme, ic.valid_till AS ic_valid
                          FROM admissions a JOIN students s ON s.id = a.student_id
                          JOIN id_cards ic ON ic.admission_id = a.id
                          WHERE a.student_id = ? AND a.status = 'Approved' AND a.enrollment_no IS NOT NULL LIMIT 1");
    $st->bind_param('i', $stu['id']);
    $st->execute();
    $card = $st->get_result()->fetch_assoc() ?: null;
}

$embed = !empty($_GET['embed']);
$S = inst_all();
$THEMES = idcard_themes();
$theme = $card && isset($THEMES[$card['ic_theme']]) ? $card['ic_theme'] : 'teal';
[$tName, $C1, $C2] = $THEMES[$theme];
[$b1, $b2] = inst_brand();
$opts = ['S' => $S, 'logo' => inst_img('logo', ''), 'sign' => inst_img('signature', ''), 'b1' => $b1, 'valid' => (string)($card['ic_valid'] ?? ''), 'photo_prefix' => ''];
$autoDownload = !empty($_GET['download']) && $card && !$embed;
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>My ID Card - <?= idcard_e($S['institute_name']) ?></title>
<style>
<?= idcard_css($C1, $C2) ?>
<?php if ($embed): ?>
body{background:transparent}.stage{padding:10px 4px 6px;gap:0}.zoom{zoom:1.35}.lbl{margin-top:6px}
<?php endif; ?>
</style></head><body class="single">
<?php if (!$embed): ?>
<div class="bar noprint">
    <a class="alt" href="admission/form.php">&larr; My Profile</a>
    <?php if ($card): ?><button type="button" onclick="doPrint('single')">&#11015; Download PDF (card size 54x86 mm)</button>
    <button type="button" onclick="doPrint('sheet')">Print on A4 sheet</button><?php endif; ?>
</div>
<?php endif; ?>
<div class="stage">
<?php if (!$card): ?>
    <div class="empty">Your ID card has not been issued yet.<br>It will appear here as soon as the institute generates it.</div>
<?php else: echo idcard_pair($card, $opts); endif; ?>
</div>
<?php if ($card) idcard_qr_script(''); ?>
<?php if ($autoDownload): ?><script>window.addEventListener('load',function(){setTimeout(function(){doPrint('single');},400);});</script><?php endif; ?>
</body></html>
