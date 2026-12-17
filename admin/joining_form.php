<?php
// HR > Joining Form (routes: /hr/joining-forms/new  -> joining_form.php?new=1   |   /hr/joining-forms/:id -> joining_form.php?id=N[&edit=1])
// POST actions (the project's page-controller equivalent of the REST calls):
//   save     = POST /joining-forms (create) and PUT /joining-forms/:id (update)     submit  = POST /joining-forms/:id/submit
//   verify   = POST /joining-forms/:id/verify                                       reject  = POST /joining-forms/:id/reject
//   delete   = DELETE /joining-forms/:id (joining_forms.php)
//   plus: upload_doc, remove_doc, doc_decide, start_review, complete
require_once __DIR__ . '/_hr_p1_ui.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
hr_guard($id > 0 ? 'joining_form.view' : 'joining_form.create');
$canEditPerm = hr_can('joining_form.edit'); $canVerify = hr_can('joining_form.verify'); $canDelete = hr_can('joining_form.delete');
$canSensEdit = hr_can_sensitive_edit(); $canSensView = hr_can_sensitive_view(); $canSalary = hr_can('payroll.manage');

$form = null;
if ($id > 0) { $form = hr_jf_get($conn, $id); if (!$form) { hr_flash('err', 'Joining form not found.'); hr_redirect('joining_forms.php'); } }
$errors = [];
$f = $form ?: hr_jf_blank();
$prefillEmp = null;
if (!$form && ($_SERVER['REQUEST_METHOD'] !== 'POST') && (int)($_GET['emp'] ?? 0) > 0) {            // start from an existing employee (e.g. created at the offer stage)
    $prefillEmp = hrl_employee($conn, (int)$_GET['emp']);
    if (!$prefillEmp) hr_flash('err', 'Employee not found.');
    elseif ($dup = hr_jf_by_employee($conn, (int)$prefillEmp['id'])) { hr_flash('err', 'This employee already has joining form ' . $dup['form_no'] . '.'); hr_redirect('joining_form.php?id=' . (int)$dup['id']); }
    else $f = hr_jf_from_employee($prefillEmp);
}

