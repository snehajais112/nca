<?php
// HR > Designations (add / edit / activate-deactivate / delete when unused)
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.view');

$canWrite = hr_can('employee.edit');
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$form = ['id' => 0, 'name' => '', 'department_id' => '', 'description' => ''];
$depts = hr_departments($conn, false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (!$canWrite) { http_response_code(403); die('Permission denied.'); }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $form = ['id' => $id, 'name' => hr_in('name', 80), 'department_id' => hr_in('department_id', 10), 'description' => hr_in('description', 255)];
        $deptId = (int)$form['department_id'];
        if ($form['name'] === '') $errors[] = 'Designation name is required.';
        if ($deptId > 0 && !hr_val($conn, "SELECT id FROM hrm_departments WHERE id = ?", 'i', [$deptId])) $errors[] = 'Selected department does not exist.';
        if (!$errors) {
            $dup = hr_val($conn, "SELECT id FROM hrm_designations WHERE name = ? AND department_id <=> ? AND id <> ? LIMIT 1", 'sii', [$form['name'], $deptId ?: null, $id]);
            if ($dup) $errors[] = 'This designation already exists in the selected department.';
        }
        if (!$errors) {
            $desc = $form['description'] !== '' ? $form['description'] : null;
            $dept = $deptId ?: null;
            if ($id > 0) {
                if (hr_exec($conn, "UPDATE hrm_designations SET name = ?, department_id = ?, description = ? WHERE id = ?", 'sisi', [$form['name'], $dept, $desc, $id]) === false) $errors[] = 'Could not save the designation.';
                else { hr_log($conn, 'Designation Updated', $id, $form['name']); hr_flash('ok', 'Designation updated.'); hr_redirect('designations.php'); }
            } else {
                if (hr_exec($conn, "INSERT INTO hrm_designations (name, department_id, description) VALUES (?, ?, ?)", 'sis', [$form['name'], $dept, $desc]) === false) $errors[] = 'Could not save the designation.';
                else { hr_log($conn, 'Designation Created', (int)$GLOBALS['hr_insert_id'], $form['name']); hr_flash('ok', 'Designation added.'); hr_redirect('designations.php'); }
            }
        }
        $editId = $id;
    } elseif ($action === 'toggle' && $id > 0) {
        hr_exec($conn, "UPDATE hrm_designations SET is_active = 1 - is_active WHERE id = ?", 'i', [$id]);
        hr_log($conn, 'Designation Status Changed', $id);
        hr_flash('ok', 'Designation status changed.'); hr_redirect('designations.php');
    } elseif ($action === 'delete' && $id > 0) {
        $emp = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE designation_id = ?", 'i', [$id]);
        if ($emp > 0) hr_flash('err', "This designation is assigned to $emp employee(s). Deactivate it instead of deleting.");
        else {
            $name = (string)hr_val($conn, "SELECT name FROM hrm_designations WHERE id = ?", 'i', [$id]);
            hr_exec($conn, "DELETE FROM hrm_designations WHERE id = ?", 'i', [$id]);
            hr_log($conn, 'Designation Deleted', $id, $name);
            hr_flash('ok', 'Designation deleted.');
        }
        hr_redirect('designations.php');
    }
}

if ($editId > 0 && !$errors) {
    $r = hr_row($conn, "SELECT id, name, department_id, description FROM hrm_designations WHERE id = ?", 'i', [$editId]);
    if ($r) $form = ['id' => (int)$r['id'], 'name' => $r['name'], 'department_id' => (string)$r['department_id'], 'description' => (string)$r['description']];
    else $editId = 0;
}

