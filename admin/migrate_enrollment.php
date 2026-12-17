<?php
// One-time tool: convert old enrollment numbers (NCA-ENR-2026-0001) to the new format (NCA/2026/FS/0001).
// The year and serial stay the same; only the course code is added. Receipts, certificates and ID cards
// that use the old number are updated too. Open it from the browser while logged in as admin, check the
// preview, then press the button. Safe to run again (already converted numbers are skipped).
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/certificate.php';

$rows = [];
$res = $conn->query("SELECT id, full_name, course, enrollment_no FROM admissions WHERE enrollment_no LIKE 'NCA-ENR-%' ORDER BY id");
while ($res && ($r = $res->fetch_assoc())) {
    if (!preg_match('/^NCA-ENR-(\d{4})-(\d+)$/', $r['enrollment_no'], $m)) continue;
    $r['new'] = ENROLL_BRAND . '/' . $m[1] . '/' . course_code($r['course']) . '/' . str_pad($m[2], 4, '0', STR_PAD_LEFT);
    $rows[] = $r;
}

$done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $rows) {
    csrf_or_die();
    $conn->begin_transaction();
    $ok = true; $n = 0;
    foreach ($rows as $r) {
        foreach ([['admissions', 'enrollment_no'], ['fee_receipts', 'enrollment_no'], ['certificates', 'enrollment_id'], ['id_cards', 'enrollment_no']] as [$t, $c]) {
            $st = $conn->prepare("UPDATE $t SET $c = ? WHERE $c = ?");
            if (!$st) { if ($t === 'id_cards' || $t === 'fee_receipts') continue; $ok = false; break 2; }
            $st->bind_param('ss', $r['new'], $r['enrollment_no']);
            if (!$st->execute()) { $ok = false; break 2; }
        }
        $n++;
    }
    if ($ok) { $conn->commit(); $done = $n . ' enrollment number(s) converted.'; $rows = []; }
    else { $conn->rollback(); $done = 'ERR:Conversion failed and nothing was changed (' . $conn->error . ').'; }
}

admin_head('Convert Enrollment Numbers', 'admissions.php');
?>
<h1 style="font-size:20px;color:#57091c;margin-bottom:4px">Convert enrollment numbers</h1>
<p style="color:#777;font-size:12px;margin-bottom:16px">Old format <b>NCA-ENR-2026-0001</b> &rarr; new format <b>NCA/2026/FS/0001</b>. Fee receipts, certificates and ID cards are updated automatically.</p>
<?php if ($done): $err = strpos($done, 'ERR:') === 0; ?><div class="flash<?= $err ? ' err' : '' ?>"><?= e($err ? substr($done, 4) : $done) ?></div><?php endif; ?>
<?php if (!$rows): ?>
    <div class="panel">Nothing to convert. All enrollment numbers are already in the new format.</div>
<?php else: ?>
<div class="card"><table style="min-width:600px"><tr><th>Student</th><th>Course</th><th>Old number</th><th>New number</th></tr>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['full_name']) ?></b></td><td><?= e($r['course']) ?></td><td><?= e($r['enrollment_no']) ?></td><td><b style="color:#57091c"><?= e($r['new']) ?></b></td></tr><?php endforeach; ?>
</table></div>
<form method="post" style="margin-top:14px" onsubmit="return confirm('Convert these enrollment numbers? Students will see their new number.');">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button class="btn green" type="submit">Convert <?= count($rows) ?> number(s)</button>
    <a class="btn alt" href="admissions.php">Cancel</a>
</form>
<?php endif; ?>
<?php admin_foot();