// ------------------------------------------------------------------ POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = (string)($_POST['action'] ?? '');
    $back = 'joining_form.php?id=' . $id;
    $editable = $form && hr_jf_editable($form['status']);

    if ($action === 'save') {
        if (!($form ? $canEditPerm : hr_can('joining_form.create'))) { p1_denied(); hr_redirect($form ? $back : 'joining_forms.php'); }
        if ($form && !$editable) { hr_flash('err', 'This form is ' . $form['status'] . ' and can no longer be edited.'); hr_redirect($back); }
        $f = hr_jf_read_post($form ?: hr_jf_blank(), $canSensEdit, $canSalary);
        [$errors, $newId] = hr_jf_save($conn, $form, $f, $canSensEdit, $canSalary);
        if (!$errors) { hr_flash('ok', $form ? 'Joining form saved.' : 'Joining form created. Upload the documents below, then submit it.'); hr_redirect('joining_form.php?id=' . $newId . '&edit=1'); }
    } elseif ($action === 'delete') {
        if (!$canDelete) { p1_denied(); hr_redirect($back); }
        $err = hr_jf_delete($conn, $id); hr_flash($err ? 'err' : 'ok', $err ?: 'Joining form deleted.'); hr_redirect($err ? $back : 'joining_forms.php');
    } elseif (!$form) {
        hr_flash('err', 'Save the joining form first.'); hr_redirect('joining_form.php?new=1');
    } elseif ($action === 'submit') {                                            // POST /joining-forms/:id/submit
        if (!$canEditPerm) { p1_denied(); hr_redirect($back); }
        $errors = hr_jf_submit($conn, $id);
        if (!$errors) { hr_flash('ok', 'Joining form submitted for HR verification.'); hr_redirect($back); }
        $form = hr_jf_get($conn, $id); $f = $form;
    } elseif ($action === 'upload_doc' || $action === 'remove_doc') {
        if (!$canEditPerm) { p1_denied(); hr_redirect($back); }
        if (!$editable) { hr_flash('err', 'Documents can only be changed while the form is Draft or Rejected.'); hr_redirect($back); }
        $key = (string)($_POST['doc_key'] ?? '');
        $err = $action === 'upload_doc' ? hr_jf_doc_upload($conn, $id, $key, $_FILES['file'] ?? null) : hr_jf_doc_remove($conn, $id, $key);
        hr_flash($err ? 'err' : 'ok', $err ?: ($action === 'upload_doc' ? 'Document uploaded.' : 'Document removed.')); hr_redirect($back . '&edit=1#docs');
    } elseif (in_array($action, ['start_review', 'verify', 'reject', 'doc_decide', 'complete'], true)) {
        if (!$canVerify) { p1_denied('Only authorised HR users can verify or reject joining forms.'); hr_redirect($back); }
        if ($action === 'start_review') { $err = hr_jf_start_review($conn, $id); hr_flash($err ? 'err' : 'ok', $err ?: 'Review started.'); }
        elseif ($action === 'complete') { $err = hr_jf_complete($conn, $id); hr_flash($err ? 'err' : 'ok', $err ?: 'Joining form marked as completed.'); }
        elseif ($action === 'reject') { $err = hr_jf_reject($conn, $id, hr_in('reason', 300)); hr_flash($err ? 'err' : 'ok', $err ?: 'Joining form rejected. The submitter can correct it and submit again.'); }
        elseif ($action === 'doc_decide') { $err = hr_jf_doc_decide($conn, $id, (string)($_POST['doc_key'] ?? ''), (string)($_POST['decision'] ?? ''), hr_in('remarks', 200)); hr_flash($err ? 'err' : 'ok', $err ?: 'Document updated.'); hr_redirect($back . '#verify'); }
        else {                                                                                         // POST /joining-forms/:id/verify
            [$ok, $msg] = hr_jf_verify($conn, $id, hr_in('hr_remarks', 500), ($_POST['ok_identity'] ?? '') === '1', ($_POST['ok_bank'] ?? '') === '1', ($_POST['ok_docs'] ?? '') === '1');
            hr_flash($ok ? 'ok' : 'err', $msg); if (!$ok) hr_redirect($back . '#verify');
        }
        hr_redirect($back);
    } else { hr_flash('err', 'Action not allowed.'); hr_redirect($back); }
}

// ------------------------------------------------------------------ view state
$status = $form['status'] ?? 'Draft';
$editable = (!$form) || hr_jf_editable($status);
$edit = $editable && ($form ? ($canEditPerm && (!empty($_GET['edit']) || $errors || ($_SERVER['REQUEST_METHOD'] === 'POST'))) : true);
$docs = $form ? hr_jf_docs($conn, $id) : [];
$depts = hr_departments($conn, false); $desigs = hr_designations($conn, false);
$mgrs = hr_employee_options($conn, true);
$free = $edit ? hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name FROM hrm_employees e WHERE (NOT EXISTS (SELECT 1 FROM hrm_joining_forms x WHERE x.employee_id = e.id) OR e.id = ?) AND NOT EXISTS (SELECT 1 FROM hrm_interns i WHERE i.employee_id = e.id)
                   AND e.status NOT IN ('Terminated', 'Inactive', 'Resigned') ORDER BY e.id DESC LIMIT 500", 'i', [(int)($f['employee_id'] ?: 0)]) : [];
$linked = !empty($f['employee_id']) ? hrl_employee($conn, (int)$f['employee_id']) : null;
$dOpts = []; foreach ($depts as $d) $dOpts[] = [(string)$d['id'], $d['name']];
$gOpts = []; foreach ($desigs as $d) $gOpts[] = [(string)$d['id'], $d['name'], $d['department_id'] !== null ? (string)$d['department_id'] : ''];
$mOpts = []; foreach ($mgrs as $m) $mOpts[] = [(string)$m['id'], $m['full_name'] . ' (' . $m['emp_code'] . ')'];
$restricted = '<span class="muted">Restricted</span>';
$g = $edit ? 'g3' : 'dl';

