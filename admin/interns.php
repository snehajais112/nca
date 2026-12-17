<?php
// HR > Interns (route: /hr/interns). List, search, filters (status / department / start-date range), sorting, pagination, delete.
// Add / edit: intern_form.php (/hr/interns/new). Profile + lifecycle actions: intern_view.php (/hr/interns/:id).
require_once __DIR__ . '/_hr_p1_ui.php';
hr_guard('intern.view');
$GLOBALS['p1_self'] = 'interns.php';
$seeStipend = hr_can('payroll.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                       // DELETE /interns/:id
    csrf_or_die();
    if (($_POST['action'] ?? '') === 'delete' && hr_can('intern.delete')) {
        $err = hr_intern_delete($conn, (int)($_POST['id'] ?? 0));
        hr_flash($err ? 'err' : 'ok', $err ?: 'Intern deleted.');
    } else hr_flash('err', 'Action not allowed.');
    hr_redirect('interns.php');
}

$q = hr_get('q', 80); $fstat = hr_get('status', 16); $fdept = (int)($_GET['dept'] ?? 0); $from = hr_get('from', 10); $to = hr_get('to', 10);
$where = []; $types = ''; $params = [];
if ($q !== '') { $where[] = "(i.intern_code LIKE ? OR i.full_name LIKE ? OR i.phone LIKE ? OR i.email LIKE ? OR i.internship_role LIKE ?)"; $types .= 'sssss'; for ($k = 0; $k < 5; $k++) $params[] = "%$q%"; }
if (in_array($fstat, $HR['intern_status'], true)) { $where[] = "i.status = ?"; $types .= 's'; $params[] = $fstat; } else $fstat = '';
if ($fdept > 0) { $where[] = "i.department_id = ?"; $types .= 'i'; $params[] = $fdept; }
if (hr_date_ok($from)) { $where[] = "i.start_date >= ?"; $types .= 's'; $params[] = $from; } else $from = '';
if (hr_date_ok($to))   { $where[] = "i.start_date <= ?"; $types .= 's'; $params[] = $to; } else $to = '';
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$sortMap = ['code' => 'i.intern_code', 'name' => 'i.full_name', 'dept' => 'd.name', 'role' => 'i.internship_role', 'start' => 'i.start_date', 'end' => 'i.end_date', 'status' => 'i.status'];
$sort = hr_get('sort', 10); if (!isset($sortMap[$sort])) $sort = '';
$dir = strtolower(hr_get('dir', 4)) === 'asc' ? 'asc' : 'desc';
$orderBy = $sort !== '' ? $sortMap[$sort] . ' ' . strtoupper($dir) . ', i.id DESC' : 'i.id DESC';
$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_interns i LEFT JOIN hrm_departments d ON d.id = i.department_id $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT i.id, i.intern_code, i.full_name, i.photo, i.phone, i.internship_role, i.start_date, i.end_date, i.stipend, i.status, d.name AS dept_name, m.full_name AS mentor_name
                        FROM hrm_interns i LEFT JOIN hrm_departments d ON d.id = i.department_id LEFT JOIN hrm_employees m ON m.id = i.mentor_id
                        $ws ORDER BY $orderBy LIMIT $perPage OFFSET $off", $types, $params);
$cnt = array_fill_keys($HR['intern_status'], 0);
foreach (hr_rows($conn, "SELECT status, COUNT(*) c FROM hrm_interns GROUP BY status") as $r) $cnt[$r['status']] = (int)$r['c'];
$qsBase = array_filter(['q' => $q, 'status' => $fstat, 'dept' => $fdept ?: '', 'from' => $from, 'to' => $to, 'sort' => $sort, 'dir' => $sort !== '' ? $dir : ''], 'strlen');
$depts = hr_departments($conn, false);

hr_head('Interns', 'interns.php', 'Interns');
?>
<div class="pagehead"><h1>Interns <small class="muted">(<?= $total ?>)</small></h1>
    <div class="acts noprint"><?php if (hr_can('intern.create')): ?><a class="btn" href="intern_form.php">+ Add Intern</a><?php endif; ?><button class="btn alt" type="button" onclick="window.print()">Print</button></div></div>

<div class="stats noprint"><?php foreach ($HR['intern_status'] as $s): ?><a class="stat" href="interns.php?status=<?= rawurlencode($s) ?>"><small><?= e($s) ?></small><div><?= $cnt[$s] ?></div></a><?php endforeach; ?></div>

