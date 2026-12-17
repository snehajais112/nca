<?php
// HR > Employees: list, search, filters, sorting, pagination, activate/deactivate (validated + logged), delete.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('employee.view');

$keepKeys = ['q', 'dept', 'desig', 'type', 'status', 'from', 'to', 'sort', 'dir', 'page'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $emp = $id > 0 ? hr_row($conn, "SELECT id, emp_code, full_name, photo, status FROM hrm_employees WHERE id = ?", 'i', [$id]) : null;
    if (!$emp) { hr_flash('err', 'Employee not found.'); hr_redirect('employees.php'); }

    if (($action === 'deactivate' || $action === 'activate') && hr_can('employee.edit')) {
        $new = $action === 'activate' ? 'Active' : 'Inactive';
        $err = hr_change_status($conn, $id, $new, 'Changed from the employee list');
        if ($err) hr_flash('err', $err); else hr_flash('ok', $emp['full_name'] . ' is now ' . $new . '.');
    } elseif ($action === 'delete' && hr_can('employee.delete')) {
        $pay = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_payroll WHERE employee_id = ?", 'i', [$id]);
        $mgr = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE reporting_manager_id = ?", 'i', [$id]);
        $letters = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_documents WHERE employee_id = ?", 'i', [$id]);
        if ($pay > 0) {
            hr_flash('err', 'This employee has payroll history and cannot be deleted. Mark the employee Inactive / Resigned instead.');
        } elseif ($letters > 0) {
            hr_flash('err', 'This employee has HR letters on record (offer / joining / appointment) and cannot be deleted. Mark the employee Inactive / Resigned instead.');
        } else {
            $docs = hr_rows($conn, "SELECT file_path FROM hrm_employee_documents WHERE employee_id = ?", 'i', [$id]);
            $conn->begin_transaction();
            $okDel = hr_exec($conn, "UPDATE hrm_employees SET reporting_manager_id = NULL WHERE reporting_manager_id = ?", 'i', [$id]) !== false
                  && hr_exec($conn, "DELETE FROM hrm_attendance WHERE employee_id = ?", 'i', [$id]) !== false
                  && hr_exec($conn, "DELETE FROM hrm_leave_requests WHERE employee_id = ?", 'i', [$id]) !== false
                  && hr_exec($conn, "DELETE FROM hrm_employee_documents WHERE employee_id = ?", 'i', [$id]) !== false
                  && hr_exec($conn, "DELETE FROM hrm_employees WHERE id = ?", 'i', [$id]) !== false;
            if ($okDel) $conn->commit(); else $conn->rollback();
            if (!$okDel) {
                hr_flash('err', 'Could not delete this employee.');
            } else {
                foreach ($docs as $d) hr_delete_file($d['file_path']);
                if ($emp['photo']) hr_delete_file($emp['photo']);
                hr_log_emp($conn, 'Employee Deleted', $id, $emp['emp_code'] . ' ' . $emp['full_name'] . ' (ID is retired and will not be reused)');
                hr_flash('ok', 'Employee deleted' . ($mgr ? " ($mgr team member(s) now have no reporting manager)." : '.'));
            }
        }
    } else {
        hr_flash('err', 'Action not allowed.');
    }
    hr_redirect('employees.php?' . http_build_query(array_intersect_key($_GET, array_flip($keepKeys))));
}

