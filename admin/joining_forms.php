<?php
// HR > Joining Forms (route: /hr/joining-forms). List, search, filters, sorting, pagination, delete.
// Create / edit / view / submit / verify / reject live in joining_form.php (/hr/joining-forms/new and /hr/joining-forms/:id).
require_once __DIR__ . '/_hr_p1_ui.php';
hr_guard('joining_form.view');
$GLOBALS['p1_self'] = 'joining_forms.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {                       // DELETE /joining-forms/:id
    csrf_or_die();
    if (($_POST['action'] ?? '') === 'delete' && hr_can('joining_form.delete')) {
        $err = hr_jf_delete($conn, (int)($_POST['id'] ?? 0));
        hr_flash($err ? 'err' : 'ok', $err ?: 'Joining form deleted.');
    } else hr_flash('err', 'Action not allowed.');
    hr_redirect('joining_forms.php');
}

$q = hr_get('q', 80); $fstat = hr_get('status', 14); $fdept = (int)($_GET['dept'] ?? 0); $from = hr_get('from', 10); $to = hr_get('to', 10); $fdocs = hr_get('docs', 8) === 'pending' ? 'pending' : '';
$where = []; $types = ''; $params = [];
if ($q !== '') { $where[] = "(f.form_no LIKE ? OR f.full_name LIKE ? OR f.mobile LIKE ? OR f.email LIKE ? OR e.emp_code LIKE ?)"; $types .= 'sssss'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; }
if ($fstat === 'pending') $where[] = "f.status IN ('Submitted', 'Under Review')";
elseif (in_array($fstat, $HR['jf_status'], true)) { $where[] = "f.status = ?"; $types .= 's'; $params[] = $fstat; } else $fstat = '';
if ($fdept > 0) { $where[] = "f.department_id = ?"; $types .= 'i'; $params[] = $fdept; }
if (hr_date_ok($from)) { $where[] = "f.joining_date >= ?"; $types .= 's'; $params[] = $from; } else $from = '';
if (hr_date_ok($to))   { $where[] = "f.joining_date <= ?"; $types .= 's'; $params[] = $to; } else $to = '';
if ($fdocs === 'pending') $where[] = "f.status IN ('Draft', 'Submitted', 'Under Review') AND (SELECT COUNT(*) FROM hrm_joining_form_documents d WHERE d.joining_form_id = f.id AND d.doc_key IN ('aadhaar','pan','photo','resume','education','bank_proof') AND d.status IN ('Verified', 'Not Applicable')) < 6";
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sortMap = ['no' => 'f.form_no', 'name' => 'f.full_name', 'dept' => 'd.name', 'joined' => 'f.joining_date', 'status' => 'f.status', 'created' => 'f.created_at'];
$sort = hr_get('sort', 10); if (!isset($sortMap[$sort])) $sort = '';
$dir = strtolower(hr_get('dir', 4)) === 'asc' ? 'asc' : 'desc';
$orderBy = $sort !== '' ? $sortMap[$sort] . ' ' . strtoupper($dir) . ', f.id DESC' : 'f.id DESC';
$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$from_sql = "FROM hrm_joining_forms f LEFT JOIN hrm_departments d ON d.id = f.department_id LEFT JOIN hrm_designations g ON g.id = f.designation_id LEFT JOIN hrm_employees e ON e.id = f.employee_id";
$total = (int)hr_val($conn, "SELECT COUNT(*) $from_sql $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT f.id, f.form_no, f.full_name, f.mobile, f.photo, f.status, f.joining_date, f.employee_id, f.submitted_at, d.name AS dept_name, g.name AS desig_name, e.emp_code
                        $from_sql $ws ORDER BY $orderBy LIMIT $perPage OFFSET $off", $types, $params);
$cnt = array_fill_keys($HR['jf_status'], 0);
foreach (hr_rows($conn, "SELECT status, COUNT(*) c FROM hrm_joining_forms GROUP BY status") as $r) $cnt[$r['status']] = (int)$r['c'];
$qsBase = array_filter(['q' => $q, 'status' => $fstat, 'dept' => $fdept ?: '', 'from' => $from, 'to' => $to, 'docs' => $fdocs, 'sort' => $sort, 'dir' => $sort !== '' ? $dir : ''], 'strlen');
$depts = hr_departments($conn, false);

hr_head('Joining Forms', 'joining_forms.php', 'Joining Forms');
?>
<div class="pagehead"><h1>Joining Forms <small class="muted">(<?= $total ?>)</small></h1>
    <div class="acts noprint"><?php if (hr_can('joining_form.create')): ?><a class="btn" href="joining_form.php?new=1">+ New Joining Form</a><?php endif; ?></div></div>
<p class="hint" style="margin-bottom:12px">Employee data-collection form used during onboarding: Offer Letter &rarr; <b>Joining Form</b> &rarr; HR Verification &rarr; Joining / Appointment Letter &rarr; Employee ID &rarr; Onboarding. Verifying a form updates the employee profile (no duplicate employees are created).</p>

<div class="stats noprint"><?php foreach ($HR['jf_status'] as $s): ?><a class="stat" href="joining_forms.php?status=<?= rawurlencode($s) ?>"><small><?= e($s) ?></small><div><?= $cnt[$s] ?></div></a><?php endforeach; ?></div>

<form method="get" class="filters hr noprint" style="align-items:flex-end">
    <input name="q" placeholder="Search form no, name, mobile, email or employee ID" value="<?= e($q) ?>" aria-label="Search">
    <select name="status" aria-label="Status"><option value="">All statuses</option><option value="pending"<?= $fstat === 'pending' ? ' selected' : '' ?>>Awaiting HR (Submitted + Under Review)</option><?php foreach ($HR['jf_status'] as $s): ?><option<?= $fstat === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
    <select name="dept" aria-label="Department"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <select name="docs" aria-label="Documents"><option value="">Any documents</option><option value="pending"<?= $fdocs === 'pending' ? ' selected' : '' ?>>Documents pending</option></select>
    <div><label for="from">Joining from</label><input id="from" type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label for="to">Joining to</label><input id="to" type="date" name="to" value="<?= e($to) ?>"></div>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="joining_forms.php">Reset filters</a>
</form>

<div class="card">
<?php if (!$rows): ?>
    <div class="empty"><?= hr_icon('file', 34) ?><br><?= $where ? 'No joining forms match these filters.' : 'No joining forms yet.' ?><?php if (hr_can('joining_form.create') && !$where): ?><br><br><a class="btn" href="joining_form.php?new=1">+ Create the first joining form</a><?php endif; ?></div>
<?php else: ?>
<table class="rt"><thead><tr><?= p1_th('no', 'Form No') ?><?= p1_th('name', 'Name') ?><?= p1_th('dept', 'Department', 'm-hide') ?><th class="m-hide">Designation</th><?= p1_th('joined', 'Joining Date', 'm-hide') ?><th class="m-hide">Employee</th><?= p1_th('status', 'Status') ?><th class="noprint">Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; ?>
<tr>
    <td data-label="Form No" class="nowrap"><b><?= e($r['form_no']) ?></b></td>
    <td data-label="Name"><a href="joining_form.php?id=<?= $id ?>"><?= p1_person($r['photo'] ? 'hr_file.php?t=jfphoto&id=' . $id : '', $r['full_name']) ?></a><small class="muted"><?= e($r['mobile']) ?></small></td>
    <td data-label="Department" class="m-hide"><?= e($r['dept_name'] ?: '-') ?></td><td data-label="Designation" class="m-hide"><?= e($r['desig_name'] ?: '-') ?></td>
    <td data-label="Joining Date" class="nowrap m-hide"><?= e(hr_fmt_date($r['joining_date'])) ?></td>
    <td data-label="Employee" class="m-hide"><?= $r['employee_id'] ? '<a href="employee_profile.php?id=' . (int)$r['employee_id'] . '"><u>' . e($r['emp_code']) . '</u></a>' : '<span class="muted">Not linked</span>' ?></td>
    <td data-label="Status"><?= hr_pill($r['status']) ?></td>
    <td class="act noprint"><div class="rowacts"><a class="btn alt sm" href="joining_form.php?id=<?= $id ?>">View</a>
        <?php if (hr_can('joining_form.edit') && hr_jf_editable($r['status'])): ?><a class="btn alt sm" href="joining_form.php?id=<?= $id ?>&amp;edit=1">Edit</a><?php endif; ?>
        <?php if (hr_can('joining_form.verify') && in_array($r['status'], ['Submitted', 'Under Review'], true)): ?><a class="btn sm" href="joining_form.php?id=<?= $id ?>#verify">Review</a><?php endif; ?>
        <?= hr_kebab([hr_can('joining_form.delete') && hr_jf_editable($r['status']) ? hr_post_btn('joining_forms.php', ['action' => 'delete', 'id' => $id], 'Delete', 'dng', 'Delete joining form ' . $r['form_no'] . '? This cannot be undone.') : '']) ?></div></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?></div>
<?= hr_pager($page, $pages, 'joining_forms.php', $qsBase) ?>
<?php hr_foot();
