<?php
// HR > Letters & Documents: complete history of every offer / joining / appointment / other letter (all statuses stay visible).
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.documents.view');

$types = hrl_types();
$ftype = hr_get('type', 12); if (!isset($types[$ftype])) $ftype = '';
$fstat = hr_get('status', 12); if (!in_array($fstat, HRL_STATUSES, true)) $fstat = '';
$femp  = (int)($_GET['emp'] ?? 0);
$q     = hr_get('q', 60);
$from  = hr_date_ok(hr_get('from', 10)) ? hr_get('from', 10) : '';
$to    = hr_date_ok(hr_get('to', 10)) ? hr_get('to', 10) : '';

$where = []; $ty = ''; $pa = [];
if ($ftype !== '') { $where[] = 'x.doc_type = ?'; $ty .= 's'; $pa[] = $ftype; }
if ($fstat !== '') { $where[] = 'x.status = ?'; $ty .= 's'; $pa[] = $fstat; }
if ($femp > 0)     { $where[] = 'x.employee_id = ?'; $ty .= 'i'; $pa[] = $femp; }
if ($from !== '')  { $where[] = 'x.issue_date >= ?'; $ty .= 's'; $pa[] = $from; }
if ($to !== '')    { $where[] = 'x.issue_date <= ?'; $ty .= 's'; $pa[] = $to; }
if ($q !== '')     { $where[] = '(x.document_number LIKE ? OR e.full_name LIKE ? OR e.emp_code LIKE ?)'; $ty .= 'sss'; for ($i = 0; $i < 3; $i++) $pa[] = "%$q%"; }
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_documents x JOIN hrm_employees e ON e.id = x.employee_id $ws", $ty, $pa);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT x.*, e.full_name, e.emp_code FROM hrm_documents x JOIN hrm_employees e ON e.id = x.employee_id $ws ORDER BY x.id DESC LIMIT $perPage OFFSET $off", $ty, $pa);
$qs = array_filter(['type' => $ftype, 'status' => $fstat, 'emp' => $femp ?: '', 'q' => $q, 'from' => $from, 'to' => $to], 'strlen');

$cnt = ['Draft' => 0, 'Generated' => 0, 'Issued' => 0, 'Cancelled' => 0];
foreach (hr_rows($conn, "SELECT status, COUNT(*) c FROM hrm_documents" . ($ftype !== '' ? " WHERE doc_type = ?" : "") . " GROUP BY status", $ftype !== '' ? 's' : '', $ftype !== '' ? [$ftype] : []) as $r) $cnt[$r['status']] = (int)$r['c'];
$emps = hr_employee_options($conn, false);
$canCreate = hr_can('hr.documents.create'); $canDl = hr_can('hr.documents.download'); $canCancel = hr_can('hr.documents.cancel');

$title = $ftype !== '' ? $types[$ftype]['plural'] : 'Letters & Documents';
$active = $ftype !== '' ? 'letters.php?type=' . $ftype : 'letters.php';
hr_head($title, $active, $title);
?>
<div class="hrtabs noprint"><a href="letters.php"<?= $ftype === '' ? ' class="on"' : '' ?>>All</a><?php foreach (hr_letter_types() as $k => $lb): ?><a href="letters.php?type=<?= e($k) ?>"<?= $ftype === $k ? ' class="on"' : '' ?>><?= e($lb) ?></a><?php endforeach; ?></div>
<div class="pagehead"><h1><?= e($title) ?> <small class="muted">(<?= $total ?>)</small></h1>
    <div class="acts noprint">
    <?php if ($canCreate): foreach ($types as $k => $t): if ($ftype !== '' && $ftype !== $k) continue; ?>
        <a class="btn<?= $ftype === '' ? ' alt' : '' ?>" href="letter_form.php?type=<?= e($k) ?>"><?= hr_icon('plus', 15) ?> New <?= e($t['label']) ?></a>
    <?php endforeach; endif; ?></div></div>

