<?php
// HR > Probation (route: /hr/probation). Dashboard (list) and the review page for one employee: probation.php?emp=ID (GET /probation/:employeeId).
// POST actions on the review page: confirm (POST /probation/:id/confirm), extend (.../extend), end (.../end), remark (HR remarks / review note).
// State is read from / written to the EXISTING employee probation columns; the history table keeps every change.
require_once __DIR__ . '/_hr_p1_ui.php';
hr_guard('probation.view');
$GLOBALS['p1_self'] = 'probation.php';
$canManage = hr_can('probation.manage'); $canConfirm = hr_can('probation.confirm'); $canExtend = hr_can('probation.extend');
$empId = (int)($_GET['emp'] ?? $_POST['emp'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = (string)($_POST['action'] ?? ''); $back = 'probation.php?emp=' . $empId;
    $err = 'Action not allowed.';
    if ($action === 'confirm' && $canConfirm) $err = hr_prob_confirm($conn, $empId, hr_in('date', 10), hr_in('remarks', 500));
    elseif ($action === 'extend' && $canExtend) $err = hr_prob_extend($conn, $empId, hr_in('new_end', 10), hr_in('reason', 300), hr_in('remarks', 500));
    elseif ($action === 'end' && $canManage) $err = hr_prob_end($conn, $empId, hr_in('reason', 300), hr_in('remarks', 500));
    elseif ($action === 'remark' && $canManage) $err = hr_prob_remark($conn, $empId, hr_in('remarks', 500), hr_in('kind', 8) === 'Review' ? 'Review' : 'Remark');
    if ($err === 'Action not allowed.') hr_flash('err', 'You do not have permission to do this.');
    else hr_flash($err ? 'err' : 'ok', $err ?: ['confirm' => 'Employee confirmed.', 'extend' => 'Probation extended.', 'end' => 'Probation ended and employment terminated.', 'remark' => 'Remarks saved.'][$action]);
    hr_redirect($back);
}

// =================================================================== review page
if ($empId > 0):
    $e = hr_prob_get($conn, $empId);
    if (!$e) { hr_flash('err', 'This employee has no probation record.'); hr_redirect('probation.php'); }
    $ps = hr_prob_status($e); $left = hr_prob_days_left($e); $open = hr_prob_open($e); $hist = hr_prob_history($conn, $empId);
    hr_head('Probation - ' . $e['full_name'], 'probation.php');
    ?>
<link rel="stylesheet" href="assets/hr-p1.css?v=1"><script src="assets/hr-p1.js?v=1" defer></script>
<div class="pagehead"><h1>Probation Review</h1><div class="acts noprint"><a class="btn alt" href="probation.php">&larr; Probation Dashboard</a><a class="btn alt" href="employee_profile.php?id=<?= $empId ?>&amp;tab=probation">Employee Profile</a></div></div>
<div class="panel"><div class="dl">
    <div><small>Employee</small><span><b><?= e($e['full_name']) ?></b> (<?= e($e['emp_code']) ?>)</span></div>
    <div><small>Department / Designation</small><span><?= e(($e['dept_name'] ?: '-') . ' / ' . ($e['desig_name'] ?: '-')) ?></span></div>
    <div><small>Employee status</small><span><?= hr_pill($e['status']) ?></span></div>
    <div><small>Probation status</small><span><?= hr_pill($ps) ?></span></div>
    <div><small>Probation period</small><span><?= $e['probation_months'] ? (int)$e['probation_months'] . ' month(s)' : '-' ?></span></div>
    <div><small>Start date</small><span><?= e(hr_fmt_date($e['probation_start_date'])) ?></span></div>
    <div><small>End date</small><span><?= e(hr_fmt_date($e['probation_end_date'])) ?></span></div>
    <div><small>Days remaining</small><span><?= $left === null ? '-' : ($left < 0 ? '<b style="color:#b91c1c">' . abs($left) . ' overdue</b>' : (int)$left) ?></span></div>
    <div><small>Confirmation</small><span><?= hr_pill($e['confirmation_status']) ?><?= $e['confirmation_date'] ? ' on ' . e(hr_fmt_date($e['confirmation_date'])) : '' ?></span></div>
</div></div>

<?php if ($open && ($canConfirm || $canExtend || $canManage)): ?>
<div class="probacts noprint">
<?php if ($canConfirm): ?><div class="panel"><h2>Confirm employee</h2>
    <form method="post" class="pf" data-confirm="Confirm this employee? Their status becomes Confirmed."><?= hr_csrf_field() ?><input type="hidden" name="emp" value="<?= $empId ?>"><input type="hidden" name="action" value="confirm">
        <div><label class="req" for="c_date">Confirmation date</label><input id="c_date" type="date" name="date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" min="<?= e((string)$e['probation_start_date']) ?>" required></div>
        <div style="margin-top:8px"><label for="c_rem">Remarks</label><textarea id="c_rem" name="remarks" rows="2" maxlength="500"></textarea></div>
        <button class="btn green" type="submit" style="margin-top:8px">Confirm employee</button></form></div><?php endif; ?>
<?php if ($canExtend): ?><div class="panel"><h2>Extend probation</h2>
    <form method="post" class="pf" data-confirm="Extend the probation? The current dates are saved in the history."><?= hr_csrf_field() ?><input type="hidden" name="emp" value="<?= $empId ?>"><input type="hidden" name="action" value="extend">
        <div><label class="req" for="x_end">New end date</label><input id="x_end" type="date" name="new_end" min="<?= e(date('Y-m-d', strtotime((string)$e['probation_end_date'] . ' +1 day'))) ?>" required></div>
        <div style="margin-top:8px"><label class="req" for="x_reason">Reason</label><input id="x_reason" name="reason" maxlength="300" required minlength="5"></div>
        <div style="margin-top:8px"><label for="x_rem">HR remarks</label><textarea id="x_rem" name="remarks" rows="2" maxlength="500"></textarea></div>
        <button class="btn" type="submit" style="margin-top:8px">Extend probation</button></form></div><?php endif; ?>
<?php if ($canManage): ?><div class="panel"><h2>End probation (end employment)</h2>
    <form method="post" class="pf" data-confirm="End the probation and TERMINATE this employee? This changes the employee status to Terminated."><?= hr_csrf_field() ?><input type="hidden" name="emp" value="<?= $empId ?>"><input type="hidden" name="action" value="end">
        <div><label class="req" for="e_reason">Reason</label><input id="e_reason" name="reason" maxlength="300" required minlength="5"></div>
        <div style="margin-top:8px"><label for="e_rem">HR remarks</label><textarea id="e_rem" name="remarks" rows="2" maxlength="500"></textarea></div>
        <button class="btn danger" type="submit" style="margin-top:8px">End probation</button></form></div><?php endif; ?>
</div>
<?php elseif (!$open): ?><p class="hint">This probation is closed (<?= e($ps) ?>); only remarks can be added.</p><?php endif; ?>

<?php if ($canManage): ?><div class="panel noprint"><h2>Add HR remarks / review note</h2>
    <form method="post" class="rowform"><?= hr_csrf_field() ?><input type="hidden" name="emp" value="<?= $empId ?>"><input type="hidden" name="action" value="remark">
        <div style="flex:0 0 auto"><label for="k">Type</label><select id="k" name="kind"><option>Review</option><option>Remark</option></select></div>
        <div style="flex:3"><label class="req" for="r_rem">Remarks</label><input id="r_rem" name="remarks" maxlength="500" required minlength="3"></div>
        <div style="flex:0 0 auto"><button class="btn" type="submit">Save</button></div></form></div><?php endif; ?>

<div class="panel"><h2>Probation history</h2>
<?php if (!$hist): ?><div class="empty">No history recorded yet.</div><?php else: ?>
<ul class="timeline"><?php foreach ($hist as $h): ?><li><b><?= e($h['event']) ?></b> <span class="muted">&middot; <?= e(date('d M Y, h:i A', strtotime($h['created_at']))) ?> &middot; <?= e($h['actor']) ?></span>
    <?php if ($h['event'] === 'Extended'): ?><br><small>Dates: <?= e(hr_fmt_date($h['old_start_date'])) ?> &ndash; <?= e(hr_fmt_date($h['old_end_date'])) ?> &rarr; ends <?= e(hr_fmt_date($h['new_end_date'])) ?></small>
    <?php elseif ($h['event'] === 'Confirmed'): ?><br><small>Confirmed on <?= e(hr_fmt_date($h['confirmation_date'])) ?> (probation <?= e(hr_fmt_date($h['old_start_date'])) ?> &ndash; <?= e(hr_fmt_date($h['old_end_date'])) ?>)</small>
    <?php elseif ($h['event'] === 'Started'): ?><br><small>Probation <?= e(hr_fmt_date($h['old_start_date'])) ?> &ndash; <?= e(hr_fmt_date($h['new_end_date'])) ?></small><?php endif; ?>
    <?= $h['reason'] ? '<br><small>Reason: ' . e($h['reason']) . '</small>' : '' ?><?= $h['remarks'] ? '<br><small>' . e($h['remarks']) . '</small>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?></div>
<?php hr_foot(); return; endif;

// =================================================================== dashboard
$q = hr_get('q', 80); $fdept = (int)($_GET['dept'] ?? 0); $fstat = hr_get('status', 20); if (!in_array($fstat, hr_prob_statuses(), true)) $fstat = '';
$where = ['e.probation_applicable = 1']; $types = ''; $params = [];
if ($q !== '') { $where[] = "(e.emp_code LIKE ? OR e.full_name LIKE ? OR e.mobile LIKE ?)"; $types .= 'sss'; for ($k = 0; $k < 3; $k++) $params[] = "%$q%"; }
if ($fdept > 0) { $where[] = "e.department_id = ?"; $types .= 'i'; $params[] = $fdept; }
if ($fstat !== '') $where[] = '(' . hr_prob_status_sql($fstat) . ')';
$ws = 'WHERE ' . implode(' AND ', $where);
$sortMap = ['code' => 'e.emp_code', 'name' => 'e.full_name', 'dept' => 'd.name', 'desig' => 'g.name', 'start' => 'e.probation_start_date', 'end' => 'e.probation_end_date'];
$sort = hr_get('sort', 10); if (!isset($sortMap[$sort])) $sort = '';
$dir = strtolower(hr_get('dir', 4)) === 'desc' ? 'desc' : 'asc';
$orderBy = $sort !== '' ? $sortMap[$sort] . ' ' . strtoupper($dir) . ', e.id DESC' : 'e.probation_end_date IS NULL, e.probation_end_date ASC, e.id DESC';   // default: soonest end date first
$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$base = "FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id LEFT JOIN hrm_designations g ON g.id = e.designation_id";
$total = (int)hr_val($conn, "SELECT COUNT(*) $base $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name, e.photo, e.status, e.probation_applicable, e.probation_start_date, e.probation_end_date, e.confirmation_status, e.confirmation_date, d.name AS dept_name, g.name AS desig_name
                        $base $ws ORDER BY $orderBy LIMIT $perPage OFFSET $off", $types, $params);
$cnt = [];
foreach (hr_prob_statuses() as $s) $cnt[$s] = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees e WHERE e.probation_applicable = 1 AND (" . hr_prob_status_sql($s) . ")");
$qsBase = array_filter(['q' => $q, 'dept' => $fdept ?: '', 'status' => $fstat, 'sort' => $sort, 'dir' => $sort !== '' ? $dir : ''], 'strlen');
$depts = hr_departments($conn, false);

hr_head('Probation', 'probation.php', 'Probation');
?>
<div class="pagehead"><h1>Probation <small class="muted">(<?= $total ?>)</small></h1><div class="acts noprint"><button class="btn alt" type="button" onclick="window.print()">Print</button></div></div>
<p class="hint" style="margin-bottom:12px">Probation is set on the employee (Employees &rarr; Edit, or from a verified Joining Form). Active &rarr; Performance / HR review &rarr; <b>Confirm</b>, <b>Extend</b> or <b>End employment</b>. "Due Soon" means the probation ends within <?= (int)HR_PROB_SOON_DAYS ?> days.</p>
<div class="stats noprint"><?php foreach (hr_prob_statuses() as $s): ?><a class="stat" href="probation.php?status=<?= rawurlencode($s) ?>"><small><?= e($s) ?></small><div><?= $cnt[$s] ?></div></a><?php endforeach; ?></div>

<form method="get" class="filters hr noprint"><input name="q" placeholder="Search employee ID, name or mobile" value="<?= e($q) ?>" aria-label="Search">
    <select name="status" aria-label="Status"><option value="">All statuses</option><?php foreach (hr_prob_statuses() as $s): ?><option<?= $fstat === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
    <select name="dept" aria-label="Department"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="probation.php">Reset filters</a></form>

<div class="card">
<?php if (!$rows): ?><div class="empty"><?= hr_icon('clock', 34) ?><br><?= $fstat !== '' || $q !== '' || $fdept ? 'No probation records match these filters.' : 'No employee has a probation period yet.' ?></div>
<?php else: ?>
<table class="rt"><thead><tr><?= p1_th('name', 'Employee') ?><?= p1_th('code', 'Employee ID', 'm-hide') ?><?= p1_th('dept', 'Department', 'm-hide') ?><?= p1_th('desig', 'Designation', 'm-hide') ?><?= p1_th('start', 'Start', 'm-hide') ?><?= p1_th('end', 'End') ?><th>Days Remaining</th><th>Status</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; $ps = hr_prob_status($r); $left = hr_prob_days_left($r); $isOpen = hr_prob_open($r); ?>
<tr><td data-label="Employee"><a href="employee_profile.php?id=<?= $id ?>"><?= p1_person($r['photo'] ? 'hr_file.php?t=photo&id=' . $id : '', $r['full_name']) ?></a></td>
    <td data-label="Employee ID" class="nowrap m-hide"><?= e($r['emp_code']) ?></td><td data-label="Department" class="m-hide"><?= e($r['dept_name'] ?: '-') ?></td><td data-label="Designation" class="m-hide"><?= e($r['desig_name'] ?: '-') ?></td>
    <td data-label="Start" class="nowrap m-hide"><?= e(hr_fmt_date($r['probation_start_date'])) ?></td><td data-label="End" class="nowrap"><?= e(hr_fmt_date($r['probation_end_date'])) ?></td>
    <td data-label="Days Remaining"><?= !$isOpen || $left === null ? '<span class="muted">-</span>' : ($left < 0 ? '<span class="pill bad">' . abs($left) . ' overdue</span>' : $left) ?></td>
    <td data-label="Status"><?= hr_pill($ps) ?><?= $r['confirmation_status'] === 'Extended' && $ps !== 'Extended' && $isOpen ? ' <small class="muted">(extended)</small>' : '' ?></td>
    <td class="act noprint"><div class="rowacts"><a class="btn sm" href="probation.php?emp=<?= $id ?>">Review</a>
        <?= hr_kebab([$isOpen && $canConfirm ? '<a href="probation.php?emp=' . $id . '#c_date">Confirm Employee</a>' : '', $isOpen && $canExtend ? '<a href="probation.php?emp=' . $id . '#x_end">Extend Probation</a>' : '',
                      $isOpen && $canManage ? '<a href="probation.php?emp=' . $id . '#e_reason">End Probation</a>' : '', $canManage ? '<a href="probation.php?emp=' . $id . '#r_rem">Add HR Remarks</a>' : '']) ?></div></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?></div>
<?= hr_pager($page, $pages, 'probation.php', $qsBase) ?>
<?php hr_foot();
