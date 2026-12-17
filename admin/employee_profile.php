<?php
// HR > Employee Profile (360 view): Overview, Personal, Employment, Attendance, Leave, Payroll, Documents, Assets, Performance, Training, Activity
require_once __DIR__ . '/_hr_ui.php';
hr_guard('employee.view');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$emp = hr_row($conn, "SELECT e.*, d.name AS dept_name, g.name AS desig_name, m.full_name AS mgr_name, m.emp_code AS mgr_code
                      FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id LEFT JOIN hrm_designations g ON g.id = e.designation_id
                      LEFT JOIN hrm_employees m ON m.id = e.reporting_manager_id WHERE e.id = ?", 'i', [$id]);
if (!$emp) { hr_flash('err', 'Employee not found.'); hr_redirect('employees.php'); }

$seeSalary = hr_can('payroll.manage');
$canEdit   = hr_can('employee.edit');
$seeSens   = hr_can_sensitive_view();
// letter / onboarding log lines mention document numbers: only people who may view letters see them
$logHide = hr_can('hr.documents.view') ? '' : " AND action NOT IN ('" . implode("','", array_map(function ($a) { return str_replace("'", '', $a); }, hrl_doc_actions())) . "')";

// ---- change status (validated + logged centrally)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (($_POST['action'] ?? '') === 'status' && $canEdit) {
        $err = hr_change_status($conn, $id, hr_in('new_status', 20), hr_in('reason', 200));
        hr_flash($err ? 'err' : 'ok', $err ?: 'Status updated.');
    } elseif (strncmp((string)($_POST['action'] ?? ''), 'onb_', 4) === 0) {          // v24 onboarding actions
        $oa = $_POST['action']; $err = 'Action not allowed.';
        if ($oa === 'onb_accept' && hr_can('hr.documents.edit')) $err = hr_onb_accept_offer($conn, $id, hr_in('accepted_on', 10));
        elseif ($oa === 'onb_joining_pending' && $canEdit) $err = hr_onb_to_joining_pending($conn, $id);
        elseif ($oa === 'onb_joined' && $canEdit) $err = hr_onb_mark_joined($conn, $id);
        elseif ($oa === 'onb_complete' && hr_can('hr.documents.edit')) $err = hr_onb_complete($conn, $id);
        elseif ($oa === 'onb_item' && hr_can('hr.documents.edit')) $err = hr_onb_toggle($conn, $id, hr_in('item', 30), ($_POST['done'] ?? '') === '1', hr_in('note', 200));
        hr_flash($err ? 'err' : 'ok', $err ?: 'Onboarding updated.');
        hr_redirect('employee_profile.php?id=' . $id . '&tab=onboarding');
    } else hr_flash('err', 'Action not allowed.');
    hr_redirect('employee_profile.php?id=' . $id . '&tab=' . (in_array($_POST['tab'] ?? '', ['overview', 'employment'], true) ? $_POST['tab'] : 'employment'));
}

$tabs = ['overview' => 'Overview', 'personal' => 'Personal Information', 'employment' => 'Employment'];
if (hr_can('joining_form.view')) $tabs['joining'] = 'Joining Information';                       // v26
$tabs += ['attendance' => 'Attendance', 'leave' => 'Leave'];
if ($seeSalary) $tabs['payroll'] = 'Payroll';
if (hr_can('documents.manage')) $tabs['documents'] = 'Documents';
if (hr_can('hr.documents.view')) { $tabs['letters'] = 'Documents & Letters'; $tabs['onboarding'] = 'Onboarding'; }     // v24
if (hr_can('hr.idcard.view')) $tabs['idcard'] = 'ID Card';                                        // v26
if (hr_can('probation.view') && (int)$emp['probation_applicable'] === 1) $tabs['probation'] = 'Probation';   // v26
$tabs += ['assets' => 'Assets', 'performance' => 'Performance', 'training' => 'Training', 'activity' => 'Activity'];