<div class="stats noprint">
    <div class="stat c3"><small>Draft</small><div><?= $cnt['Draft'] ?></div></div>
    <div class="stat c4"><small>Generated (not issued)</small><div><?= $cnt['Generated'] ?></div></div>
    <div class="stat c2"><small>Issued</small><div><?= $cnt['Issued'] ?></div></div>
    <div class="stat c5"><small>Cancelled</small><div><?= $cnt['Cancelled'] ?></div></div>
</div>

<form method="get" class="filters hr noprint">
    <select name="type" aria-label="Type"><option value="">All types</option><?php foreach ($types as $k => $t): ?><option value="<?= e($k) ?>"<?= $ftype === $k ? ' selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select>
    <select name="status" aria-label="Status"><option value="">All statuses</option><?php foreach (HRL_STATUSES as $s): ?><option<?= $fstat === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
    <select name="emp" aria-label="Employee"><option value="0">All employees</option><?php foreach ($emps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $femp === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
    <input type="date" name="from" value="<?= e($from) ?>" aria-label="From date" title="Issue date from" style="flex:0 0 auto"><input type="date" name="to" value="<?= e($to) ?>" aria-label="To date" title="Issue date to" style="flex:0 0 auto">
    <input name="q" placeholder="Search number, employee, ID" value="<?= e($q) ?>"><button class="btn" type="submit">Filter</button><a class="btn alt" href="letters.php">Reset</a></form>

<div class="card"><?php if (!$rows): ?><div class="empty"><?= hr_icon('file', 36) ?><br><?= $where ? 'No letters match these filters.' : 'No letters have been created yet.' ?></div><?php else: ?>
<table class="rt"><thead><tr><th>Document Number</th><th>Document Type</th><th>Employee</th><th>Employee ID</th><th>Issue Date</th><th>Status</th><th>Created By</th><th>Created Date</th><th class="noprint">Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; $isDraft = $r['status'] === 'Draft';
    $menu = [];
    if ($canDl && !$isDraft) { $menu[] = '<a href="letter_print.php?id=' . $id . '&amp;dl=1" target="_blank" rel="noopener">Download PDF</a>'; $menu[] = '<a href="letter_print.php?id=' . $id . '&amp;print=1" target="_blank" rel="noopener">Print</a>'; }
    if ($canCancel && in_array($r['status'], ['Generated', 'Issued'], true)) $menu[] = '<a href="letter_view.php?id=' . $id . '#cancel">Cancel&hellip;</a>'; ?>
<tr>
    <td data-label="Document Number"><?= $r['document_number'] ? '<b>' . e($r['document_number']) . '</b>' : '<span class="muted">Draft (no number yet)</span>' ?></td>
    <td data-label="Document Type"><?= e($types[$r['doc_type']]['label'] ?? $r['doc_type']) ?></td>
    <td data-label="Employee"><a href="employee_profile.php?id=<?= (int)$r['employee_id'] ?>&amp;tab=letters"><u><?= e($r['full_name']) ?></u></a></td>
    <td data-label="Employee ID"><?= e($r['emp_code']) ?></td>
    <td data-label="Issue Date" class="nowrap"><?= e(date('d-m-Y', strtotime($r['issue_date']))) ?></td>
    <td data-label="Status"><?= hr_pill($r['status']) ?></td>
    <td data-label="Created By"><?= e($r['created_by']) ?></td>
    <td data-label="Created Date" class="nowrap"><?= e(date('d-m-Y', strtotime($r['created_at']))) ?></td>
    <td class="act noprint"><div class="rowacts"><a class="btn alt sm" href="letter_view.php?id=<?= $id ?>">View</a> <a class="btn alt sm" href="letter_print.php?id=<?= $id ?>" target="_blank" rel="noopener">Preview</a><?= hr_kebab($menu, 'More') ?></div></td>
</tr>
<?php endforeach; ?></tbody></table><?php endif; ?></div>
<?= hr_pager($page, $pages, 'letters.php', $qs) ?>
<?php hr_foot();