<form method="get" class="filters hr noprint" style="align-items:flex-end">
    <input name="q" placeholder="Search intern ID, name, phone, email or role" value="<?= e($q) ?>" aria-label="Search">
    <select name="status" aria-label="Status"><option value="">All statuses</option><?php foreach ($HR['intern_status'] as $s): ?><option<?= $fstat === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
    <select name="dept" aria-label="Department"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <div><label for="from">Start from</label><input id="from" type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label for="to">Start to</label><input id="to" type="date" name="to" value="<?= e($to) ?>"></div>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="interns.php">Reset filters</a>
</form>

<div class="card">
<?php if (!$rows): ?>
    <div class="empty"><?= hr_icon('uplus', 34) ?><br><?= $where ? 'No interns match these filters.' : 'No interns added yet.' ?><?php if (hr_can('intern.create') && !$where): ?><br><br><a class="btn" href="intern_form.php">+ Add the first intern</a><?php endif; ?></div>
<?php else: ?>
<table class="rt"><thead><tr><?= p1_th('code', 'Intern ID') ?><?= p1_th('name', 'Name') ?><?= p1_th('dept', 'Department', 'm-hide') ?><?= p1_th('role', 'Role', 'm-hide') ?><th class="m-hide">Mentor</th><?= p1_th('start', 'Start', 'm-hide') ?><?= p1_th('end', 'End', 'm-hide') ?><th class="m-hide">Duration</th><?php if ($seeStipend): ?><th class="m-hide">Stipend</th><?php endif; ?><?= p1_th('status', 'Status') ?><th class="noprint">Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; $left = in_array($r['status'], ['Active', 'Extended'], true) ? hr_intern_days_left($r['end_date']) : null; ?>
<tr><td data-label="Intern ID" class="nowrap"><b><?= e($r['intern_code']) ?></b></td>
    <td data-label="Name"><a href="intern_view.php?id=<?= $id ?>"><?= p1_person($r['photo'] ? 'hr_file.php?t=ipphoto&id=' . $id : '', $r['full_name']) ?></a><small class="muted"><?= e($r['phone']) ?></small></td>
    <td data-label="Department" class="m-hide"><?= e($r['dept_name'] ?: '-') ?></td><td data-label="Role" class="m-hide"><?= e($r['internship_role']) ?></td><td data-label="Mentor" class="m-hide"><?= e($r['mentor_name'] ?: '-') ?></td>
    <td data-label="Start" class="nowrap m-hide"><?= e(hr_fmt_date($r['start_date'])) ?></td>
    <td data-label="End" class="nowrap m-hide"><?= e(hr_fmt_date($r['end_date'])) ?><?php if ($left !== null && $left <= 7): ?><br><small class="<?= $left < 0 ? 'pill bad' : 'pill warn' ?>"><?= $left < 0 ? abs($left) . ' day(s) over' : ($left === 0 ? 'ends today' : $left . ' day(s) left') ?></small><?php endif; ?></td>
    <td data-label="Duration" class="m-hide"><?= e(hr_intern_duration($r['start_date'], $r['end_date']) ?: '-') ?></td>
    <?php if ($seeStipend): ?><td data-label="Stipend" class="m-hide"><?= (float)$r['stipend'] > 0 ? hr_money($r['stipend']) : '<span class="muted">Unpaid</span>' ?></td><?php endif; ?>
    <td data-label="Status"><?= hr_pill($r['status']) ?></td>
    <td class="act noprint"><div class="rowacts"><a class="btn alt sm" href="intern_view.php?id=<?= $id ?>">View</a>
        <?php if (hr_can('intern.edit') && !in_array($r['status'], ['Completed', 'Terminated'], true)): ?><a class="btn alt sm" href="intern_form.php?id=<?= $id ?>">Edit</a><?php endif; ?>
        <?= hr_kebab([hr_can('intern.delete') && in_array($r['status'], ['Applied', 'Selected', 'Terminated'], true) ? hr_post_btn('interns.php', ['action' => 'delete', 'id' => $id], 'Delete', 'dng', 'Delete intern ' . $r['full_name'] . '? This cannot be undone.') : '']) ?></div></td></tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?></div>
<?= hr_pager($page, $pages, 'interns.php', $qsBase) ?>
<?php hr_foot();
