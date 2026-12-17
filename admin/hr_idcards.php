<?php
// HR > Employee ID Cards: generate, view/download and cancel employee ID cards.
// (Student ID cards stay in admin/idcards.php - unchanged.)
require_once __DIR__ . '/_hr_ui.php';
require_once __DIR__ . '/../config/hr_idcard.php';
hr_guard('hr.idcard.view');
$idcOk = hr_idcard_boot($conn);
$self = 'hr_idcards.php';

// ---------- Generate / cancel ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $back = $self . (($_POST['q'] ?? '') !== '' ? '?q=' . rawurlencode(mb_substr((string)$_POST['q'], 0, 80)) : '');
    if (!hr_can('hr.idcard.issue')) { hr_flash('err', 'You do not have permission to issue or cancel ID cards.'); hr_redirect($back); }
    if (!$idcOk) { hr_flash('err', 'The ID card table could not be created. Check the PHP error log and the MySQL user rights.'); hr_redirect($back); }

    if (!empty($_POST['cancel'])) {
        $okc = hr_idcard_cancel($conn, (int)$_POST['cancel']);
        hr_flash($okc ? 'ok' : 'err', $okc ? 'ID card cancelled. Its number stays reserved; generating again re-issues the same number.' : 'No active ID card found for this employee.');
    } else {
        $ids = !empty($_POST['issue_one']) ? [(int)$_POST['issue_one']] : array_map('intval', (array)($_POST['ids'] ?? []));
        $ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 100);
        $n = 0; $lastErr = '';
        foreach ($ids as $eid) {
            $had = hr_row($conn, "SELECT status FROM hrm_id_cards WHERE employee_id = ?", 'i', [$eid]);
            if ($had && $had['status'] === 'Active') continue;            // already has a live card
            $err = '';
            if (hr_idcard_issue($conn, $eid, $err)) $n++; elseif ($err !== '') $lastErr = $err;
        }
        if ($n) hr_flash('ok', $n === 1 ? 'ID card generated. You can now view or download it.' : $n . ' ID cards generated. You can now view or download them.');
        else hr_flash('err', $lastErr !== '' ? $lastErr : 'Nothing was generated (the selected employees already have a card).');
    }
    hr_redirect($back);
}

// ---------- List ----------
$q = hr_get('q', 80);
$fstate = hr_get('state', 10); if (!in_array($fstate, ['issued', 'pending', 'cancelled'], true)) $fstate = '';
$where = ["(" . hr_working_sql('e') . " OR e.status = 'Joining Pending' OR c.id IS NOT NULL)"]; $types = ''; $params = [];
if ($q !== '') {
    $where[] = "(e.full_name LIKE ? OR e.emp_code LIKE ? OR e.mobile LIKE ? OR c.card_no LIKE ?)";
    $like = '%' . $q . '%'; $types .= 'ssss'; $params = [$like, $like, $like, $like];
}
if ($fstate === 'issued')    $where[] = "c.status = 'Active'";
if ($fstate === 'cancelled') $where[] = "c.status = 'Cancelled'";
if ($fstate === 'pending')   $where[] = "(c.id IS NULL OR c.status = 'Cancelled')";
$rows = $idcOk ? hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name, e.photo, e.mobile, e.status AS emp_status, d.name AS dept_name, g.name AS desig_name,
                                        c.card_no, c.issue_date, c.valid_till, c.status AS card_status
                                 FROM hrm_employees e
                                 LEFT JOIN hrm_id_cards c ON c.employee_id = e.id
                                 LEFT JOIN hrm_departments d ON d.id = e.department_id
                                 LEFT JOIN hrm_designations g ON g.id = e.designation_id
                                 WHERE " . implode(' AND ', $where) . " ORDER BY e.id DESC LIMIT 300", $types, $params) : [];
$canIssue = hr_can('hr.idcard.issue');

hr_head('Employee ID Cards', 'hr_idcards.php', 'Employee ID Cards');
?>
<div class="pagehead"><h1>Employee ID Cards <small class="muted">(<?= count($rows) ?>)</small></h1></div>
<p class="hint" style="margin-bottom:14px">Generate a front &amp; back ID card for any employee. The card number is created once, in the series
<b><?= e(HR_IDC_PREFIX) ?>YYYY/MM/<?= e(HR_IDC_SERIES) ?><?= e(str_pad('1', HR_IDC_PAD, '0', STR_PAD_LEFT)) ?></b> (year/month of joining, then a running serial that is never reused).
Photo, name, designation and blood group come from the employee profile; logo, address, phone and e-mail come from Settings. Student ID cards are separate (ID Cards in the top menu).</p>

