<?php
// Admin: view / download employee ID cards (front + back).
//   hr_idcard.php?ids[]=<employee id>[&ids[]=...][&download=1]
// download=1 opens the browser's "Save as PDF" dialog straight away (card size 54x86 mm).
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/settings.php';
require_once __DIR__ . '/../config/hr_idcard.php';

if (!isset($_SESSION['admin_ok'])) { header('Location: enquiries.php'); exit; }
header('X-Robots-Tag: noindex, nofollow');
if (empty($conn) || !hr_boot($conn) || !hr_idcard_boot($conn)) { http_response_code(500); exit('HR tables are not ready. Open the HR module once, then try again.'); }
if (!hr_can('hr.view') || !hr_can('hr.idcard.view') || !hr_can('employee.view')) { http_response_code(403); exit('Access denied.'); }

$csrf = $_SESSION['csrf'] ?? '';
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['ids'] ?? [])))));
if (isset($_GET['id'])) $ids[] = (int)$_GET['id'];
$ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 60);

// "Apply" (valid-till date) is a POST with the CSRF token, then comes back here
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))), 0, 60);
    $back = 'hr_idcard.php?' . http_build_query(['ids' => $pids]);
    if (!hash_equals((string)$csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid request token.'); }
    if (hr_can('hr.idcard.issue') && hr_date_ok((string)($_POST['valid'] ?? ''))) {
        foreach ($pids as $pid) hr_idcard_set_valid($conn, $pid, (string)$_POST['valid']);
        $back .= '&updated=1';
    }
    header('Location: ' . $back); exit;
}

$cards = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $cards = hr_rows($conn, "SELECT e.id AS employee_id, e.full_name, e.photo, e.blood_group, g.name AS desig_name,
                                    c.card_no, c.issue_date, c.valid_till
                             FROM hrm_id_cards c
                             JOIN hrm_employees e ON e.id = c.employee_id
                             LEFT JOIN hrm_designations g ON g.id = e.designation_id
                             WHERE c.status = 'Active' AND e.id IN ($in) ORDER BY c.card_no", str_repeat('i', count($ids)), $ids);
}

$S = inst_all();
[$b1, $b2] = inst_brand();
$opts = ['S' => $S, 'logo' => inst_img('logo', '../'), 'b1' => $b1, 'photo_url' => 'hr_file.php?t=photo&id='];
$autoDownload = !empty($_GET['download']) && $cards;
$validDefault = $cards ? $cards[0]['valid_till'] : date('Y-m-d', strtotime('+1 year'));
$canIssue = hr_can('hr.idcard.issue');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Employee ID Cards - <?= idcard_e($S['institute_name']) ?></title>
<style>
<?= hr_idcard_css() ?>
</style></head><body class="single">
<div class="bar noprint">
    <a class="alt" href="hr_idcards.php">&larr; Employee ID Cards</a>
    <?php if ($cards): ?>
    <button type="button" onclick="doPrint('single')">&#11015; Download PDF (card size 54x86 mm)</button>
    <button type="button" onclick="doPrint('sheet')">Print on A4 sheet</button>
    <?php if ($canIssue): ?>
    <form method="post" action="hr_idcard.php">
        <input type="hidden" name="csrf" value="<?= idcard_e($csrf) ?>">
        <?php foreach (array_column($cards, 'employee_id') as $i): ?><input type="hidden" name="ids[]" value="<?= (int)$i ?>"><?php endforeach; ?>
        <label for="valid">Valid till</label><input id="valid" type="date" name="valid" value="<?= idcard_e($validDefault) ?>"><button type="submit">Apply</button>
    </form>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php if (!empty($_GET['updated'])): ?><div class="flash noprint">Validity date updated.</div><?php endif; ?>
<div class="stage">
<?php if (!$cards): ?>
    <div class="empty">No issued card found for this selection.<br>Go to <a href="hr_idcards.php" style="color:#f58220;font-weight:700">Employee ID Cards</a> and generate it first.</div>
<?php endif; ?>
<?php foreach ($cards as $c) echo hr_idcard_pair($c, $opts); ?>
</div>
<?php idcard_qr_script('../'); ?>
<?php if ($autoDownload): ?><script>window.addEventListener('load',function(){setTimeout(function(){doPrint('single');},400);});</script><?php endif; ?>
</body></html>
