<?php
// HR > Employee Documents: secure upload, view / download (via hr_file.php), delete.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('documents.manage');

$errors = [];
$empSel = (int)($_GET['emp'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'upload') {
        $eid = (int)($_POST['employee_id'] ?? 0); $type = hr_in('doc_type', 30); $title = hr_in('title', 120);
        $emp = $eid ? hr_row($conn, "SELECT id, emp_code, full_name FROM hrm_employees WHERE id = ?", 'i', [$eid]) : null;
        if (!$emp) $errors[] = 'Select an employee.';
        if (!in_array($type, $HR['doc_types'], true)) $errors[] = 'Select a document type.';
        $up = hr_store_upload($_FILES['document'] ?? null, 'doc');
        if ($up === null) $errors[] = 'Choose a file to upload.';
        elseif (isset($up['error'])) $errors[] = $up['error'];
        if (!$errors) {
            $ok = hr_exec($conn, "INSERT INTO hrm_employee_documents (employee_id, doc_type, title, file_path, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?, ?)",
                          'isssssi', [$eid, $type, $title !== '' ? $title : null, $up['path'], $up['orig'], $up['mime'], $up['size']]) !== false;
            if ($ok) { hr_log($conn, 'Document Uploaded', (int)$GLOBALS['hr_insert_id'], $emp['emp_code'] . ' - ' . $type, $eid); hr_flash('ok', 'Document uploaded.'); hr_redirect('employee_documents.php?emp=' . $eid); }
            hr_delete_file($up['path']);
            $errors[] = 'Could not save the document record.';
        } elseif (is_array($up) && isset($up['path'])) hr_delete_file($up['path']);
        $empSel = $eid;
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $d = hr_row($conn, "SELECT d.*, e.emp_code FROM hrm_employee_documents d JOIN hrm_employees e ON e.id = d.employee_id WHERE d.id = ?", 'i', [$id]);
        if ($d) {
            if (hr_exec($conn, "DELETE FROM hrm_employee_documents WHERE id = ?", 'i', [$id]) !== false) {
                hr_delete_file($d['file_path']);
                hr_log($conn, 'Document Deleted', $id, $d['emp_code'] . ' - ' . $d['doc_type'], (int)$d['employee_id']);
                hr_flash('ok', 'Document deleted.');
            } else hr_flash('err', 'Could not delete the document.');
            hr_redirect('employee_documents.php?emp=' . (int)$d['employee_id']);
        }
        hr_redirect('employee_documents.php');
    }
}

$ftype = hr_get('type', 30); $q = hr_get('q', 60);
$where = []; $types = ''; $params = [];
if ($empSel > 0 && empty($_GET['all'])) { $where[] = 'd.employee_id = ?'; $types .= 'i'; $params[] = $empSel; }
if (in_array($ftype, $HR['doc_types'], true)) { $where[] = 'd.doc_type = ?'; $types .= 's'; $params[] = $ftype; } else $ftype = '';
if ($q !== '') { $where[] = '(d.title LIKE ? OR d.original_name LIKE ? OR e.full_name LIKE ? OR e.emp_code LIKE ?)'; $types .= 'ssss'; for ($i = 0; $i < 4; $i++) $params[] = "%$q%"; }
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employee_documents d JOIN hrm_employees e ON e.id = d.employee_id $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT d.*, e.full_name, e.emp_code FROM hrm_employee_documents d JOIN hrm_employees e ON e.id = d.employee_id $ws ORDER BY d.id DESC LIMIT $perPage OFFSET $off", $types, $params);
$qs = array_filter(['emp' => $empSel ?: '', 'type' => $ftype, 'q' => $q], 'strlen');
$emps = hr_employee_options($conn, false);

function fsize($b) { return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'; }

hr_head('Employee Documents', 'employee_documents.php');
?>
<div class="pagehead"><h1>Employee Documents <small class="muted">(<?= $total ?>)</small></h1></div>
<?= hr_errors_html($errors) ?>

<div class="panel noprint"><h2>Upload Document</h2>
    <form method="post" enctype="multipart/form-data"><?= hr_csrf_field() ?><input type="hidden" name="action" value="upload">
    <div class="g3">
        <div><label class="req" for="u_emp">Employee</label><select id="u_emp" name="employee_id" required><option value="">- Select -</option>
            <?php foreach ($emps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $empSel === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label class="req" for="u_type">Document Type</label><select id="u_type" name="doc_type" required><option value="">- Select -</option><?php foreach ($HR['doc_types'] as $t): ?><option><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div><label for="u_title">Title / Note</label><input id="u_title" name="title" maxlength="120"></div>
        <div class="full"><label class="req" for="u_file">File</label><input id="u_file" type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"><div class="hint">PDF, JPG, PNG, DOC or DOCX &mdash; max 5 MB. Files are stored privately and only open for logged-in admins.</div></div>
    </div><p style="margin-top:12px"><button class="btn" type="submit">Upload</button></p></form></div>

<form method="get" class="filters hr noprint">
    <select name="emp"><option value="0">All employees</option><?php foreach ($emps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $empSel === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
    <select name="type"><option value="">All types</option><?php foreach ($HR['doc_types'] as $t): ?><option<?= $ftype === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <input name="q" placeholder="Search file, title, employee" value="<?= e($q) ?>"><button class="btn" type="submit">Filter</button><a class="btn alt" href="employee_documents.php">Reset</a></form>

<div class="card"><?php if (!$rows): ?><div class="empty"><?= $where ? 'No documents match these filters.' : 'No documents uploaded yet.' ?></div><?php else: ?>
<table class="rt"><thead><tr><th>Employee</th><th>Type</th><th>Title</th><th>File</th><th>Size</th><th>Uploaded</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; $inline = preg_match('/\.(pdf|jpg|png)$/', $r['file_path']); ?>
<tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td><td data-label="Type"><?= e($r['doc_type']) ?></td><td data-label="Title"><?= e($r['title'] ?: '-') ?></td>
    <td data-label="File"><?= e($r['original_name']) ?></td><td data-label="Size" class="nowrap"><?= e(fsize((int)$r['file_size'])) ?></td><td data-label="Uploaded" class="nowrap"><?= e(hr_fmt_date($r['uploaded_at'])) ?></td>
    <td class="act noprint"><?= hr_kebab([
        $inline ? '<a href="hr_file.php?t=doc&amp;id=' . $id . '" target="_blank" rel="noopener">View</a>' : '',
        '<a href="hr_file.php?t=doc&amp;id=' . $id . '&amp;dl=1">Download</a>',
        hr_post_btn('employee_documents.php', ['action' => 'delete', 'id' => $id], 'Delete', 'dng', 'Delete this document permanently?'),
    ]) ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?></div>
<?= hr_pager($page, $pages, 'employee_documents.php', $qs) ?>
<?php hr_foot();