$tab = $_GET['tab'] ?? 'overview';
$tab = ['contact' => 'personal', 'salary' => 'payroll'][$tab] ?? $tab;     // links from the previous version still work
$showAll = $tab === 'all';
if (!$showAll && !isset($tabs[$tab])) $tab = 'overview';
$month = hr_month_ok($_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');

function row_dl($label, $value, $raw = false) {
    $v = ($value === null || $value === '') ? '<span class="muted">-</span>' : ($raw ? $value : e($value));
    echo '<div><small>' . e($label) . '</small><span>' . $v . '</span></div>';
}
function coming_soon($title, $text) {
    echo '<div class="empty">' . hr_icon('clock', 38) . '<br><b style="color:#57091c;font-size:16px">Coming Soon</b><br>' . e($title) . ' &mdash; ' . e($text) . '</div>';
}
function tenure_text($from) {
    if (!$from || $from > date('Y-m-d')) return '';
    $d = (new DateTime($from))->diff(new DateTime('today'));
    $p = [];
    if ($d->y) $p[] = $d->y . ' yr' . ($d->y > 1 ? 's' : '');
    if ($d->m) $p[] = $d->m . ' mo';
    if (!$p) $p[] = $d->d . ' day' . ($d->d === 1 ? '' : 's');
    return implode(' ', $p);
}
$na = '<span class="muted">Restricted</span>';

hr_head('Employee Profile', 'employees.php', 'Employee Profile - ' . $emp['emp_code']);
$etype = $emp['employee_type'] ?: 'Employee';
?>
<div class="pagehead noprint"><h1>Employee Profile</h1>
    <div class="acts"><a class="btn alt" href="employees.php">&larr; All Employees</a>
        <?php if ($canEdit): ?><a class="btn" href="employee_form.php?id=<?= $id ?>">Edit</a><?php endif; ?>
        <?php if (hr_can('hr.idcard.view')): ?><a class="btn alt" href="hr_idcards.php?q=<?= rawurlencode($emp['emp_code']) ?>">ID Card</a><?php endif; ?>
        <a class="btn alt" href="employee_profile.php?id=<?= $id ?>&amp;tab=all">Print View</a>
        <button class="btn alt" type="button" onclick="window.print()">Print</button></div></div>

<div class="panel"><div class="phead">
    <?php if ($emp['photo']): ?><img class="pphoto" src="hr_file.php?t=photo&amp;id=<?= $id ?>" alt="<?= e($emp['full_name']) ?>"><?php else: ?><div class="pphoto"><?= e(hr_initials($emp['full_name'])) ?></div><?php endif; ?>
    <div><h1><?= e($emp['full_name']) ?> <?= hr_pill($emp['status']) ?> <span class="pill info"><?= e($etype) ?></span></h1>
        <div class="meta"><span><b>ID:</b> <?= e($emp['emp_code']) ?></span><?php if ($emp['employee_code']): ?><span><b>Code:</b> <?= e($emp['employee_code']) ?></span><?php endif; ?>
            <span><b>Department:</b> <?= e($emp['dept_name'] ?: '-') ?></span><span><b>Designation:</b> <?= e($emp['desig_name'] ?: '-') ?></span><span><b>Joined:</b> <?= e(hr_fmt_date($emp['joining_date'])) ?></span></div></div>
</div></div>

<?php if (!$showAll): ?>
<div class="ptabs noprint"><?php foreach ($tabs as $k => $lbl): ?><a href="employee_profile.php?id=<?= $id ?>&amp;tab=<?= $k ?>"<?= $k === $tab ? ' class="on" aria-current="page"' : '' ?>><?= e($lbl) ?></a><?php endforeach; ?></div>
<?php endif; ?>

<?php foreach ($tabs as $k => $lbl): if (!$showAll && $k !== $tab) continue; if ($showAll && in_array($k, ['assets', 'performance', 'training'], true)) continue; ?>
<div class="panel sec-section"><h2><?= e($lbl) ?></h2>
<?php if ($k === 'overview'):
    [$ms, $me] = hr_month_bounds(date('Y-m'));
    $sumRows = hr_rows($conn, "SELECT att_date, status FROM hrm_attendance WHERE employee_id = ? AND att_date BETWEEN ? AND ?", 'iss', [$id, $ms, $me]);
    $sum = hr_summarize($sumRows, $ms, $me);
    $leaveUsed = (float)hr_val($conn, "SELECT COALESCE(SUM(days),0) FROM hrm_leave_requests WHERE employee_id = ? AND status = 'Approved' AND YEAR(from_date) = ?", 'ii', [$id, (int)date('Y')]);
    $leavePend = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_leave_requests WHERE employee_id = ? AND status = 'Pending'", 'i', [$id]);
    $team = hr_rows($conn, "SELECT id, emp_code, full_name, status FROM hrm_employees WHERE reporting_manager_id = ? ORDER BY full_name LIMIT 12", 'i', [$id]);
    $recent = hr_rows($conn, "SELECT actor, action, details, created_at FROM hrm_activity_logs WHERE employee_id = ?$logHide ORDER BY id DESC LIMIT 5", 'i', [$id]);
    $ten = tenure_text($emp['joining_date']); ?>
    <div class="stats">
        <div class="stat"><small>Tenure</small><div><?= e($ten ?: '-') ?></div></div>
        <div class="stat c2"><small>Present this month</small><div><?= (int)$sum['present'] ?> / <?= (int)$sum['working'] ?></div></div>
        <div class="stat c4"><small>Leave taken <?= e(date('Y')) ?></small><div><?= e(rtrim(rtrim(number_format($leaveUsed, 1), '0'), '.') ?: '0') ?> d</div></div>
        <div class="stat c3"><small>Pending leave requests</small><div><?= $leavePend ?></div></div>
    </div>
    <div class="dl">
        <?php row_dl('Employee Type', $etype); row_dl('Department', $emp['dept_name']); row_dl('Designation', $emp['desig_name']);
        row_dl('Reporting Manager', $emp['mgr_name'] ? '<a href="employee_profile.php?id=' . (int)$emp['reporting_manager_id'] . '"><u>' . e($emp['mgr_name']) . '</u></a> (' . e($emp['mgr_code']) . ')' : '', true);
        row_dl('Work Location', $emp['work_location']); row_dl('Mobile', $emp['mobile']); row_dl('Email', $emp['email']);
        row_dl('Joining Date', hr_fmt_date($emp['joining_date'])); row_dl('Status', hr_pill($emp['status']), true);
        if ((int)$emp['probation_applicable'] === 1) {
            row_dl('Probation Ends', hr_fmt_date($emp['probation_end_date'])); row_dl('Confirmation Status', hr_pill($emp['confirmation_status']), true);
        } ?>
    </div>
    <?php if ((int)$emp['probation_applicable'] === 1 && in_array($emp['confirmation_status'], ['In Probation', 'Extended'], true) && $emp['probation_end_date']):
        $left = (int)floor((strtotime($emp['probation_end_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
        <p class="hint" style="margin-top:14px"><?= $left < 0 ? '<b style="color:#b91c1c">Probation ended ' . abs($left) . ' day(s) ago</b> &mdash; confirmation is pending.' : 'Probation ends in <b>' . $left . '</b> day(s).' ?></p>
    <?php endif; ?>
    <div class="sec">Team <span class="muted" style="font-weight:400">(reports to this employee)</span></div>
    <?php if (!$team): ?><p class="muted">No direct reports.</p><?php else: ?><p><?php foreach ($team as $t): ?><a class="btn alt sm" style="margin:0 6px 6px 0" href="employee_profile.php?id=<?= (int)$t['id'] ?>"><?= e($t['full_name']) ?> <small>(<?= e($t['emp_code']) ?>)</small></a><?php endforeach; ?></p><?php endif; ?>
    <div class="sec">Recent activity</div>
    <?php if (!$recent): ?><p class="muted">No activity recorded yet.</p><?php else: ?>
    <ul class="timeline"><?php foreach ($recent as $l): ?><li><b><?= e($l['action']) ?></b> <span class="muted">&middot; <?= e(date('d M Y, h:i A', strtotime($l['created_at']))) ?> &middot; <?= e($l['actor']) ?></span><?php if ($l['details']): ?><br><small><?= e($l['details']) ?></small><?php endif; ?></li><?php endforeach; ?></ul>
    <p class="noprint"><a class="btn alt sm" href="employee_profile.php?id=<?= $id ?>&amp;tab=activity">View all activity</a></p><?php endif; ?>

<?php elseif ($k === 'personal'): ?>
    <div class="sec" style="margin-top:0;border-top:0;padding-top:0">Personal</div>
    <div class="dl">
        <?php row_dl('Employee ID', $emp['emp_code']); row_dl('Employee Code', $emp['employee_code']); row_dl('Full Name', $emp['full_name']);
        row_dl('Date of Birth', $emp['dob'] ? hr_fmt_date($emp['dob']) : ''); row_dl('Gender', $emp['gender']); row_dl('Marital Status', $emp['marital_status']);
        row_dl('Blood Group', $emp['blood_group']); row_dl("Father's / Mother's Name", $emp['parent_name']); ?>
    </div>
    <div class="sec">Contact</div>
    <div class="dl">
        <?php row_dl('Mobile', $emp['mobile']); row_dl('Alternate Mobile', $emp['alt_mobile']); row_dl('Email', $emp['email']);
        row_dl('Current Address', $emp['current_address']); row_dl('Permanent Address', $emp['permanent_address']); row_dl('City', $emp['city']);
        row_dl('State', $emp['state']); row_dl('PIN Code', $emp['pincode']); ?>
    </div>
    <div class="sec">Emergency Contact</div>
    <div class="dl">
        <?php row_dl('Name', $emp['emergency_name']); row_dl('Relationship', $emp['emergency_relation']); row_dl('Mobile', $emp['emergency_phone']); row_dl('Alternate Number', $emp['emergency_alt_phone']); ?>
    </div>
    <div class="sec">Identity &amp; Bank <span class="muted" style="font-weight:400">(<?= $seeSens ? 'masked here' . (hr_can_sensitive_edit() ? '; full numbers are visible in Edit' : '') : 'restricted' ?>)</span></div>
    <?php if (!$seeSens): ?><p class="muted">You do not have permission to view identity and bank details.</p><?php else: ?>
    <div class="dl">
        <?php row_dl('PAN', $emp['pan_no'] ? hr_mask($emp['pan_no'], 3) : ''); row_dl('Aadhaar', $emp['aadhaar_no'] ? hr_mask($emp['aadhaar_no'], 4) : '');
        row_dl('UAN', $emp['uan_no'] ? hr_mask($emp['uan_no'], 4) : ''); row_dl('ESI Number', $emp['esi_no'] ? hr_mask($emp['esi_no'], 4) : '');
        if ($emp['uan_esi']) row_dl('UAN / ESI (old note)', $emp['uan_esi']);
        row_dl('Bank Name', $emp['bank_name']); row_dl('Account Holder', $emp['bank_holder']); row_dl('Account Number', $emp['bank_account'] ? hr_mask($emp['bank_account'], 4) : '');
        row_dl('IFSC', $emp['bank_ifsc']); row_dl('Branch', $emp['bank_branch']); ?>
    </div><?php endif; ?>
    <?php if ($emp['remarks']): ?><div class="sec">Remarks</div><p><?= nl2br(e($emp['remarks'])) ?></p><?php endif; ?>

<?php elseif ($k === 'employment'):
    $next = hr_status_allowed_next($emp['status']); ?>
    <div class="dl">
        <?php row_dl('Employee ID', $emp['emp_code']); row_dl('Employee Type', $etype); row_dl('Employment Type', $emp['employment_type']);
        row_dl('Joining Date', hr_fmt_date($emp['joining_date'])); row_dl('Status', hr_pill($emp['status']), true);
        row_dl('Department', $emp['dept_name']); row_dl('Designation', $emp['desig_name']);
        row_dl('Reporting Manager', $emp['mgr_name'] ? '<a href="employee_profile.php?id=' . (int)$emp['reporting_manager_id'] . '"><u>' . e($emp['mgr_name']) . '</u></a> (' . e($emp['mgr_code']) . ')' : '', true);
        row_dl('Work Location', $emp['work_location']); row_dl('Notice Period', $emp['notice_period_days'] !== null && $emp['notice_period_days'] !== '' ? $emp['notice_period_days'] . ' days' : ''); ?>
    </div>
    <div class="sec">Probation</div>
    <?php if ((int)$emp['probation_applicable'] !== 1): ?><p class="muted">Probation is not applicable for this employee.</p><?php else: ?>
    <div class="dl">
        <?php row_dl('Probation Period', $emp['probation_months'] ? $emp['probation_months'] . ' month(s)' : ''); row_dl('Probation Start', hr_fmt_date($emp['probation_start_date']));
        row_dl('Probation End', hr_fmt_date($emp['probation_end_date'])); row_dl('Confirmation Status', hr_pill($emp['confirmation_status']), true);
        row_dl('Confirmation Date', hr_fmt_date($emp['confirmation_date'])); ?>
    </div><?php endif; ?>
    <?php if ($canEdit && $next && !$showAll): ?>
    <div class="sec noprint">Change status</div>
    <form method="post" class="rowform noprint" data-confirm="Change this employee's status?"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="tab" value="employment">
        <div><label for="new_status">New status</label><select id="new_status" name="new_status" required><option value="">- Select -</option><?php foreach ($next as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select></div>
        <div style="flex:2"><label for="reason">Reason (optional)</label><input id="reason" name="reason" maxlength="200"></div>
        <div style="flex:0 0 auto"><button class="btn" type="submit">Update status</button></div></form>
    <?php endif; ?>

<?php elseif ($k === 'attendance'):
    [$ms, $me] = hr_month_bounds($month);
    $arows = hr_rows($conn, "SELECT att_date, check_in, check_out, status, remarks FROM hrm_attendance WHERE employee_id = ? AND att_date BETWEEN ? AND ? ORDER BY att_date", 'iss', [$id, $ms, $me]);
    $sum = hr_summarize($arows, $ms, $me); ?>
    <form method="get" class="filters noprint"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="attendance">
        <input type="month" name="month" value="<?= e($month) ?>" style="flex:0 0 auto"><button class="btn sm" type="submit">Show</button>
        <?php if (hr_can('attendance.manage')): ?><a class="btn alt sm" href="attendance.php?mode=employee&amp;emp=<?= $id ?>&amp;month=<?= e($month) ?>">Manage attendance</a><?php endif; ?></form>
    <div class="stats">
        <div class="stat"><small>Working Days</small><div><?= $sum['working'] ?></div></div><div class="stat c2"><small>Present</small><div><?= $sum['present'] ?></div></div>
        <div class="stat c5"><small>Absent</small><div><?= $sum['absent'] ?></div></div><div class="stat c3"><small>Half Days</small><div><?= $sum['half'] ?></div></div>
        <div class="stat c4"><small>Leave</small><div><?= $sum['leave'] ?></div></div>
    </div>
    <?php if (!$arows): ?><div class="empty">No attendance recorded for <?= e(date('F Y', strtotime($ms))) ?>.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Date</th><th>Check In</th><th>Check Out</th><th>Status</th><th>Remarks</th></tr></thead><tbody>
    <?php foreach ($arows as $r): ?><tr><td data-label="Date"><?= e(date('D, d M Y', strtotime($r['att_date']))) ?></td><td data-label="Check In"><?= e(hr_fmt_time($r['check_in'])) ?></td>
        <td data-label="Check Out"><?= e(hr_fmt_time($r['check_out'])) ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td><td data-label="Remarks"><?= e($r['remarks'] ?: '-') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>

<?php elseif ($k === 'leave'):
    $lrows = hr_rows($conn, "SELECT * FROM hrm_leave_requests WHERE employee_id = ? ORDER BY from_date DESC LIMIT 50", 'i', [$id]);
    $used = hr_val($conn, "SELECT COALESCE(SUM(days),0) FROM hrm_leave_requests WHERE employee_id = ? AND status = 'Approved' AND YEAR(from_date) = ?", 'ii', [$id, (int)date('Y')]); ?>
    <p class="sub">Approved leave taken in <?= date('Y') ?>: <b><?= e(rtrim(rtrim(number_format((float)$used, 1), '0'), '.') ?: '0') ?> day(s)</b>
        <?php if (!$showAll): ?> &middot; <a href="leaves.php?emp_f=<?= $id ?>"><u>Open in Leave module</u></a><?php endif; ?></p>
    <?php if (!$lrows): ?><div class="empty">No leave requests.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Leave Type</th><th>From</th><th>To</th><th>Days</th><th>Status</th><th>Remarks</th></tr></thead><tbody>
    <?php foreach ($lrows as $r): ?><tr><td data-label="Leave Type"><?= e($r['leave_type']) ?></td><td data-label="From"><?= e(hr_fmt_date($r['from_date'])) ?></td><td data-label="To"><?= e(hr_fmt_date($r['to_date'])) ?></td>
        <td data-label="Days"><?= e(rtrim(rtrim(number_format((float)$r['days'], 1), '0'), '.')) ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td><td data-label="Remarks"><?= e($r['admin_remarks'] ?: '-') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>

<?php elseif ($k === 'payroll'):
    $prows = hr_rows($conn, "SELECT * FROM hrm_payroll WHERE employee_id = ? ORDER BY pay_month DESC LIMIT 36", 'i', [$id]); ?>
    <div class="sec" style="margin-top:0;border-top:0;padding-top:0">Salary structure</div>
    <div class="dl">
        <?php row_dl('Basic Salary', hr_money($emp['basic_salary']), true); row_dl('Allowances', hr_money($emp['allowances']), true); row_dl('Deductions', hr_money($emp['deductions']), true);
        row_dl('Gross Salary', hr_money($emp['gross_salary']), true); row_dl('Net Salary', hr_money($emp['net_salary']), true); row_dl('Payment Cycle', $emp['payment_cycle']);
        row_dl('Salary Payment Date', $emp['salary_pay_day'] ? 'Day ' . (int)$emp['salary_pay_day'] . ' of the month' : ''); ?>
    </div>
    <div class="sec">Payroll history</div>
    <?php if (!$prows): ?><div class="empty">No payroll generated yet.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Month</th><th>Gross</th><th>Deductions + Advance</th><th>Net</th><th>Status</th><th>Paid On</th></tr></thead><tbody>
    <?php foreach ($prows as $r): ?><tr><td data-label="Month"><?= e(date('M Y', strtotime($r['pay_month'] . '-01'))) ?></td><td data-label="Gross"><?= hr_money($r['gross_salary']) ?></td>
        <td data-label="Deductions + Advance"><?= hr_money($r['deductions'] + $r['advance']) ?></td><td data-label="Net"><b><?= hr_money($r['net_salary']) ?></b></td>
        <td data-label="Status"><?= hr_pill($r['payment_status']) ?></td><td data-label="Paid On"><?= e(hr_fmt_date($r['payment_date'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>

<?php elseif ($k === 'documents'):
    $drows = hr_rows($conn, "SELECT * FROM hrm_employee_documents WHERE employee_id = ? ORDER BY uploaded_at DESC", 'i', [$id]); ?>
    <p class="noprint"><a class="btn sm" href="employee_documents.php?emp=<?= $id ?>">Manage documents</a></p>
    <?php if (!$drows): ?><div class="empty">No documents uploaded.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Type</th><th>Title</th><th>File</th><th>Uploaded</th><th class="noprint">Open</th></tr></thead><tbody>
    <?php foreach ($drows as $r): ?><tr><td data-label="Type"><?= e($r['doc_type']) ?></td><td data-label="Title"><?= e($r['title'] ?: '-') ?></td><td data-label="File"><?= e($r['original_name']) ?></td>
        <td data-label="Uploaded"><?= e(hr_fmt_date($r['uploaded_at'])) ?></td><td class="act noprint"><a class="btn alt sm" href="hr_file.php?t=doc&amp;id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">View</a> <a class="btn alt sm" href="hr_file.php?t=doc&amp;id=<?= (int)$r['id'] ?>&amp;dl=1">Download</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>

<?php elseif ($k === 'letters'):
    $ltypes = hrl_types();
    $isInternEmp = (bool)hr_intern_by_employee($conn, $id);
    foreach ($ltypes as $lk => $lt) if (hrl_is_intern_type($lk) !== $isInternEmp && hrl_is_intern_type($lk)) unset($ltypes[$lk]);   // v26: internship letters only for interns
    $ldocs = hr_rows($conn, "SELECT id, doc_type, document_number, issue_date, status, created_at FROM hrm_documents WHERE employee_id = ? ORDER BY issue_date DESC, id DESC", 'i', [$id]);
    $canDlL = hr_can('hr.documents.download'); $canNewL = hr_can('hr.documents.create');
    $by = []; foreach ($ldocs as $x) $by[$x['doc_type']][] = $x; ?>
    <p class="sub">Official letters generated for <?= e($emp['full_name']) ?> (<?= e($emp['emp_code']) ?>). Every version stays in the history, including cancelled ones.
        <?php if (!$showAll): ?><a href="letters.php?emp=<?= $id ?>"><u>Open in Letters &amp; Documents</u></a><?php endif; ?></p>
    <?php foreach ($ltypes as $tk => $tt): $list = $by[$tk] ?? []; ?>
    <div class="doccard"><h3><?= e($tt['label']) ?></h3>
        <?php if (!$list): ?><div class="docrow"><span class="mu">Not created yet.</span>
            <?php if ($canNewL && !$showAll): ?><a class="btn sm noprint" href="letter_form.php?type=<?= e($tk) ?>&amp;emp=<?= $id ?>">Create <?= e($tt['label']) ?></a><?php endif; ?></div>
        <?php else: foreach ($list as $x): ?>
        <div class="docrow<?= $x['status'] === 'Cancelled' ? ' cx' : '' ?>"><div><span class="no"><?= $x['document_number'] ? e($x['document_number']) : 'Draft (no number yet)' ?></span> <?= hr_pill($x['status']) ?><br>
            <span class="mu"><?= $x['status'] === 'Issued' ? 'Issued' : 'Dated' ?>: <?= e(date('d-m-Y', strtotime($x['issue_date']))) ?></span></div>
            <div class="noprint"><a class="btn alt sm" href="letter_view.php?id=<?= (int)$x['id'] ?>">View</a>
                <?php if ($canDlL && $x['status'] !== 'Draft'): ?> <a class="btn alt sm" href="letter_print.php?id=<?= (int)$x['id'] ?>&amp;dl=1" target="_blank" rel="noopener">Download PDF</a> <a class="btn alt sm" href="letter_print.php?id=<?= (int)$x['id'] ?>&amp;print=1" target="_blank" rel="noopener">Print</a><?php endif; ?></div></div>
        <?php endforeach; if ($canNewL && !$showAll && $tk === 'other'): ?><div class="docrow noprint"><a class="btn sm" href="letter_form.php?type=other&amp;emp=<?= $id ?>">New <?= e($tt['label']) ?></a></div><?php endif; endif; ?>
    </div>
    <?php endforeach; ?>

<?php elseif ($k === 'onboarding'):
    $stage = hr_onb_effective($emp); $si = hr_onb_index($stage); $chk = hr_onb_checklist($conn, $emp); [$pd, $pt] = hr_onb_progress($chk);
    $canOnb = hr_can('hr.documents.edit'); ?>
    <div class="dl"><div><small>Onboarding stage</small><span><?= hr_onb_pill($stage) ?></span></div><div><small>Employee status</small><span><?= hr_pill($emp['status']) ?></span></div>
        <div><small>Offer accepted on</small><span><?= $emp['offer_accepted_date'] ? e(hr_fmt_date($emp['offer_accepted_date'])) : '<span class="muted">-</span>' ?></span></div></div>
    <ol class="onbsteps"><?php foreach (hr_onb_stages() as $i => $sn): ?><li class="<?= $i < $si ? 'done' : ($i === $si ? 'cur' : '') ?>"><?= e($sn) ?></li><?php endforeach; ?></ol>
    <?php if (!$showAll): ?>
    <div class="noprint" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-bottom:6px">
    <?php if ($stage === 'Offer Pending' || $stage === 'Offer Generated'): ?><span class="hint">Next: <?= hr_can('hr.documents.create') ? '<a href="letter_form.php?type=offer&amp;emp=' . $id . '"><u>create / issue the offer letter</u></a>' : 'an offer letter must be created and issued' ?>.</span>
    <?php elseif ($stage === 'Offer Issued' && $canOnb): ?>
        <form method="post" class="rowform" data-confirm="Record that the employee accepted the offer?"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="onb_accept">
            <div style="flex:0 0 auto"><label for="acc_on">Accepted on</label><input id="acc_on" type="date" name="accepted_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></div><div style="flex:0 0 auto"><button class="btn" type="submit">Mark offer accepted</button></div></form>
    <?php elseif ($stage === 'Offer Accepted' && $canEdit): ?><?= hr_post_btn('employee_profile.php', ['id' => $id, 'action' => 'onb_joining_pending'], 'Move to Joining Pending', 'btn', 'Set the employee status to Joining Pending?') ?>
    <?php elseif ($stage === 'Joining Pending' && $canEdit): ?><?= hr_post_btn('employee_profile.php', ['id' => $id, 'action' => 'onb_joined'], 'Mark as Joined', 'btn green', 'Mark the employee as joined? The employee status becomes ' . ((int)$emp['probation_applicable'] === 1 ? 'Probation' : 'Active') . '.') ?>
    <?php elseif ($stage === 'Joined'): ?><span class="hint">Next: <?= hr_can('hr.documents.create') ? '<a href="letter_form.php?type=joining&amp;emp=' . $id . '"><u>create the joining letter</u></a>' : 'create the joining letter' ?>.</span>
    <?php elseif (in_array($stage, ['Joining Letter Generated', 'Appointment Letter Generated'], true) && $canOnb): ?><?= hr_post_btn('employee_profile.php', ['id' => $id, 'action' => 'onb_complete'], 'Complete onboarding', 'btn green', 'Mark onboarding as completed?') ?>
        <?php if ($stage === 'Joining Letter Generated' && hr_can('hr.documents.create')): ?><a class="btn alt" href="letter_form.php?type=appointment&amp;emp=<?= $id ?>">Create appointment letter</a><?php endif; ?>
    <?php elseif ($stage === 'Onboarding Completed'): ?><span class="pill ok">Onboarding completed</span><?php endif; ?>
    </div><?php endif; ?>

    <div class="sec">Checklist <span class="muted" style="font-weight:400">&mdash; <?= $pd ?> of <?= $pt ?> required items done</span></div>
    <div class="pbar"><i style="width:<?= $pt ? (int)round($pd * 100 / $pt) : 0 ?>%"></i></div>
    <div class="card"><table class="rt"><thead><tr><th>Item</th><th>Status</th><th>Source</th><th>Required</th><th class="noprint">Action</th></tr></thead><tbody>
    <?php foreach ($chk as $it): ?><tr>
        <td data-label="Item"><b><?= e($it['label']) ?></b><?php if ($it['key'] === 'id_card'): ?><?php endif; ?></td>
        <td data-label="Status"><span class="ck <?= $it['done'] ? 'y' : 'n' ?>"><?= $it['done'] ? '&#10003;' : '&middot;' ?></span> <?= $it['done'] ? 'Done' : 'Pending' ?></td>
        <td data-label="Source"><?= $it['done'] ? e($it['how']) : ($it['mode'] === 'auto' ? '<span class="muted">Automatic</span>' : '<span class="muted">Upload in Documents or tick</span>') ?><?= $it['note'] ? '<br><small>' . e($it['note']) . '</small>' : '' ?></td>
        <td data-label="Required"><?= $it['req'] ? 'Yes' : 'Optional' ?></td>
        <td class="act noprint"><?php if ($it['mode'] !== 'auto' && $canOnb && !$it['auto'] && !$showAll): ?>
            <form method="post" class="rowform" style="gap:6px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="onb_item"><input type="hidden" name="item" value="<?= e($it['key']) ?>"><input type="hidden" name="done" value="<?= $it['done'] ? '0' : '1' ?>">
                <?php if (!$it['done']): ?><input name="note" maxlength="200" placeholder="Note (optional)" style="min-width:130px"><?php endif; ?><button class="btn alt sm" type="submit"><?= $it['done'] ? 'Untick' : 'Mark done' ?></button></form>
            <?php elseif ($it['mode'] === 'auto' || $it['auto']): ?><span class="muted">-</span><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <p class="hint">Letters, photo, bank and emergency details tick automatically. Aadhaar, PAN and education / experience tick when the matching file is uploaded in <a href="employee_documents.php?emp=<?= $id ?>"><u>Documents</u></a>. Required items must be done before onboarding can be completed.</p>

<?php elseif ($k === 'joining'):
    $jf = hr_jf_by_employee($conn, $id); $lnIntern = hr_intern_by_employee($conn, $id); ?>
    <?php if ($lnIntern): ?><p>This person is an intern. See the <a href="intern_view.php?id=<?= (int)$lnIntern['id'] ?>"><u>intern profile <?= e($lnIntern['intern_code']) ?></u></a> (HR &rarr; Interns).</p>
    <?php elseif (!$jf): ?><div class="empty"><?= hr_icon('file', 34) ?><br>No joining form for this employee yet.<?php if (hr_can('joining_form.create')): ?><br><br><a class="btn" href="joining_form.php?new=1&amp;emp=<?= $id ?>">Create joining form</a><?php endif; ?></div>
    <?php else: $jdocs = hr_jf_docs($conn, (int)$jf['id']); $dd = hr_jf_doc_defs(); $nz = function ($v) { return ($v === null || $v === '') ? '<span class="muted">-</span>' : e($v); }; ?>
    <div class="dl">
        <div><small>Joining form</small><span><a href="joining_form.php?id=<?= (int)$jf['id'] ?>"><u><?= e($jf['form_no']) ?></u></a> <?= hr_pill($jf['status']) ?></span></div>
        <div><small>Submitted</small><span><?= $jf['submitted_at'] ? e(hr_fmt_date($jf['submitted_at'])) . ' by ' . e($jf['submitted_by']) : '<span class="muted">-</span>' ?></span></div>
        <div><small>HR verification</small><span><?= $jf['verified_at'] ? e($jf['verified_by']) . ', ' . e(hr_fmt_date($jf['verified_at'])) : '<span class="muted">Pending</span>' ?></span></div>
        <div><small>HR remarks</small><span><?= $nz($jf['hr_remarks']) ?></span></div>
        <div><small>Work mode</small><span><?= $nz($jf['work_mode']) ?></span></div>
        <div><small>Notice period</small><span><?= $jf['notice_period_days'] !== null ? (int)$jf['notice_period_days'] . ' days' : '<span class="muted">-</span>' ?></span></div>
        <div><small>Highest qualification</small><span><?= $nz(trim($jf['edu_qualification'] . ($jf['edu_university'] ? ', ' . $jf['edu_university'] : '') . ($jf['edu_passing_year'] ? ' (' . $jf['edu_passing_year'] . ')' : ''), ', ')) ?></span></div>
        <div><small>Experience</small><span><?= e($jf['exp_type']) ?><?= $jf['exp_type'] === 'Experienced' ? ' &mdash; ' . e(trim($jf['prev_designation'] . ' at ' . $jf['prev_company']) . ($jf['prev_experience'] ? ', ' . $jf['prev_experience'] : '')) : '' ?></span></div>
        <?php if ($seeSalary && $jf['prev_salary'] !== null): ?><div><small>Previous salary</small><span><?= hr_money($jf['prev_salary']) ?></span></div><?php endif; ?>
        <div><small>Emergency contact address</small><span><?= $nz($jf['em_address']) ?></span></div>
    </div>
    <div class="sec">Document checklist</div>
    <ul class="timeline"><?php foreach ($dd as $dk => $dv): $ds = $jdocs[$dk]['status'] ?? 'Pending'; ?><li><?= e($dv[0]) ?> &mdash; <?= hr_pill($ds) ?></li><?php endforeach; ?></ul>
    <p class="noprint"><a class="btn alt" href="joining_form.php?id=<?= (int)$jf['id'] ?>">Open joining form</a></p>
    <?php endif; ?>

<?php elseif ($k === 'idcard'):
    require_once __DIR__ . '/../config/hr_idcard.php'; hr_idcard_boot($conn);
    $card = hr_row($conn, "SELECT card_no, issue_date, valid_till, status FROM hrm_id_cards WHERE employee_id = ?", 'i', [$id]); ?>
    <div class="dl"><div><small>Card status</small><span><?= $card ? hr_pill($card['status']) : '<span class="muted">Not issued</span>' ?></span></div>
    <?php if ($card): ?><div><small>Card number</small><span><?= e($card['card_no']) ?></span></div><div><small>Issued</small><span><?= e(hr_fmt_date($card['issue_date'])) ?></span></div><div><small>Valid till</small><span><?= e(hr_fmt_date($card['valid_till'])) ?></span></div><?php endif; ?></div>
    <p class="noprint"><a class="btn" href="hr_idcards.php?q=<?= rawurlencode($emp['emp_code']) ?>"><?= $card && $card['status'] === 'Active' ? 'View / download ID card' : 'Generate ID card' ?></a></p>

<?php elseif ($k === 'probation'):
    $pe = hr_prob_get($conn, $id); $ph = hr_prob_history($conn, $id);
    if ($pe): $pst = hr_prob_status($pe); $pl = hr_prob_days_left($pe); ?>
    <div class="dl"><div><small>Probation status</small><span><?= hr_pill($pst) ?></span></div><div><small>Start</small><span><?= e(hr_fmt_date($pe['probation_start_date'])) ?></span></div><div><small>End</small><span><?= e(hr_fmt_date($pe['probation_end_date'])) ?></span></div>
        <div><small>Days remaining</small><span><?= $pl === null || !hr_prob_open($pe) ? '<span class="muted">-</span>' : ($pl < 0 ? abs($pl) . ' overdue' : (int)$pl) ?></span></div>
        <div><small>Confirmation</small><span><?= hr_pill($pe['confirmation_status']) ?><?= $pe['confirmation_date'] ? ' on ' . e(hr_fmt_date($pe['confirmation_date'])) : '' ?></span></div></div>
    <p class="noprint"><a class="btn" href="probation.php?emp=<?= $id ?>">Review / confirm / extend</a></p>
    <div class="sec">History</div>
    <?php if (!$ph): ?><div class="empty">No history recorded.</div><?php else: ?><ul class="timeline"><?php foreach ($ph as $h): ?><li><b><?= e($h['event']) ?></b> <span class="muted">&middot; <?= e(date('d M Y', strtotime($h['created_at']))) ?> &middot; <?= e($h['actor']) ?></span><?= $h['new_end_date'] && $h['event'] === 'Extended' ? '<br><small>' . e(hr_fmt_date($h['old_end_date'])) . ' &rarr; ' . e(hr_fmt_date($h['new_end_date'])) . '</small>' : '' ?><?= $h['reason'] ? '<br><small>Reason: ' . e($h['reason']) . '</small>' : '' ?><?= $h['remarks'] ? '<br><small>' . e($h['remarks']) . '</small>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php endif; ?>

<?php elseif ($k === 'assets'): coming_soon('Assets', 'laptops, ID cards, SIM cards and other items issued to the employee will be tracked here.');
elseif ($k === 'performance'): coming_soon('Performance', 'reviews, goals and ratings will appear here.');
elseif ($k === 'training'): coming_soon('Training', 'training programmes, certifications and attendance will appear here.');

elseif ($k === 'activity'):
    $acts = hr_rows($conn, "SELECT actor, action, details, ip, created_at FROM hrm_activity_logs WHERE employee_id = ?$logHide ORDER BY id DESC LIMIT 100", 'i', [$id]); ?>
    <?php if (!$acts): ?><div class="empty"><?= hr_icon('clock', 34) ?><br>No activity recorded for this employee yet.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>When</th><th>By</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>
    <?php foreach ($acts as $l): ?><tr><td data-label="When" class="nowrap"><?= e(date('d M Y, h:i A', strtotime($l['created_at']))) ?></td><td data-label="By"><?= e($l['actor']) ?></td><td data-label="Action"><b><?= e($l['action']) ?></b></td>
        <td data-label="Details"><?= e($l['details'] ?: '-') ?></td><td data-label="IP" class="nowrap"><?= e($l['ip'] ?: '-') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><p class="hint">Showing the latest 100 entries.</p><?php endif; ?>
<?php endif; ?>
</div>
<?php endforeach; ?>
<?php hr_foot();
