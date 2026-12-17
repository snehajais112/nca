<?php
// HR > Letters: create (or edit a DRAFT of) an offer / joining / appointment / other letter.
//   letter_form.php?type=offer            choose the employee (+ template) - the employee's details load automatically
//   letter_form.php?type=offer&emp=ID     the form, pre-filled from the employee record
//   letter_form.php?id=N                  edit a draft (issued / generated / cancelled letters can never be edited)
require_once __DIR__ . '/_hr_ui.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
hr_guard($id > 0 ? 'hr.documents.edit' : 'hr.documents.create');

$existing = null;
if ($id > 0) {
    $existing = hrl_doc($conn, $id);
    if (!$existing) { hr_flash('err', 'Document not found.'); hr_redirect('letters.php'); }
    if ($existing['status'] !== 'Draft') { hr_flash('err', 'Only drafts can be edited. This letter is ' . $existing['status'] . '.'); hr_redirect('letter_view.php?id=' . $id); }
    $type = $existing['doc_type']; $empId = (int)$existing['employee_id']; $tplId = (int)$existing['template_id'];
} else {
    $type = $_GET['type'] ?? $_POST['type'] ?? 'offer';
    if (!hrl_type_ok($type)) $type = 'offer';
    $empId = (int)($_GET['emp'] ?? $_POST['employee_id'] ?? 0);
    $tplId = (int)($_GET['tpl'] ?? $_POST['template_id'] ?? 0);
}
$T = hrl_types()[$type];
$emp = $empId > 0 ? hrl_employee($conn, $empId) : null;
$tpl = null;
if ($tplId > 0) { $tpl = hrl_template($conn, $tplId); if (!$tpl || $tpl['doc_type'] !== $type || (!$existing && !(int)$tpl['is_active'])) $tpl = null; }
if (!$tpl && !$existing) $tpl = hrl_default_template($conn, $type);
if ($existing && !$tpl) $tpl = ['id' => $existing['template_id'], 'title' => $existing['data']['title'] ?? $T['title'], 'subject' => '', 'body' => $existing['data']['body'] ?? '', 'terms' => '', 'responsibilities' => ''];

$errors = [];
$f = []; $terms = ''; $resp = ''; $body = ''; $issue = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (!$emp) $errors[] = 'Select an employee.';
    elseif (!$tpl) $errors[] = 'No active template exists for this letter type. Ask an administrator to add one in Templates.';
    else {
        [$errors, $f, $terms, $resp, $body, $issue] = hrl_read_post($conn, $type, $emp, $tpl, $existing);
        if ($m = hrl_check_employee($conn, $type, $emp)) $errors[] = $m;
        if ($m = hrl_duplicate_check($conn, $type, $empId, $id)) $errors[] = $m;
        if (!$errors) {
            $json = hrl_data_json($type, $f, $terms, $resp, $body, $tpl);
            $subject = mb_substr($f['subject'], 0, 190);
            if ($existing) {
                $r = hr_exec($conn, "UPDATE hrm_documents SET title = ?, issue_date = ?, data_json = ? WHERE id = ? AND status = 'Draft'", 'sssi', [$subject, $issue, $json, $id]);
                if ($r === false) $errors[] = 'Could not save the draft. Please try again.';
                else { hrl_log_doc($conn, $T['label'] . ' Updated', $existing); hr_flash('ok', 'Draft saved.'); hr_redirect('letter_view.php?id=' . $id); }
            } else {
                $r = hr_exec($conn, "INSERT INTO hrm_documents (employee_id, doc_type, title, issue_date, status, template_id, template_version, data_json, created_by) VALUES (?, ?, ?, ?, 'Draft', ?, ?, ?, ?)",
                             'isssiiss', [$empId, $type, $subject, $issue, (int)$tpl['id'], (int)($tpl['version'] ?? 1), $json, hr_actor()]);
                if ($r === false) $errors[] = 'Could not save the draft. Please try again.';
                else {
                    $newId = (int)$GLOBALS['hr_insert_id'];
                    hrl_log_doc($conn, $T['label'] . ' Created', ['id' => $newId, 'doc_type' => $type, 'document_number' => '', 'emp_code' => $emp['emp_code'], 'full_name' => $emp['full_name'], 'employee_id' => $empId]);
                    hr_flash('ok', 'Draft saved. Review the preview below, then generate the letter.');
                    hr_redirect('letter_view.php?id=' . $newId);
                }
            }
        }
    }
} elseif ($emp && $tpl) {
    if ($existing) {
        $f = $existing['data']['fields']; $terms = (string)($existing['data']['terms'] ?? ''); $resp = (string)($existing['data']['responsibilities'] ?? '');
        $body = (string)($existing['data']['body'] ?? ''); $issue = $existing['issue_date'];
    } else {
        $f = hrl_defaults($conn, $type, $emp, $tpl); $terms = $type === 'other' ? '' : (string)$tpl['terms']; $resp = ($type === 'offer' || $type === 'appointment' || $type === 'int_offer') ? (string)$tpl['responsibilities'] : ''; $body = (string)$tpl['body'];
    }
}
// after a failed POST the values come from the helper above; make sure every key exists for the inputs
if ($emp && $_SERVER['REQUEST_METHOD'] === 'POST' && !$f) { $f = []; }
$fv = function ($k) use (&$f) { return (string)($f[$k] ?? ''); };