// filters
$fq = hr_get('q', 80); $fd = (int)($_GET['dept'] ?? 0); $fs = hr_get('status', 10);
$where = []; $types = ''; $params = [];
if ($fq !== '') { $where[] = "(g.name LIKE ? OR g.description LIKE ?)"; $types .= 'ss'; $params[] = "%$fq%"; $params[] = "%$fq%"; }
if ($fd > 0)    { $where[] = "g.department_id = ?"; $types .= 'i'; $params[] = $fd; }
if ($fs === 'active' || $fs === 'inactive') { $where[] = "g.is_active = ?"; $types .= 'i'; $params[] = $fs === 'active' ? 1 : 0; }
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$rows = hr_rows($conn, "SELECT g.*, d.name AS dept_name, (SELECT COUNT(*) FROM hrm_employees e WHERE e.designation_id = g.id) AS emp_count
                         FROM hrm_designations g LEFT JOIN hrm_departments d ON d.id = g.department_id $ws ORDER BY g.name", $types, $params);

hr_head('Designations', 'designations.php');
?>
<div class="pagehead"><h1>Designations</h1></div>
<?= hr_errors_html($errors) ?>

<?php if ($canWrite): ?>
<div class="panel noprint">
    <h2><?= $form['id'] ? 'Edit Designation' : 'Add Designation' ?></h2>
    <form method="post" action="designations.php<?= $form['id'] ? '?edit=' . (int)$form['id'] : '' ?>" class="rowform">
        <?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <div><label class="req" for="g_name">Designation Name</label><input id="g_name" name="name" maxlength="80" required value="<?= e($form['name']) ?>"></div>
        <div><label for="g_dept">Department</label><select id="g_dept" name="department_id"><option value="">- Any / General -</option>
            <?php foreach ($depts as $d): if (!$d['is_active'] && (string)$d['id'] !== (string)$form['department_id']) continue; ?>
                <option value="<?= (int)$d['id'] ?>"<?= (string)$d['id'] === (string)$form['department_id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?></select></div>
        <div style="flex:2"><label for="g_desc">Description</label><input id="g_desc" name="description" maxlength="255" value="<?= e($form['description']) ?>"></div>
        <div style="flex:0 0 auto"><button class="btn" type="submit"><?= $form['id'] ? 'Update' : 'Add Designation' ?></button>
            <?php if ($form['id']): ?><a class="btn alt" href="designations.php">Cancel</a><?php endif; ?></div>
    </form>
</div>
<?php endif; ?>

<form method="get" class="filters noprint">
    <input name="q" placeholder="Search designation" value="<?= e($fq) ?>">
    <select name="dept"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fd === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <select name="status"><option value="">All status</option><option value="active"<?= $fs === 'active' ? ' selected' : '' ?>>Active</option><option value="inactive"<?= $fs === 'inactive' ? ' selected' : '' ?>>Inactive</option></select>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="designations.php">Reset</a>
</form>

<div class="card">
<?php if (!$rows): ?><div class="empty">No designations found.</div><?php else: ?>
<table class="rt"><thead><tr><th>Designation</th><th>Department</th><th>Description</th><th>Employees</th><th>Status</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr>
    <td data-label="Designation"><b><?= e($r['name']) ?></b></td>
    <td data-label="Department"><?= e($r['dept_name'] ?: 'General') ?></td>
    <td data-label="Description"><?= e($r['description'] ?: '-') ?></td>
    <td data-label="Employees"><?= (int)$r['emp_count'] ?></td>
    <td data-label="Status"><?= hr_pill($r['is_active'] ? 'Active' : 'Inactive') ?></td>
    <td class="act noprint"><?php if ($canWrite): ?><?= hr_kebab([
        '<a href="designations.php?edit=' . (int)$r['id'] . '">Edit</a>',
        hr_post_btn('designations.php', ['action' => 'toggle', 'id' => $r['id']], $r['is_active'] ? 'Deactivate' : 'Activate', '', $r['is_active'] ? 'Deactivate this designation?' : ''),
        hr_post_btn('designations.php', ['action' => 'delete', 'id' => $r['id']], 'Delete', 'dng', 'Delete this designation permanently?'),
    ]) ?><?php endif; ?></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
<?php hr_foot();
