<?php
// HR > Departments (add / edit / activate-deactivate / delete when unused)
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.view');

$canWrite = hr_can('employee.edit');
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$form = ['id' => 0, 'name' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (!$canWrite) { http_response_code(403); die('Permission denied.'); }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $form = ['id' => $id, 'name' => hr_in('name', 80), 'description' => hr_in('description', 255)];
        if ($form['name'] === '') $errors[] = 'Department name is required.';
        if (!$errors) {
            $dup = hr_val($conn, "SELECT id FROM hrm_departments WHERE name = ? AND id <> ? LIMIT 1", 'si', [$form['name'], $id]);
            if ($dup) $errors[] = 'A department with this name already exists.';
        }
        if (!$errors) {
            $desc = $form['description'] !== '' ? $form['description'] : null;
            if ($id > 0) {
                if (hr_exec($conn, "UPDATE hrm_departments SET name = ?, description = ? WHERE id = ?", 'ssi', [$form['name'], $desc, $id]) === false) { $errors[] = 'Could not save the department.'; }
                else { hr_log($conn, 'Department Updated', $id, $form['name']); hr_flash('ok', 'Department updated.'); hr_redirect('departments.php'); }
            } else {
                if (hr_exec($conn, "INSERT INTO hrm_departments (name, description) VALUES (?, ?)", 'ss', [$form['name'], $desc]) === false) { $errors[] = 'Could not save the department.'; }
                else { hr_log($conn, 'Department Created', (int)$GLOBALS['hr_insert_id'], $form['name']); hr_flash('ok', 'Department added.'); hr_redirect('departments.php'); }
            }
        }
        $editId = $id;
    } elseif ($action === 'toggle' && $id > 0) {
        hr_exec($conn, "UPDATE hrm_departments SET is_active = 1 - is_active WHERE id = ?", 'i', [$id]);
        hr_log($conn, 'Department Status Changed', $id);
        hr_flash('ok', 'Department status changed.'); hr_redirect('departments.php');
    } elseif ($action === 'delete' && $id > 0) {
        $emp = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE department_id = ?", 'i', [$id]);
        $des = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_designations WHERE department_id = ?", 'i', [$id]);
        if ($emp > 0 || $des > 0) {
            hr_flash('err', "This department is in use ($emp employee(s), $des designation(s)). Deactivate it instead of deleting.");
        } else {
            $name = (string)hr_val($conn, "SELECT name FROM hrm_departments WHERE id = ?", 'i', [$id]);
            hr_exec($conn, "DELETE FROM hrm_departments WHERE id = ?", 'i', [$id]);
            hr_log($conn, 'Department Deleted', $id, $name);
            hr_flash('ok', 'Department deleted.');
        }
        hr_redirect('departments.php');
    }
}

if ($editId > 0 && !$errors) {
    $r = hr_row($conn, "SELECT id, name, description FROM hrm_departments WHERE id = ?", 'i', [$editId]);
    if ($r) $form = ['id' => (int)$r['id'], 'name' => $r['name'], 'description' => (string)$r['description']];
    else $editId = 0;
}

$rows = hr_rows($conn, "SELECT d.*, (SELECT COUNT(*) FROM hrm_employees e WHERE e.department_id = d.id) AS emp_count,
                         (SELECT COUNT(*) FROM hrm_designations g WHERE g.department_id = d.id) AS des_count
                         FROM hrm_departments d ORDER BY d.name");

hr_head('Departments', 'departments.php');
?>
<div class="pagehead"><h1>Departments</h1></div>
<?= hr_errors_html($errors) ?>

<?php if ($canWrite): ?>
<div class="panel noprint">
    <h2><?= $form['id'] ? 'Edit Department' : 'Add Department' ?></h2>
    <form method="post" action="departments.php<?= $form['id'] ? '?edit=' . (int)$form['id'] : '' ?>" class="rowform">
        <?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <div><label class="req" for="d_name">Department Name</label><input id="d_name" name="name" maxlength="80" required value="<?= e($form['name']) ?>"></div>
        <div style="flex:2"><label for="d_desc">Description</label><input id="d_desc" name="description" maxlength="255" value="<?= e($form['description']) ?>"></div>
        <div style="flex:0 0 auto"><button class="btn" type="submit"><?= $form['id'] ? 'Update' : 'Add Department' ?></button>
            <?php if ($form['id']): ?><a class="btn alt" href="departments.php">Cancel</a><?php endif; ?></div>
    </form>
</div>
<?php endif; ?>

<div class="card">
<?php if (!$rows): ?><div class="empty">No departments yet. Add your first department above.</div><?php else: ?>
<table class="rt"><thead><tr><th>Department</th><th>Description</th><th>Employees</th><th>Designations</th><th>Status</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr>
    <td data-label="Department"><b><?= e($r['name']) ?></b></td>
    <td data-label="Description"><?= e($r['description'] ?: '-') ?></td>
    <td data-label="Employees"><?= (int)$r['emp_count'] ?></td>
    <td data-label="Designations"><?= (int)$r['des_count'] ?></td>
    <td data-label="Status"><?= hr_pill($r['is_active'] ? 'Active' : 'Inactive') ?></td>
    <td class="act noprint"><?php if ($canWrite): ?><?= hr_kebab([
        '<a href="departments.php?edit=' . (int)$r['id'] . '">Edit</a>',
        hr_post_btn('departments.php', ['action' => 'toggle', 'id' => $r['id']], $r['is_active'] ? 'Deactivate' : 'Activate', '', $r['is_active'] ? 'Deactivate this department? It will no longer be offered for new employees.' : ''),
        hr_post_btn('departments.php', ['action' => 'delete', 'id' => $r['id']], 'Delete', 'dng', 'Delete this department permanently?'),
    ]) ?><?php endif; ?></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
<?php hr_foot();