$eligErr = $emp ? hrl_check_employee($conn, $type, $emp) : null;
$active = 'letters.php?type=' . $type;
hr_head(($existing ? 'Edit draft - ' : 'New ') . $T['label'], $active);

function lf_in($name, $label, $val, $o = []) {
    $type = $o['type'] ?? 'text'; $cls = $o['cls'] ?? '';
    echo '<div' . ($cls ? ' class="' . $cls . '"' : '') . '><label' . (!empty($o['req']) ? ' class="req"' : '') . ' for="f_' . e($name) . '">' . e($label) . '</label>';
    echo '<input id="f_' . e($name) . '" name="f[' . e($name) . ']" type="' . e($type) . '" value="' . e($val) . '" maxlength="' . (int)($o['max'] ?? 300) . '"' . (!empty($o['req']) ? ' required' : '') . (!empty($o['ro']) ? ' readonly' : '') . ' ' . ($o['attr'] ?? '') . '>';
    if (!empty($o['hint'])) echo '<div class="hint">' . e($o['hint']) . '</div>';
    echo '</div>';
}
function lf_sel($name, $label, $val, $opts, $o = []) {
    if ($val !== '' && !in_array($val, $opts, true)) array_unshift($opts, $val);
    echo '<div><label' . (!empty($o['req']) ? ' class="req"' : '') . ' for="f_' . e($name) . '">' . e($label) . '</label><select id="f_' . e($name) . '" name="f[' . e($name) . ']"' . (!empty($o['req']) ? ' required' : '') . '>';
    if (empty($o['noblank'])) echo '<option value="">- Select -</option>';
    foreach ($opts as $x) echo '<option' . ($x === $val ? ' selected' : '') . '>' . e($x) . '</option>';
    echo '</select></div>';
}
?>
<div class="pagehead"><h1><?= $existing ? 'Edit draft' : 'New' ?> <?= e($T['label']) ?></h1>
    <div class="acts"><a class="btn alt" href="<?= $existing ? 'letter_view.php?id=' . $id : 'letters.php?type=' . e($type) ?>">&larr; Back</a></div></div>
<?= hr_errors_html($errors) ?>

<div class="panel"><h2>Employee<?= $existing ? '' : ' &amp; template' ?></h2>
<?php if ($existing): ?>
    <p><b><?= e($emp['full_name']) ?></b> (<?= e($emp['emp_code']) ?>) <?= hr_pill($emp['status']) ?> &middot; template: <?= e($tpl['title'] ?? '') ?></p>