hr_head($form ? 'Joining Form ' . $form['form_no'] : 'New Joining Form', 'joining_forms.php', 'Joining Form ' . ($form['form_no'] ?? ''));
?>
<link rel="stylesheet" href="assets/hr-p1.css?v=1"><script src="assets/hr-p1.js?v=1" defer></script>
<div class="pagehead noprint"><h1><?= $form ? 'Joining Form ' . e($form['form_no']) . ' ' . hr_pill($status) : 'New Joining Form' ?></h1>
    <div class="acts"><a class="btn alt" href="joining_forms.php">&larr; All Joining Forms</a>
        <?php if ($form && !$edit && $canEditPerm && $editable): ?><a class="btn" href="joining_form.php?id=<?= $id ?>&amp;edit=1">Edit</a><?php endif; ?>
        <?php if ($form && $form['employee_id']): ?><a class="btn alt" href="employee_profile.php?id=<?= (int)$form['employee_id'] ?>&amp;tab=joining">Employee Profile</a><?php endif; ?>
        <?php if ($form): ?><button class="btn alt" type="button" onclick="window.print()">Print</button><?php endif; ?></div></div>
<?= hr_errors_html($errors) ?>

<?php if ($form): ?>
<ol class="onbsteps noprint"><?php $steps = ['Draft', 'Submitted', 'Under Review', 'Verified', 'Completed']; $si = $status === 'Rejected' ? 0 : array_search($status, $steps, true);
foreach ($steps as $i => $sn): ?><li class="<?= $i < $si ? 'done' : ($i === $si ? 'cur' : '') ?>"><?= e($sn) ?></li><?php endforeach; ?></ol>
<?php if ($status === 'Rejected'): ?><div class="flash err"><b>Rejected by <?= e($form['rejected_by']) ?></b> on <?= e(hr_fmt_date($form['rejected_at'])) ?>: <?= e($form['rejection_reason']) ?><br><small>Correct the form and submit it again.</small></div><?php endif; ?>
<?php if (!$edit && $editable && !$canEditPerm): ?><p class="hint">You can view this form but not edit it.</p><?php endif; ?>
<?php endif; ?>

