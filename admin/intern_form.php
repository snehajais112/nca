<?php
// HR > Add / Edit Intern (routes: /hr/interns/new -> intern_form.php   |   edit -> intern_form.php?id=N).  POST /interns and PUT /interns/:id.
require_once __DIR__ . '/_hr_p1_ui.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
hr_guard($id > 0 ? 'intern.edit' : 'intern.create');
$canStipend = hr_can('payroll.manage');
$existing = null;
if ($id > 0) {
    $existing = hr_intern_get($conn, $id);
    if (!$existing) { hr_flash('err', 'Intern not found.'); hr_redirect('interns.php'); }
    if (in_array($existing['status'], ['Completed', 'Terminated'], true)) { hr_flash('err', 'A ' . strtolower($existing['status']) . ' internship cannot be edited.'); hr_redirect('intern_view.php?id=' . $id); }
}
$f = $existing ?: hr_intern_blank();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $f = hr_intern_read_post($existing ?: hr_intern_blank(), $canStipend);
    [$errors, $newId] = hr_intern_save($conn, $existing, $f, $canStipend);
    if (!$errors) {
        $perr = hr_intern_set_photo($conn, $newId, $_FILES['photo'] ?? null);          // the intern is saved even if the photo is refused
        hr_flash($perr ? 'err' : 'ok', $perr ? 'Intern saved, but the photo was not uploaded: ' . $perr : ($existing ? 'Intern updated.' : 'Intern added.'));
        hr_redirect('intern_view.php?id=' . $newId);
    }
}
$depts = hr_departments($conn, true);
if ($existing && $existing['department_id'] && !in_array((int)$existing['department_id'], array_map('intval', array_column($depts, 'id')), true)) $depts = hr_departments($conn, false);
$dOpts = []; foreach ($depts as $d) $dOpts[] = [(string)$d['id'], $d['name']];
$mOpts = []; foreach (hr_employee_options($conn, true) as $m) if ((int)$m['id'] !== (int)($existing['employee_id'] ?? 0)) $mOpts[] = [(string)$m['id'], $m['full_name'] . ' (' . $m['emp_code'] . ')'];

hr_head($existing ? 'Edit Intern' : 'Add Intern', 'interns.php');
?>
<link rel="stylesheet" href="assets/hr-p1.css?v=1"><script src="assets/hr-p1.js?v=1" defer></script>
<div class="pagehead"><h1><?= $existing ? 'Edit Intern ' . e($existing['intern_code']) : 'Add Intern' ?></h1><div class="acts"><a class="btn alt" href="<?= $existing ? 'intern_view.php?id=' . $id : 'interns.php' ?>">&larr; Back</a></div></div>
<?= hr_errors_html($errors) ?>
<form method="post" enctype="multipart/form-data" class="pf" autocomplete="off"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<div class="panel"><h2>Intern details</h2><div class="g3">
<?php p1_field(true, 'full_name', 'Full Name', $f['full_name'], ['req' => 1, 'max' => 120]);
p1_field(true, 'email', 'Email', $f['email'], ['type' => 'email', 'max' => 150]);
p1_field(true, 'phone', 'Phone', $f['phone'], ['type' => 'tel', 'req' => 1, 'max' => 20, 'attr' => 'inputmode="tel" pattern="\+?[0-9 \-()]{10,18}" title="10-15 digits"']);
p1_field(true, 'college', 'College / Institution', $f['college'], ['max' => 150]);
p1_field(true, 'department_id', 'Department', $f['department_id'], ['sel' => $dOpts, 'req' => 1]);
p1_field(true, 'internship_role', 'Internship Role', $f['internship_role'], ['req' => 1, 'max' => 100, 'hint' => 'e.g. Web Development Intern']);
p1_field(true, 'mentor_id', 'Mentor', $f['mentor_id'], ['sel' => $mOpts, 'hint' => 'An active employee. The mentor becomes the reporting manager.']);
p1_field(true, 'work_mode', 'Work Mode', $f['work_mode'], ['sel' => $HR['work_modes'], 'noblank' => 1, 'req' => 1]);
if ($canStipend) p1_field(true, 'stipend', 'Stipend (monthly, Rs.)', $f['stipend'], ['type' => 'number', 'attr' => 'min="0" step="0.01"', 'hint' => '0 = unpaid internship']); ?>
</div></div>
<div class="panel"><h2>Internship period</h2><div class="g3">
<?php $lockEnd = $existing && !in_array($existing['status'], ['Applied', 'Selected', 'Offer Issued', 'Joining Pending'], true);
p1_field(true, 'start_date', 'Start Date', $f['start_date'], ['type' => 'date']);
p1_field(true, 'end_date', 'End Date', $f['end_date'], ['type' => 'date', 'ro' => $lockEnd, 'hint' => $lockEnd ? 'Use "Extend internship" on the profile to change the end date (the history is kept).' : 'Required once the intern is Selected.']);
p1_field(true, 'joining_date', 'Joining Date', $f['joining_date'], ['type' => 'date', 'hint' => 'Filled when the intern joins.', 'attr' => 'max="' . e(date('Y-m-d', strtotime('+1 year'))) . '"']); ?>
</div><p class="hint">Duration is calculated from the start and end dates.</p></div>
<div class="panel"><h2>Photo &amp; remarks</h2><div class="g2">
    <div><label for="photo">Profile Photo</label><input id="photo" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" data-maxmb="2"><div class="hint">JPG, PNG or WEBP, up to 2 MB.<?= $existing && $existing['photo'] ? ' Choosing a file replaces the current photo.' : '' ?></div></div>
    <?php p1_field(true, 'remarks', 'Remarks', $f['remarks'], ['type' => 'textarea', 'max' => 500]); ?></div></div>
<p><button class="btn" type="submit"><?= $existing ? 'Save changes' : 'Add intern' ?></button> <a class="btn alt" href="<?= $existing ? 'intern_view.php?id=' . $id : 'interns.php' ?>">Cancel</a></p>
</form>
<?php hr_foot();