<?php else: ?>
    <form method="get" class="rowform"><input type="hidden" name="type" value="<?= e($type) ?>">
        <div style="flex:2"><label for="emp_sel" class="req">Employee</label><select id="emp_sel" name="emp" onchange="this.form.submit()"><option value="">- Select an employee -</option>
            <?php foreach (hr_employee_options($conn, false) as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $empId === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label for="tpl_sel">Template</label><select id="tpl_sel" name="tpl" onchange="this.form.submit()">
            <?php foreach (hrl_templates_for($conn, $type, true) as $t): ?><option value="<?= (int)$t['id'] ?>"<?= $tpl && (int)$tpl['id'] === (int)$t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?><?= $t['is_default'] ? ' (default)' : '' ?></option><?php endforeach; ?></select></div>
        <div style="flex:0 0 auto"><noscript><button class="btn" type="submit">Load</button></noscript></div></form>
    <p class="hint">Choosing an employee loads their details into the letter. Changing the employee or template reloads the form.</p>
<?php endif; ?>
<?php if ($emp): ?><div class="dl" style="margin-top:12px"><div><small>Employee</small><span><?= e($emp['full_name']) ?> (<?= e($emp['emp_code']) ?>)</span></div>
    <div><small>Status</small><span><?= hr_pill($emp['status']) ?></span></div><div><small>Onboarding</small><span><?= hr_onb_pill(hr_onb_effective($emp)) ?></span></div></div><?php endif; ?>
</div>

<?php if (!$emp): ?><div class="empty">Select an employee to continue.</div>
<?php elseif (!$tpl): ?><div class="flash err">No active template exists for <?= e($T['plural']) ?>. <?= hr_can('hr.templates.manage') ? '<a href="letter_templates.php"><u>Add one in Templates</u></a>.' : 'Ask an administrator to add one.' ?></div>
<?php elseif ($eligErr): ?><div class="flash err"><?= e($eligErr) ?></div>
<?php else: ?>
<form method="post" autocomplete="off"><?= hr_csrf_field() ?>
    <input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="employee_id" value="<?= $empId ?>"><input type="hidden" name="template_id" value="<?= (int)$tpl['id'] ?>"><?php if ($existing): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

    <div class="panel"><h2>Letter details</h2><div class="g2">
        <div><label class="req" for="issue_date">Letter date</label><input id="issue_date" type="date" name="issue_date" value="<?= e($issue) ?>" required><div class="hint">Printed on the letter. The document number is assigned when you generate it.</div></div>
        <?php lf_in('subject', 'Subject', $fv('subject'), ['req' => 1, 'max' => 200]); ?>
        <?php lf_in('signatory_name', 'Authorized Signatory (name)', $fv('signatory_name'), ['req' => 1, 'max' => 100, 'hint' => 'Default comes from Settings > Director Name; change it for this letter if someone else signs.']); ?>
        <?php lf_in('signatory_designation', 'Signatory Designation', $fv('signatory_designation'), ['req' => 1, 'max' => 80]); ?>
    </div></div>

    <div class="panel"><h2>Employee &amp; position</h2><div class="g3">
        <?php lf_in('employee_name', 'Employee Name', (string)$emp['full_name'], ['ro' => 1]); ?>
        <?php lf_in('employee_id', 'Employee ID', (string)$emp['emp_code'], ['ro' => 1]); ?>
        <?php lf_in('employee_address', 'Employee Address', $fv('employee_address'), ['cls' => 'full', 'max' => 300]); ?>
        <?php if ($type !== 'other'): ?>
        <?php lf_in('designation', 'Designation', $fv('designation'), ['req' => 1, 'max' => 100]); ?>
        <?php lf_in('department', 'Department', $fv('department'), ['req' => 1, 'max' => 100]); ?>
        <?php lf_sel('employment_type', 'Employment Type', $fv('employment_type'), $HR['emp_types'], ['req' => 1]); ?>
        <?php lf_in('work_location', 'Work Location', $fv('work_location'), ['req' => 1, 'max' => 300]); ?>
        <?php lf_in('reporting_manager', 'Reporting Manager', $fv('reporting_manager'), ['max' => 120]); ?>
        <?php $lock = ($type === 'joining' || $type === 'int_joining') && !hr_can('hr.documents.override');
              lf_in('joining_date', 'Joining Date', $fv('joining_date'), ['type' => 'date', 'req' => 1, 'ro' => $lock, 'hint' => ($type === 'joining' || $type === 'int_joining') ? ($lock ? 'Taken from the employee record (you do not have permission to override it).' : 'From the employee record. You may override it.') : 'From the employee record; you may adjust it for this offer.']); ?>
        <?php else: ?>
        <?php lf_in('designation', 'Designation', $fv('designation'), ['max' => 100]); ?>
        <?php lf_in('department', 'Department', $fv('department'), ['max' => 100]); ?>
        <?php endif; ?>
    </div></div>

    <?php if ($type === 'offer' || $type === 'appointment'): ?>
    <div class="panel"><h2>Employment terms</h2>
        <?php if (!hr_can('payroll.manage')): ?><p class="hint">Salary details are not pre-filled because you do not have payroll access. Enter the approved figures.</p><?php endif; ?>
        <div class="g3">
        <?php lf_in('annual_ctc', 'Annual CTC (Rs.)', $fv('annual_ctc'), ['type' => 'number', 'req' => 1, 'attr' => 'min="0" step="0.01"', 'hint' => 'Default = 12 x monthly gross. Adjust if CTC includes other components.']); ?>
        <?php lf_in('monthly_salary', 'Monthly Gross Salary (Rs.)', $fv('monthly_salary'), ['type' => 'number', 'req' => 1, 'attr' => 'min="0" step="0.01"']); ?>
        <?php lf_sel('salary_cycle', 'Salary Payment Cycle', $fv('salary_cycle'), $HR['cycles'], ['req' => 1]); ?>
        <?php lf_in('probation_period', 'Probation Period', $fv('probation_period'), ['req' => 1, 'max' => 60, 'hint' => 'e.g. 3 months, or Not applicable']); ?>
        <?php lf_in('notice_period', 'Notice Period', $fv('notice_period'), ['req' => 1, 'max' => 60, 'hint' => 'e.g. 30 days']); ?>
        <?php lf_in('working_days', 'Weekly Working Days', $fv('working_days'), ['req' => 1, 'max' => 60]); ?>
        <?php lf_sel('weekly_off', 'Weekly Off', $fv('weekly_off'), ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], ['req' => 1]); ?>
        <?php lf_in('working_hours', 'Working Hours', $fv('working_hours'), ['req' => 1, 'max' => 80]); ?>
        <?php if ($type === 'offer') lf_in('joining_deadline', 'Joining Deadline', $fv('joining_deadline'), ['type' => 'date', 'req' => 1, 'hint' => 'The offer lapses if the employee has not joined by this date.']); ?>
    </div></div>
    <?php endif; ?>

    <?php if (hrl_is_intern_type($type)): ?>
    <div class="panel"><h2>Internship details</h2>
        <?php if (!hr_can('payroll.manage')): ?><p class="hint">The stipend is not pre-filled because you do not have payroll access. Enter the approved figure (0 = unpaid).</p><?php endif; ?>
        <div class="g3">
        <?php lf_in('intern_id', 'Intern ID', $fv('intern_id'), ['ro' => 1]); lf_in('internship_role', 'Internship Role', $fv('internship_role'), ['req' => 1, 'max' => 100]);
        lf_in('internship_start_date', 'Start Date', $fv('internship_start_date'), ['type' => 'date', 'req' => 1]); lf_in('internship_end_date', 'End Date', $fv('internship_end_date'), ['type' => 'date', 'req' => 1]);
        lf_in('internship_duration', 'Duration', $fv('internship_duration'), ['max' => 60, 'hint' => 'Calculated from the dates; you may reword it.']);
        lf_in('stipend', 'Stipend (Rs. per month)', $fv('stipend'), ['type' => 'number', 'req' => 1, 'attr' => 'min="0" step="0.01"', 'hint' => '0 prints "Unpaid (no stipend)".']);
        lf_in('mentor', 'Mentor', $fv('mentor'), ['max' => 120]); lf_sel('work_mode', 'Work Mode', $fv('work_mode'), $HR['work_modes'], ['req' => 1]);
        lf_in('working_days', 'Weekly Working Days', $fv('working_days'), ['max' => 60]); lf_sel('weekly_off', 'Weekly Off', $fv('weekly_off'), ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
        lf_in('working_hours', 'Working Hours', $fv('working_hours'), ['max' => 80]);
        if ($type === 'int_offer') lf_in('joining_deadline', 'Joining Deadline', $fv('joining_deadline'), ['type' => 'date', 'req' => 1, 'hint' => 'The offer lapses if the intern has not joined by this date.']); ?>
    </div></div>
    <?php endif; ?>

    <?php if ($type === 'joining' || $type === 'int_joining'): ?>
    <div class="panel"><h2>Joining confirmation</h2>
        <label class="req" for="f_joining_confirmation">Confirmation text</label>
        <textarea id="f_joining_confirmation" name="f[joining_confirmation]" rows="3" maxlength="1000" required><?= e($fv('joining_confirmation')) ?></textarea></div>
    <?php endif; ?>

    <?php if ($type === 'other'): ?>
    <div class="panel"><h2>Letter content</h2>
        <textarea class="xtall mono" name="body" maxlength="20000" required><?= e($body) ?></textarea>
        <div class="hint">Blank line = new paragraph &middot; <b>**bold**</b> &middot; "## " heading &middot; "- " bullet. Placeholders such as {{employee_name}} are filled automatically. HTML is not interpreted.</div></div>
    <?php endif; ?>

    <?php if ($type === 'offer' || $type === 'appointment' || $type === 'int_offer'): ?>
    <div class="panel"><h2>Roles &amp; responsibilities</h2>
        <textarea class="tall" name="responsibilities" maxlength="4000"><?= e($resp) ?></textarea><div class="hint">One responsibility per line.</div></div>
    <?php endif; ?>
    <?php if ($type !== 'other'): ?>
    <div class="panel"><h2>Terms &amp; conditions</h2>
        <textarea class="xtall" name="terms" maxlength="8000"><?= e($terms) ?></textarea>
        <div class="hint">One term per line as <code>Title :: text</code> (the title is optional). Placeholders like {{notice_period}} are filled automatically. Add, remove or reword terms for this letter only &mdash; to change the standard wording for everyone, edit the template.</div></div>
    <?php endif; ?>

    <p><button class="btn" type="submit"><?= $existing ? 'Save draft' : 'Save draft &amp; preview' ?></button>
        <a class="btn alt" href="<?= $existing ? 'letter_view.php?id=' . $id : 'letters.php?type=' . e($type) ?>">Cancel</a></p>
</form>
<?php endif; ?>
<?php hr_foot();