// ---- filters
$q = hr_get('q', 80); $fdept = (int)($_GET['dept'] ?? 0); $fdes = (int)($_GET['desig'] ?? 0);
$ftype = hr_get('type', 20); $fstat = hr_get('status', 20); $from = hr_get('from', 10); $to = hr_get('to', 10);
$where = []; $types = ''; $params = [];
if ($q !== '') { $where[] = "(e.emp_code LIKE ? OR e.employee_code LIKE ? OR e.full_name LIKE ? OR e.mobile LIKE ? OR e.email LIKE ?)"; $types .= 'sssss'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; }
if ($fdept > 0) { $where[] = "e.department_id = ?"; $types .= 'i'; $params[] = $fdept; }
if ($fdes > 0)  { $where[] = "e.designation_id = ?"; $types .= 'i'; $params[] = $fdes; }
if (in_array($ftype, $HR['employee_types'], true)) { $where[] = "e.employee_type = ?"; $types .= 's'; $params[] = $ftype; } else $ftype = '';
if ($fstat === 'working') { $where[] = hr_working_sql('e'); }                                    // quick filter used by the dashboard
elseif (in_array($fstat, $HR['emp_status'], true)) { $where[] = "e.status = ?"; $types .= 's'; $params[] = $fstat; } else $fstat = '';
if (hr_date_ok($from)) { $where[] = "e.joining_date >= ?"; $types .= 's'; $params[] = $from; } else $from = '';
if (hr_date_ok($to))   { $where[] = "e.joining_date <= ?"; $types .= 's'; $params[] = $to; } else $to = '';
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ---- sorting (column names come from this whitelist only)
$sortMap = ['code' => 'e.emp_code', 'name' => 'e.full_name', 'type' => 'e.employee_type', 'dept' => 'd.name', 'desig' => 'g.name',
            'joined' => 'e.joining_date', 'manager' => 'm.full_name', 'status' => 'e.status'];
$sort = hr_get('sort', 10); if (!isset($sortMap[$sort])) $sort = '';
$dir = strtolower(hr_get('dir', 4)) === 'asc' ? 'asc' : 'desc';
$orderBy = $sort !== '' ? $sortMap[$sort] . ' ' . strtoupper($dir) . ', e.id DESC' : 'e.id DESC';

$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees e $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name, e.photo, e.mobile, e.joining_date, e.employee_type, e.status, e.reporting_manager_id,
                               d.name AS dept_name, g.name AS desig_name, m.full_name AS mgr_name
                        FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id LEFT JOIN hrm_designations g ON g.id = e.designation_id
                        LEFT JOIN hrm_employees m ON m.id = e.reporting_manager_id
                        $ws ORDER BY $orderBy LIMIT $perPage OFFSET $off", $types, $params);

$depts = hr_departments($conn, false); $desigs = hr_designations($conn, false);
$qsBase = array_filter(['q' => $q, 'dept' => $fdept ?: '', 'desig' => $fdes ?: '', 'type' => $ftype, 'status' => $fstat, 'from' => $from, 'to' => $to, 'sort' => $sort, 'dir' => $sort !== '' ? $dir : ''], 'strlen');
$qs = $qsBase + ($page > 1 ? ['page' => $page] : []);
$self = 'employees.php' . ($qs ? '?' . http_build_query($qs) : '');

function th_sort($key, $label, $cls = '') {
    global $sort, $dir, $qsBase;
    $next = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $sort === $key ? ($dir === 'asc' ? ' &#9650;' : ' &#9660;') : '';
    $u = 'employees.php?' . http_build_query(array_diff_key($qsBase, ['sort' => 1, 'dir' => 1]) + ['sort' => $key, 'dir' => $next]);
    return '<th' . ($cls ? ' class="' . $cls . '"' : '') . '><a class="th-sort" href="' . e($u) . '">' . e($label) . $arrow . '</a></th>';
}

hr_head('Employees', 'employees.php', 'Employee List');
?>
<div class="pagehead"><h1>Employees <small class="muted">(<?= $total ?>)</small></h1>
    <div class="acts noprint"><?php if (hr_can('employee.create')): ?><a class="btn" href="employee_form.php">+ Add Employee</a><?php endif; ?><button class="btn alt" type="button" onclick="window.print()">Print</button></div></div>