<form method="get" class="filters hr noprint">
    <input name="q" placeholder="Search name, employee ID, mobile or card no" value="<?= e($q) ?>" aria-label="Search">
    <select name="state" aria-label="Card status">
        <option value="">All</option>
        <option value="issued"<?= $fstate === 'issued' ? ' selected' : '' ?>>Card issued</option>
        <option value="pending"<?= $fstate === 'pending' ? ' selected' : '' ?>>No card yet / cancelled</option>
        <option value="cancelled"<?= $fstate === 'cancelled' ? ' selected' : '' ?>>Cancelled</option>
    </select>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="<?= e($self) ?>">Reset</a>
</form>

<form method="post" action="<?= e($self) ?>" id="bulk">
<?= hr_csrf_field() ?><input type="hidden" name="q" value="<?= e($q) ?>">
<div class="card">
<?php if (!$rows): ?><div class="empty">No employees found. Add an employee first, then come back to generate the ID card.</div>
<?php else: ?>
<table class="rt emp-list"><thead><tr>
    <?php if ($canIssue): ?><th style="width:34px"><input type="checkbox" id="all" aria-label="Select all"></th><?php endif; ?>
    <th>Photo</th><th>Employee</th><th class="m-hide">Designation</th><th>ID Card No</th><th>Card</th><th class="noprint"></th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; $live = $r['card_status'] === 'Active'; ?>
<tr>
    <?php if ($canIssue): ?><td data-label=""><?php if (!$live): ?><input type="checkbox" name="ids[]" value="<?= $id ?>" class="pick" aria-label="Select <?= e($r['full_name']) ?>"><?php endif; ?></td><?php endif; ?>
    <td data-label="" class="pcell"><?php if ($r['photo']): ?><img class="avatar" src="hr_file.php?t=photo&amp;id=<?= $id ?>" alt="" loading="lazy"><?php else: ?><span class="avatar"><?= e(hr_initials($r['full_name'])) ?></span><?php endif; ?></td>
    <td data-label="Employee"><a href="employee_profile.php?id=<?= $id ?>"><b><?= e($r['full_name']) ?></b></a><small class="muted" style="display:block"><?= e($r['emp_code']) ?> &middot; <?= e($r['emp_status']) ?></small></td>
    <td data-label="Designation" class="m-hide"><?= e($r['desig_name'] ?: '-') ?><small class="muted" style="display:block"><?= e($r['dept_name'] ?: '') ?></small></td>
    <td data-label="ID Card No" class="nowrap"><?= $r['card_no'] ? '<b>' . e($r['card_no']) . '</b>' : '<span class="muted">Not generated</span>' ?></td>
    <td data-label="Card"><?php if ($live): ?><span class="pill ok">Issued</span><small class="muted" style="display:block">Valid till <?= e(hr_fmt_date($r['valid_till'])) ?></small>
        <?php elseif ($r['card_status'] === 'Cancelled'): ?><span class="pill mute">Cancelled</span>
        <?php else: ?><span class="pill warn">Pending</span><?php endif; ?></td>
    <td class="act noprint"><div class="rowacts">
        <?php if ($live): ?>
            <a class="btn sm" href="hr_idcard.php?ids[]=<?= $id ?>" target="_blank" rel="noopener">View</a>
            <a class="btn alt sm" href="hr_idcard.php?ids[]=<?= $id ?>&amp;download=1" target="_blank" rel="noopener">Download</a>
            <?php if ($canIssue): ?><button class="btn alt sm" type="submit" name="cancel" value="<?= $id ?>" onclick="return confirm('Cancel this ID card? The card number stays reserved for this employee.')">Cancel</button><?php endif; ?>
        <?php elseif ($canIssue): ?>
            <button class="btn sm" type="submit" name="issue_one" value="<?= $id ?>"><?= $r['card_status'] === 'Cancelled' ? 'Re-issue' : 'Generate ID Card' ?></button>
        <?php endif; ?>
    </div></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
<?php if ($rows && $canIssue): ?><p style="margin-top:14px"><button class="btn" type="submit">Generate selected (<span id="cnt">0</span>)</button></p><?php endif; ?>
</form>
<script>
(function(){
  var all=document.getElementById('all'), picks=[].slice.call(document.querySelectorAll('.pick')), cnt=document.getElementById('cnt');
  function upd(){ if(cnt) cnt.textContent=picks.filter(function(p){return p.checked;}).length; }
  if(all) all.onchange=function(){ picks.forEach(function(p){p.checked=all.checked;}); upd(); };
  picks.forEach(function(p){p.onchange=upd;});
  var f=document.getElementById('bulk');
  if(f) f.addEventListener('submit',function(ev){
    var s=ev.submitter; if(s && s.name) return;          // row buttons (generate one / cancel) work without ticking
    if(!picks.some(function(p){return p.checked;})){ ev.preventDefault(); alert('Select at least one employee.'); }
  });
})();
</script>
<?php hr_foot();