<?php if (!$form && !$prefillEmp && hr_can('joining_form.create')): ?>
<div class="panel noprint"><h2>Start from an existing employee <small class="muted">(optional)</small></h2>
<form method="get" class="rowform"><input type="hidden" name="new" value="1">
    <div style="flex:2"><label for="emp_pick">Employee created at the offer stage</label><select id="emp_pick" name="emp"><option value="">- Select an employee to pre-fill and link -</option>
    <?php foreach (hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name FROM hrm_employees e WHERE NOT EXISTS (SELECT 1 FROM hrm_joining_forms x WHERE x.employee_id = e.id) AND NOT EXISTS (SELECT 1 FROM hrm_interns i WHERE i.employee_id = e.id) AND e.status IN ('Offer Pending', 'Joining Pending', 'Active', 'Probation') ORDER BY e.id DESC LIMIT 300") as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select></div>
    <div style="flex:0 0 auto"><button class="btn" type="submit">Load details</button></div></form>
<p class="hint">Linking the form to an existing employee means verification <b>updates that employee</b> instead of creating a new one. Leave it empty for a new candidate.</p></div>
<?php endif; ?>

<?php if ($edit): ?><form method="post" class="jf" autocomplete="off"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

<div class="panel"><h2>Linked employee</h2>
<?php if ($edit): ?>
    <div class="g2"><div><label for="f_employee_id">Existing employee</label><select id="f_employee_id" name="employee_id"><option value="">- None (new candidate) -</option>
        <?php foreach ($free as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$f['employee_id'] === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
        <div class="hint">One employee can have only one joining form. If an employee with the same email / mobile / PAN / Aadhaar already exists you must link the form to that employee.</div></div></div>
<?php else: ?><div class="dl"><div><small>Employee</small><span><?= $linked ? '<a href="employee_profile.php?id=' . (int)$linked['id'] . '"><u>' . e($linked['full_name']) . '</u></a> (' . e($linked['emp_code']) . ') ' . hr_pill($linked['status']) : '<span class="muted">Not linked yet &mdash; an employee record is created when HR verifies the form</span>' ?></span></div>
    <?php if ($linked): ?><div><small>Onboarding</small><span><?= hr_onb_pill(hr_onb_effective($linked)) ?></span></div><?php endif; ?></div><?php endif; ?></div>

<div class="panel"><h2>Personal information</h2><div class="<?= $g ?>">
<?php p1_field($edit, 'full_name', 'Full Name', $f['full_name'], ['req' => 1, 'max' => 120]);
p1_field($edit, 'parent_name', "Father's / Mother's Name", $f['parent_name'], ['max' => 120]);
p1_field($edit, 'dob', 'Date of Birth', $f['dob'], ['type' => 'date', 'attr' => 'max="' . e(date('Y-m-d', strtotime('-14 years'))) . '"', 'raw' => $f['dob'] ? e(hr_fmt_date($f['dob'])) : '<span class="muted">-</span>']);
p1_field($edit, 'gender', 'Gender', $f['gender'], ['sel' => $HR['genders']]);
p1_field($edit, 'mobile', 'Mobile Number', $f['mobile'], ['type' => 'tel', 'req' => 1, 'max' => 20, 'attr' => 'inputmode="tel" pattern="\+?[0-9 \-()]{10,18}" title="10-15 digits"']);
p1_field($edit, 'email', 'Email', $f['email'], ['type' => 'email', 'max' => 150]);
p1_field($edit, 'current_address', 'Current Address', $f['current_address'], ['max' => 300, 'cls' => 'full']);
p1_field($edit, 'permanent_address', 'Permanent Address', $f['permanent_address'], ['max' => 300, 'cls' => 'full']);
p1_field($edit, 'city', 'City', $f['city'], ['max' => 80]); p1_field($edit, 'state', 'State', $f['state'], ['max' => 80]);
p1_field($edit, 'pincode', 'PIN Code', $f['pincode'], ['max' => 6, 'attr' => 'inputmode="numeric" pattern="\d{6}" title="6 digits"']); ?>
</div></div>

<div class="panel"><h2>Emergency contact</h2><div class="<?= $g ?>">
<?php p1_field($edit, 'em_name', 'Contact Name', $f['em_name'], ['max' => 120]); p1_field($edit, 'em_relation', 'Relationship', $f['em_relation'], ['max' => 40]);
p1_field($edit, 'em_phone', 'Contact Number', $f['em_phone'], ['type' => 'tel', 'max' => 20, 'attr' => 'inputmode="tel" pattern="\+?[0-9 \-()]{10,18}"']);
p1_field($edit, 'em_address', 'Contact Address', $f['em_address'], ['max' => 300, 'cls' => 'full']); ?></div></div>

<?php $se = $edit && $canSensEdit; ?>
<div class="panel"><h2>Identity information <small class="muted">(<?= $canSensView ? 'masked unless you may edit sensitive data' : 'restricted' ?>)</small></h2>
<?php if (!$canSensView): ?><p class="muted">You do not have permission to view identity and bank details.</p><?php else: ?>
<?php if ($edit && !$canSensEdit): ?><p class="hint">You can see these details masked; editing them needs the sensitive-data permission.</p><?php endif; ?>
<div class="<?= $g ?>">
<?php p1_field($se, 'pan_no', 'PAN', $f['pan_no'], ['max' => 10, 'attr' => 'pattern="[A-Za-z]{5}[0-9]{4}[A-Za-z]" title="ABCDE1234F" style="text-transform:uppercase"', 'mask' => 3]);
p1_field($se, 'aadhaar_no', 'Aadhaar / Government ID', $f['aadhaar_no'], ['max' => 14, 'attr' => 'inputmode="numeric" pattern="[0-9 ]{12,14}" title="12 digits"', 'mask' => 4]);
p1_field($se, 'uan_no', 'UAN (other ID)', $f['uan_no'], ['max' => 20, 'attr' => 'inputmode="numeric"', 'mask' => 4]);
p1_field($se, 'esi_no', 'ESI Number (other ID)', $f['esi_no'], ['max' => 25, 'attr' => 'inputmode="numeric"', 'mask' => 4]); ?></div><?php endif; ?></div>

<div class="panel"><h2>Education</h2><div class="<?= $g ?>">
<?php p1_field($edit, 'edu_qualification', 'Highest Qualification', $f['edu_qualification'], ['max' => 80]); p1_field($edit, 'edu_university', 'University / Board', $f['edu_university'], ['max' => 150]);
p1_field($edit, 'edu_passing_year', 'Passing Year', $f['edu_passing_year'], ['max' => 4, 'attr' => 'inputmode="numeric" pattern="\d{4}" title="4-digit year"']);
p1_field($edit, 'edu_details', 'Qualification Details', $f['edu_details'], ['type' => 'textarea', 'max' => 500, 'cls' => 'full']); ?></div></div>

<div class="panel"><h2>Experience</h2><div class="<?= $g ?>">
<?php p1_field($edit, 'exp_type', 'Fresher / Experienced', $f['exp_type'], ['sel' => $HR['exp_types'], 'noblank' => 1, 'req' => 1]); ?>
<?php if ($edit || $f['exp_type'] === 'Experienced'):
    echo $edit ? '<div class="showif full" data-src="f_exp_type" data-val="Experienced"><div class="g3">' : '';
    p1_field($edit, 'prev_company', 'Previous Company', $f['prev_company'], ['max' => 150]); p1_field($edit, 'prev_designation', 'Previous Designation', $f['prev_designation'], ['max' => 100]);
    p1_field($edit, 'prev_experience', 'Previous Experience', $f['prev_experience'], ['max' => 60, 'hint' => 'e.g. 2 years 6 months']);
    if ($canSalary) p1_field($edit, 'prev_salary', 'Previous Salary (monthly, Rs.)', $f['prev_salary'], ['type' => 'number', 'attr' => 'min="0" step="0.01"', 'raw' => $f['prev_salary'] !== '' && $f['prev_salary'] !== null ? hr_money($f['prev_salary']) : '<span class="muted">-</span>']);
    echo $edit ? '</div></div>' : '';
endif; ?></div></div>

<div class="panel"><h2>Employment details</h2><div class="<?= $g ?>">
<?php p1_field($edit, 'joining_date', 'Joining Date', $f['joining_date'], ['type' => 'date', 'raw' => $f['joining_date'] ? e(hr_fmt_date($f['joining_date'])) : '<span class="muted">-</span>']);
p1_field($edit, 'department_id', 'Department', $f['department_id'], ['sel' => $dOpts, 'raw' => e((string)hr_val($conn, "SELECT name FROM hrm_departments WHERE id = ?", 'i', [(int)$f['department_id']]) ?: '') ?: '<span class="muted">-</span>']);
p1_field($edit, 'designation_id', 'Designation', $f['designation_id'], ['sel' => $gOpts, 'raw' => e((string)hr_val($conn, "SELECT name FROM hrm_designations WHERE id = ?", 'i', [(int)$f['designation_id']]) ?: '') ?: '<span class="muted">-</span>']);
p1_field($edit, 'reporting_manager_id', 'Reporting Manager', $f['reporting_manager_id'], ['sel' => $mOpts, 'raw' => e((string)hr_val($conn, "SELECT CONCAT(full_name, ' (', emp_code, ')') FROM hrm_employees WHERE id = ?", 'i', [(int)$f['reporting_manager_id']]) ?: '') ?: '<span class="muted">-</span>']);
p1_field($edit, 'employment_type', 'Employment Type', $f['employment_type'], ['sel' => $HR['emp_types'], 'noblank' => 1]);
p1_field($edit, 'employee_type', 'Employee Type', $f['employee_type'], ['sel' => array_values(array_diff($HR['employee_types'], ['Intern'])), 'noblank' => 1, 'hint' => 'Interns are managed under HR > Interns.']);
p1_field($edit, 'work_location', 'Work Location', $f['work_location'], ['max' => 100]); p1_field($edit, 'work_mode', 'Work Mode', $f['work_mode'], ['sel' => $HR['work_modes'], 'noblank' => 1]);
if ($edit): ?><div><label for="jf_probation">Probation Applicable</label><select id="jf_probation" name="probation_applicable"><option value="0"<?= !$f['probation_applicable'] ? ' selected' : '' ?>>No</option><option value="1"<?= $f['probation_applicable'] ? ' selected' : '' ?>>Yes</option></select></div>
    <div class="showif" data-src="jf_probation" data-val="1"><label for="f_probation_months">Probation Duration (months)</label><input id="f_probation_months" name="probation_months" type="number" min="1" max="24" value="<?= e($f['probation_months']) ?>"></div>
<?php else: p1_field(false, 'pa', 'Probation Applicable', '', ['raw' => $f['probation_applicable'] ? 'Yes &mdash; ' . (int)$f['probation_months'] . ' month(s)' : 'No']); endif;
p1_field($edit, 'notice_period_days', 'Notice Period (days)', $f['notice_period_days'], ['type' => 'number', 'attr' => 'min="0" max="365"']); ?></div></div>

<div class="panel"><h2>Bank details</h2>
<?php if (!$canSensView): ?><p class="muted">Restricted.</p><?php else: ?><div class="<?= $g ?>">
<?php p1_field($se, 'bank_holder', 'Account Holder Name', $f['bank_holder'], ['max' => 120]); p1_field($se, 'bank_name', 'Bank Name', $f['bank_name'], ['max' => 100]);
p1_field($se, 'bank_account', 'Account Number', $f['bank_account'], ['max' => 20, 'attr' => 'inputmode="numeric" pattern="\d{6,20}"', 'mask' => 4]);
p1_field($se, 'bank_ifsc', 'IFSC', $f['bank_ifsc'], ['max' => 11, 'attr' => 'pattern="[A-Za-z]{4}0[A-Za-z0-9]{6}" title="e.g. SBIN0001234" style="text-transform:uppercase"']);
p1_field($se, 'bank_branch', 'Branch', $f['bank_branch'], ['max' => 100]); ?></div><?php endif; ?></div>

<div class="panel"><h2>Declaration</h2>
<?php if ($edit): ?>
    <label class="chk"><input type="checkbox" name="declaration_accepted" value="1"<?= $f['declaration_accepted'] ? ' checked' : '' ?>> I declare that the information given in this form is true and correct to the best of my knowledge.</label>
    <label class="chk"><input type="checkbox" name="terms_accepted" value="1"<?= $f['terms_accepted'] ? ' checked' : '' ?>> I accept the terms and conditions of employment and the company policies.</label>
    <div class="g3" style="margin-top:10px"><?php p1_field(true, 'signature_name', 'Employee Signature (type full name)', $f['signature_name'], ['max' => 120]); p1_field(true, 'signature_date', 'Signature Date', $f['signature_date'], ['type' => 'date', 'attr' => 'max="' . e(date('Y-m-d')) . '"']); ?></div>
<?php else: ?><div class="dl"><div><small>Employee declaration</small><span><?= $f['declaration_accepted'] ? '&#10003; Accepted' : '<span class="muted">Not accepted</span>' ?></span></div>
    <div><small>Terms accepted</small><span><?= $f['terms_accepted'] ? '&#10003; Accepted' : '<span class="muted">Not accepted</span>' ?></span></div>
    <div><small>Employee signature</small><span><?= $f['signature_name'] ? '<i>' . e($f['signature_name']) . '</i>' . (!empty($f['signature_date']) ? ' &middot; ' . e(hr_fmt_date($f['signature_date'])) : '') : '<span class="muted">-</span>' ?><?= !empty($docs['signature']['file_path']) ? ' <a href="hr_file.php?t=jfdoc&amp;id=' . (int)$docs['signature']['id'] . '" target="_blank" rel="noopener"><u>signature image</u></a>' : '' ?></span></div></div>
<?php endif; ?>
<?php if ($form): ?><div class="dl" style="margin-top:12px"><div><small>HR verification</small><span><?= $form['verified_at'] ? '&#10003; ' . e($form['verified_by']) . ', ' . e(hr_fmt_date($form['verified_at'])) : '<span class="muted">Pending</span>' ?></span></div>
    <div><small>HR remarks</small><span><?= $form['hr_remarks'] ? nl2br(e($form['hr_remarks'])) : '<span class="muted">-</span>' ?></span></div></div><?php endif; ?></div>

<?php if ($edit): ?><p class="noprint"><button class="btn" type="submit"><?= $form ? 'Save changes' : 'Create joining form' ?></button> <a class="btn alt" href="<?= $form ? 'joining_form.php?id=' . $id : 'joining_forms.php' ?>">Cancel</a></p></form><?php endif; ?>

<?php if ($form): ?>
<div class="panel" id="docs"><h2>Document checklist</h2>
<?php if ($edit): ?><p class="hint noprint">Allowed: PDF, JPG, PNG, DOC, DOCX up to 5 MB (photograph / signature: JPG, PNG, WEBP up to 2 MB). Uploading replaces the previous file.</p><?php endif; ?>
<?php $canDecide = $canVerify && in_array($status, ['Submitted', 'Under Review'], true); $docDefs = hr_jf_doc_defs() + ['signature' => ['Signature image (optional)', false, null, true]]; ?>
<div class="card"><table class="rt"><thead><tr><th>Document</th><th>Status</th><th>File</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($docDefs as $k => $d): $r = $docs[$k] ?? null; $st = $r['status'] ?? 'Pending'; $req = $k !== 'signature' && hr_jf_doc_required($k, $f);
      $seeFile = $r && $r['file_path'] && (!$d[3] || $canSensView); ?>
<tr><td data-label="Document"><b><?= e($d[0]) ?></b> <small class="muted"><?= $req ? 'required' : 'optional' ?></small></td>
    <td data-label="Status"><?= hr_pill($st) ?><?= $r && $r['remarks'] ? '<br><small>' . e($r['remarks']) . '</small>' : '' ?></td>
    <td data-label="File"><?php if ($seeFile): ?><a href="hr_file.php?t=jfdoc&amp;id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><u><?= e($r['original_name']) ?></u></a><?php elseif ($r && $r['file_path']): ?><?= $restricted ?><?php else: ?><span class="muted">-</span><?php endif; ?></td>
    <td class="act noprint">
    <?php if ($edit): ?>
        <form method="post" enctype="multipart/form-data" class="rowform" style="gap:6px" data-nowait><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="upload_doc"><input type="hidden" name="doc_key" value="<?= e($k) ?>">
            <input type="file" name="file" required data-maxmb="<?= in_array($k, ['photo', 'signature'], true) ? 2 : 5 ?>" accept="<?= in_array($k, ['photo', 'signature'], true) ? '.jpg,.jpeg,.png,.webp' : '.pdf,.jpg,.jpeg,.png,.doc,.docx' ?>" aria-label="File for <?= e($d[0]) ?>" style="min-width:150px"><button class="btn alt sm" type="submit">Upload</button></form>
        <?php if ($r && $r['file_path']): ?><?= hr_post_btn('joining_form.php', ['id' => $id, 'action' => 'remove_doc', 'doc_key' => $k], 'Remove', 'btn alt sm', 'Remove this document?') ?><?php endif; ?>
    <?php elseif ($canDecide && $k !== 'signature'): ?>
        <form method="post" class="rowform" style="gap:6px" data-nowait><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="doc_decide"><input type="hidden" name="doc_key" value="<?= e($k) ?>">
            <input name="remarks" maxlength="200" placeholder="Remarks (needed to reject)" style="min-width:130px" aria-label="Remarks">
            <button class="btn sm green" type="submit" name="decision" value="Verified">Verify</button><button class="btn sm danger" type="submit" name="decision" value="Rejected">Reject</button>
            <?php if (!$req): ?><button class="btn alt sm" type="submit" name="decision" value="Not Applicable">N/A</button><?php endif; ?></form>
    <?php else: ?><span class="muted">-</span><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>

<?php if (!$edit && hr_jf_editable($status) && $canEditPerm): ?>
<div class="panel noprint"><h2>Submit for verification</h2><p class="hint">Submission checks that every required field, document, the declaration and the signature are present. After submission the form is locked until HR verifies or rejects it.</p>
    <?= hr_post_btn('joining_form.php', ['id' => $id, 'action' => 'submit'], 'Submit joining form', 'btn green', 'Submit this joining form for HR verification? You will not be able to edit it afterwards unless HR rejects it.') ?></div>
<?php endif; ?>

<?php if ($canVerify && in_array($status, ['Submitted', 'Under Review'], true)): ?>
<div class="panel noprint" id="verify"><h2>HR verification</h2>
    <p class="hint">Verify each document above first. Verifying updates the <b><?= $form['employee_id'] ? 'linked employee profile' : 'employee records (a new employee is created)' ?></b>, copies the verified documents to the employee's Documents tab and updates onboarding.</p>
    <?php if ($status === 'Submitted'): ?><?= hr_post_btn('joining_form.php', ['id' => $id, 'action' => 'start_review'], 'Start review', 'btn alt') ?><?php endif; ?>
    <form method="post" data-confirm="Verify this joining form and update the employee profile?" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="verify">
        <label class="chk"><input type="checkbox" name="ok_identity" value="1" required> Identity details (PAN / Aadhaar) checked against the documents</label>
        <label class="chk"><input type="checkbox" name="ok_bank" value="1" required> Bank details checked against the bank proof</label>
        <label class="chk"><input type="checkbox" name="ok_docs" value="1" required> Documents verified</label>
        <div style="margin:10px 0"><label for="hr_remarks">HR remarks</label><textarea id="hr_remarks" name="hr_remarks" rows="2" maxlength="500"></textarea></div>
        <button class="btn green" type="submit">Verify joining form</button></form>
    <form method="post" class="rowform" data-confirm="Reject this joining form? It goes back for correction." style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="reject">
        <div style="flex:2"><label for="rej" class="req">Rejection reason</label><input id="rej" name="reason" maxlength="300" required minlength="5"></div><div style="flex:0 0 auto"><button class="btn danger" type="submit">Reject</button></div></form></div>
<?php endif; ?>

<?php if ($canVerify && $status === 'Verified'): ?><div class="panel noprint"><h2>Completion</h2><p class="hint">The form is marked Completed automatically when onboarding is completed. You can also complete it now.</p>
    <?= hr_post_btn('joining_form.php', ['id' => $id, 'action' => 'complete'], 'Mark completed', 'btn', 'Mark this joining form as completed?') ?></div><?php endif; ?>

<?php $tl = hr_rows($conn, "SELECT actor, action, details, created_at FROM hrm_activity_logs WHERE module = 'Joining Form' AND entity_id = ? ORDER BY id DESC LIMIT 25", 'i', [$id]); ?>
<?php if ($tl): ?><div class="panel"><h2>History</h2><ul class="timeline"><?php foreach ($tl as $l): ?><li><b><?= e($l['action']) ?></b> <span class="muted">&middot; <?= e(date('d M Y, h:i A', strtotime($l['created_at']))) ?> &middot; <?= e($l['actor']) ?></span><?= $l['details'] ? '<br><small>' . e($l['details']) . '</small>' : '' ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($canDelete && hr_jf_editable($status)): ?><p class="noprint"><?= hr_post_btn('joining_form.php', ['id' => $id, 'action' => 'delete'], 'Delete this form', 'btn danger sm', 'Delete this joining form and its uploaded documents? This cannot be undone.') ?></p><?php endif; ?>
<?php endif; ?>
<?php hr_foot();