<form method="get" class="filters hr noprint" style="align-items:flex-end">
    <input name="q" placeholder="Search ID, name, phone or email" value="<?= e($q) ?>" aria-label="Search">
    <select name="dept" aria-label="Department"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <select name="desig" aria-label="Designation"><option value="0">All designations</option><?php foreach ($desigs as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdes === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <select name="type" aria-label="Employee type"><option value="">All employee types</option><?php foreach ($HR['employee_types'] as $t): ?><option<?= $ftype === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <select name="status" aria-label="Status"><option value="">All status</option><option value="working"<?= $fstat === 'working' ? ' selected' : '' ?>>Working (all active states)</option><?php foreach ($HR['emp_status'] as $t): ?><option<?= $fstat === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <div><label for="from">Joined from</label><input id="from" type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label for="to">Joined to</label><input id="to" type="date" name="to" value="<?= e($to) ?>"></div>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="employees.php">Reset filters</a>
</form>

<div class="card">
<?php if (!$rows): ?>
    <div class="empty"><?= $where ? 'No employees match these filters.' : 'No employees added yet.' ?><?php if (hr_can('employee.create') && !$where): ?><br><br><a class="btn" href="employee_form.php">+ Add the first employee</a><?php endif; ?></div>
<?php else: ?>
<table class="rt emp-list"><thead><tr><th>Photo</th><?= th_sort('code', 'Employee ID') ?><?= th_sort('name', 'Employee Name') ?><?= th_sort('type', 'Type', 'm-hide') ?><?= th_sort('dept', 'Department', 'm-hide') ?><?= th_sort('desig', 'Designation', 'm-hide') ?><?= th_sort('joined', 'Joining Date', 'm-hide') ?><?= th_sort('manager', 'Reporting Manager', 'm-hide') ?><?= th_sort('status', 'Status') ?><th class="noprint">Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; $st = $r['status']; ?>
<tr>
    <td data-label="" class="pcell"><?php if ($r['photo']): ?><img class="avatar" src="hr_file.php?t=photo&amp;id=<?= $id ?>" alt="" loading="lazy"><?php else: ?><span class="avatar"><?= e(hr_initials($r['full_name'])) ?></span><?php endif; ?></td>
    <td data-label="Employee ID" class="nowrap"><b><?= e($r['emp_code']) ?></b></td>
    <td data-label="Employee Name"><a href="employee_profile.php?id=<?= $id ?>"><b><?= e($r['full_name']) ?></b></a><small class="muted" style="display:block"><?= e($r['mobile']) ?></small></td>
    <td data-label="Type" class="m-hide"><?= e($r['employee_type'] ?: 'Employee') ?></td>
    <td data-label="Department" class="m-hide"><?= e($r['dept_name'] ?: '-') ?></td>
    <td data-label="Designation" class="m-hide"><?= e($r['desig_name'] ?: '-') ?></td>
    <td data-label="Joining Date" class="nowrap m-hide"><?= e(hr_fmt_date($r['joining_date'])) ?></td>
    <td data-label="Reporting Manager" class="m-hide"><?= $r['mgr_name'] ? '<a href="employee_profile.php?id=' . (int)$r['reporting_manager_id'] . '">' . e($r['mgr_name']) . '</a>' : '-' ?></td>
    <td data-label="Status"><?= hr_pill($st) ?></td>
    <td class="act noprint"><div class="rowacts"><a class="btn alt sm" href="employee_profile.php?id=<?= $id ?>">View</a>
        <?php if (hr_can('employee.edit')): ?><a class="btn alt sm" href="employee_form.php?id=<?= $id ?>">Edit</a><?php endif; ?>
        <?= hr_kebab([
            '<a href="attendance.php?mode=employee&amp;emp=' . $id . '">Attendance</a>',
            '<a href="leaves.php?emp_f=' . $id . '">Leave</a>',
            hr_can('payroll.manage') ? '<a href="payroll.php?emp=' . $id . '">Payroll</a>' : '',
            hr_can('documents.manage') ? '<a href="employee_documents.php?emp=' . $id . '">Documents</a>' : '',
            hr_can('hr.idcard.view') ? '<a href="hr_idcards.php?q=' . rawurlencode($r['emp_code']) . '">ID Card</a>' : '',
            hr_can('employee.edit') ? (in_array($st, ['Inactive', 'Resigned'], true)
                ? hr_post_btn($self, ['action' => 'activate', 'id' => $id], 'Activate', '', 'Re-activate ' . $r['full_name'] . '?')
                : ($st !== 'Terminated' ? hr_post_btn($self, ['action' => 'deactivate', 'id' => $id], 'Deactivate', '', 'Deactivate ' . $r['full_name'] . '? They will no longer appear in attendance and payroll generation.') : '')) : '',
            hr_can('employee.delete') ? hr_post_btn($self, ['action' => 'delete', 'id' => $id], 'Delete', 'dng', 'Permanently delete ' . $r['full_name'] . ' with their attendance, leave and documents? This cannot be undone.') : '',
        ], 'More') ?></div></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
<?= hr_pager($page, $pages, 'employees.php', $qsBase) ?>
<?php hr_foot();
