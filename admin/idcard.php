<?php
// Admin: view / download student ID cards (front + back).
//   idcard.php?ids[]=12&ids[]=15[&theme=blue][&valid=2027-09][&download=1]   (ids = admissions.id of Approved students)
// download=1 opens the browser's "Save as PDF" dialog straight away (card size 54x86 mm).
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/settings.php';
require_once __DIR__ . '/../config/idcard_render.php';

if (!isset($_SESSION['admin_ok'])) { header('Location: enquiries.php'); exit; }
header('X-Robots-Tag: noindex, nofollow');

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['ids'] ?? [])))));
if (isset($_GET['id'])) $ids[] = (int)$_GET['id'];
$ids = array_slice(array_unique(array_filter($ids)), 0, 60);

$cards = [];
if ($ids && !empty($conn)) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $conn->prepare("SELECT a.id, a.full_name, a.course, a.timing, a.mode, a.dob, a.father_name, a.guardian_phone, a.photo, a.enrollment_no, a.approved_at, s.phone, s.email,
                                 ic.theme AS ic_theme, ic.valid_till AS ic_valid
                          FROM admissions a JOIN students s ON s.id = a.student_id
                          LEFT JOIN id_cards ic ON ic.admission_id = a.id
                          WHERE a.status = 'Approved' AND a.enrollment_no IS NOT NULL AND a.id IN ($in)
                          ORDER BY a.enrollment_no");
    $st->bind_param(str_repeat('i', count($ids)), ...$ids);
    $st->execute();
    $cards = $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

$S = inst_all();
$logo = inst_img('logo', '../');
$sign = inst_img('signature', '../');
[$b1, $b2] = inst_brand();
$THEMES = idcard_themes();

// Colours / validity: URL wins -> else what was saved when the card was issued (single card) -> else defaults
$one = count($cards) === 1 ? $cards[0] : null;
$theme = $_GET['theme'] ?? ($one['ic_theme'] ?? 'teal');
if (!isset($THEMES[$theme])) $theme = 'teal';
[$tName, $C1, $C2] = $THEMES[$theme];
$valid = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['valid'] ?? '')) ? $_GET['valid'] : (string)($one['ic_valid'] ?? '');

// "Apply" on an already-issued card also updates what the student sees
if (!empty($conn) && $cards && (isset($_GET['theme']) || isset($_GET['valid']))) {
    $u = $conn->prepare("UPDATE id_cards SET theme = ?, valid_till = ?, updated_at = NOW() WHERE admission_id = ?");
    foreach ($cards as $c) { $aid = (int)$c['id']; $vv = $valid !== '' ? $valid : null; $u->bind_param('ssi', $theme, $vv, $aid); $u->execute(); }
}
$validDefault = $valid ?: date('Y-m', strtotime('+1 year'));
$opts = ['S' => $S, 'logo' => $logo, 'sign' => $sign, 'b1' => $b1, 'valid' => $valid, 'photo_prefix' => '../'];
$autoDownload = !empty($_GET['download']) && $cards;
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Student ID Cards - <?= e($S['institute_name']) ?></title>
<style>
<?= idcard_css($C1, $C2) ?>
</style></head><body class="single">
<div class="bar noprint">
    <a class="alt" href="idcards.php">&larr; ID Cards</a>
    <?php if ($cards): ?>
    <button type="button" onclick="doPrint('single')">&#11015; Download PDF (card size 54x86 mm)</button>
    <button type="button" onclick="doPrint('sheet')">Print on A4 sheet</button>
    <form method="get"><?php foreach (array_column($cards, 'id') as $i): ?><input type="hidden" name="ids[]" value="<?= (int)$i ?>"><?php endforeach; ?>
        <label for="theme">Colors</label>
        <select id="theme" name="theme" onchange="this.form.submit()"><?php foreach ($THEMES as $k => $t): ?><option value="<?= e($k) ?>"<?= $k === $theme ? ' selected' : '' ?>><?= e($t[0]) ?></option><?php endforeach; ?></select>
        <label for="valid">Valid till</label><input id="valid" type="month" name="valid" value="<?= e($validDefault) ?>"><button type="submit">Apply</button></form>
    <?php endif; ?>
</div>
<div class="stage">
<?php if (!$cards): ?>
    <div class="empty">No approved student selected.<br>Go to <a href="idcards.php" style="color:#57091c;font-weight:700">ID Cards</a> and choose a student.</div>
<?php endif; ?>
<?php foreach ($cards as $c) echo idcard_pair($c, $opts); ?>
</div>
<?php idcard_qr_script('../'); ?>
<?php if ($autoDownload): ?><script>window.addEventListener('load',function(){setTimeout(function(){doPrint('single');},400);});</script><?php endif; ?>
</body></html>
