<?php
// Admin: issue ID cards to approved students. Once issued, the card is available to VIEW / DOWNLOAD here
// and also appears in the student's own dashboard (admission/form.php).
require_once __DIR__ . '/_ui.php';

$flash = $_SESSION['idc_flash'] ?? ''; unset($_SESSION['idc_flash']);

// ---------- Issue / revoke ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($conn)) {
    csrf_or_die();
    if (!empty($_POST['revoke'])) {
        $aid = (int)$_POST['revoke'];
        $d = $conn->prepare("DELETE FROM id_cards WHERE admission_id = ?");
        $d->bind_param('i', $aid); $d->execute();
        $_SESSION['idc_flash'] = 'ID card removed. The student can no longer see it.';
    } else {
        $ids = !empty($_POST['issue_one']) ? [(int)$_POST['issue_one']] : array_map('intval', (array)($_POST['ids'] ?? []));
        $ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 100);
        $n = 0;
        if ($ids) {
            $sel = $conn->prepare("SELECT enrollment_no FROM admissions WHERE id = ? AND status = 'Approved' AND enrollment_no IS NOT NULL");
            $ins = $conn->prepare("INSERT INTO id_cards (admission_id, enrollment_no) VALUES (?, ?) ON DUPLICATE KEY UPDATE enrollment_no = VALUES(enrollment_no), updated_at = NOW()");
            foreach ($ids as $aid) {
                $sel->bind_param('i', $aid); $sel->execute();
                $row = $sel->get_result()->fetch_assoc();
                if (!$row) continue;
                $ins->bind_param('is', $aid, $row['enrollment_no']);
                if ($ins->execute()) $n++;
            }
        }
        $_SESSION['idc_flash'] = $n ? ($n === 1 ? 'ID card generated. You can now view or download it.' : $n . ' ID cards generated. You can now view or download them.') : 'Nothing was generated.';
    }
    header('Location: idcards.php' . (($_POST['q'] ?? '') !== '' ? '?q=' . rawurlencode((string)$_POST['q']) : ''));
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
$where = "WHERE a.status = 'Approved' AND a.enrollment_no IS NOT NULL";
$params = []; $types = '';
if ($q !== '') {
    $where .= " AND (a.full_name LIKE ? OR a.enrollment_no LIKE ? OR a.course LIKE ? OR s.phone LIKE ?)";
    $like = '%' . $q . '%'; $params = [$like, $like, $like, $like]; $types = 'ssss';
}
$st = $conn->prepare("SELECT a.id, a.full_name, a.course, a.timing, a.photo, a.enrollment_no, a.approved_at, s.phone, ic.issued_at
                      FROM admissions a JOIN students s ON s.id = a.student_id
                      LEFT JOIN id_cards ic ON ic.admission_id = a.id
                      $where ORDER BY a.approved_at DESC, a.id DESC LIMIT 300");
if ($types) $st->bind_param($types, ...$params);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

admin_head('ID Cards', 'idcards.php');
?>
<h1 style="font-size:20px;color:#57091c;margin-bottom:4px">Student ID Cards</h1>
<p style="color:#777;font-size:12px;margin-bottom:16px">Generate a front &amp; back ID card for any approved student. After generating you can <b>View</b> or <b>Download</b> it, and the student sees it in their own dashboard. Logo, signature, address and phone are taken from Institute Settings.</p>

<?php if ($flash): ?><div class="flash"><?= e($flash) ?></div><?php endif; ?>

<form method="get" class="filters">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name, enrollment no, course, mobile">
    <button class="btn" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn alt" href="idcards.php">Reset</a><?php endif; ?>
</form>

<form method="post" action="idcards.php" id="bulk">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>">
<input type="hidden" name="q" value="<?= e($q) ?>">
<div class="card">
<?php if (!$rows): ?><div class="empty">No approved students found. Approve an admission first to create an ID card.</div>
<?php else: ?>
<table style="min-width:860px">
    <tr><th style="width:34px"><input type="checkbox" id="all" aria-label="Select all"></th><th>Photo</th><th>Student</th><th>Enrollment No</th><th>Course / Batch</th><th>ID Card</th><th></th></tr>
    <?php foreach ($rows as $r): $ph = $r['photo'] && is_file(__DIR__ . '/../uploads/admissions/' . basename($r['photo'])) ? '../uploads/admissions/' . rawurlencode(basename($r['photo'])) : ''; $aid = (int)$r['id']; ?>
    <tr>
        <td><input type="checkbox" name="ids[]" value="<?= $aid ?>" class="pick"></td>
        <td><?php if ($ph): ?><img src="<?= e($ph) ?>" alt="" style="width:36px;height:46px;object-fit:cover;border-radius:5px;border:1px solid #e6d3d7"><?php else: ?><span style="display:inline-flex;width:36px;height:46px;border-radius:5px;background:#f4e9ec;color:#57091c;font-weight:700;align-items:center;justify-content:center"><?= e(strtoupper(mb_substr($r['full_name'], 0, 1))) ?></span><?php endif; ?></td>
        <td><b><?= e($r['full_name']) ?></b><br><small style="color:#888"><?= e($r['phone']) ?></small></td>
        <td><b style="color:#57091c"><?= e($r['enrollment_no']) ?></b></td>
        <td><?= e($r['course']) ?><br><small style="color:#888"><?= e($r['timing']) ?></small></td>
        <td>
            <?php if ($r['issued_at']): ?><span class="pill" style="background:#16a34a">Issued</span><br><small style="color:#888"><?= e(date('d M Y', strtotime($r['issued_at']))) ?></small>
            <?php else: ?><span class="pill" style="background:#9ca3af">Not generated</span><?php endif; ?>
        </td>
        <td style="white-space:nowrap">
            <?php if ($r['issued_at']): ?>
                <a class="btn sm" href="idcard.php?ids[]=<?= $aid ?>" target="_blank">View</a>
                <a class="btn sm green" href="idcard.php?ids[]=<?= $aid ?>&amp;download=1" target="_blank">Download</a>
                <button class="btn sm alt" type="submit" name="revoke" value="<?= $aid ?>" onclick="return confirm('Remove this ID card? The student will no longer see it.')">Remove</button>
            <?php else: ?>
                <button class="btn sm" type="submit" name="issue_one" value="<?= $aid ?>">Generate ID Card</button>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</div>
<?php if ($rows): ?><p style="margin-top:14px"><button class="btn green" type="submit">Generate selected (<span id="cnt">0</span>)</button></p><?php endif; ?>
</form>
<script>
(function(){
  var all=document.getElementById('all'), picks=[].slice.call(document.querySelectorAll('.pick')), cnt=document.getElementById('cnt');
  function upd(){ if(cnt) cnt.textContent=picks.filter(function(p){return p.checked;}).length; }
  if(all) all.onchange=function(){ picks.forEach(function(p){p.checked=all.checked;}); upd(); };
  picks.forEach(function(p){p.onchange=upd;});
  var f=document.getElementById('bulk');
  if(f) f.addEventListener('submit',function(e){
    var s=e.submitter; if(s && s.name) return;           // row buttons (generate one / remove) work without ticking
    if(!picks.some(function(p){return p.checked;})){ e.preventDefault(); alert('Select at least one student.'); }
  });
})();
</script>
<?php admin_foot();
