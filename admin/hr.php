<?php
// HR Dashboard: hero, KPI cards, attendance donut, 7-day trend, department chart, recent employees, today's attendance, pending leave.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.view');

$today = date('Y-m-d');
$seePay = hr_can('payroll.manage');
// v26: people managed under HR > Interns have their own card, so they are not counted again as employees
$notIntern = "NOT EXISTS (SELECT 1 FROM hrm_interns xi WHERE xi.employee_id = hrm_employees.id)";
$total    = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE $notIntern");
$active   = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE $notIntern AND " . hr_working_sql());   // everyone currently on the workforce (Active, Probation, Confirmed, On Leave, Notice Period)
$inactive = $total - $active;
$newEmp   = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE $notIntern AND joining_date >= ?", 's', [date('Y-m-d', strtotime('-30 days'))]);
$canJf = hr_can('joining_form.view'); $canIn = hr_can('intern.view'); $canProb = hr_can('probation.view');
$internsActive = $canIn ? (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_interns WHERE status IN ('Active', 'Extended')") : 0;
$onProb = $canProb ? (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees e WHERE e.probation_applicable = 1 AND e.confirmation_status IN ('In Probation', 'Extended') AND " . hr_working_sql('e')) : 0;
$probDueN = $canProb ? (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees e WHERE e.probation_applicable = 1 AND e.confirmation_status IN ('In Probation', 'Extended') AND e.probation_end_date IS NOT NULL AND e.probation_end_date <= ? AND " . hr_working_sql('e'), 's', [date('Y-m-d', strtotime('+' . HR_PROB_SOON_DAYS . ' days'))]) : 0;
$jfPending = $canJf ? (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_joining_forms WHERE status IN ('Submitted', 'Under Review')") : 0;
$docsPending = $canJf ? (int)hr_val($conn, "SELECT COALESCE(SUM(6 - (SELECT COUNT(*) FROM hrm_joining_form_documents d WHERE d.joining_form_id = f.id AND d.doc_key IN ('aadhaar','pan','photo','resume','education','bank_proof') AND d.status IN ('Verified', 'Not Applicable'))), 0) FROM hrm_joining_forms f WHERE f.status IN ('Draft', 'Submitted', 'Under Review')") : 0;
$pendForms = $canJf ? hr_rows($conn, "SELECT f.id, f.form_no, f.full_name, f.status, f.joining_date, f.submitted_at FROM hrm_joining_forms f WHERE f.status IN ('Submitted', 'Under Review') ORDER BY f.submitted_at, f.id LIMIT 8") : [];
$recentInterns = $canIn ? hr_rows($conn, "SELECT i.id, i.intern_code, i.full_name, i.internship_role, i.status, i.start_date FROM hrm_interns i ORDER BY i.id DESC LIMIT 8") : [];
$present  = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_attendance a JOIN hrm_employees e ON e.id = a.employee_id WHERE a.att_date = ? AND a.status IN ('Present','Half Day')", 's', [$today]);
$absent   = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_attendance a JOIN hrm_employees e ON e.id = a.employee_id WHERE a.att_date = ? AND a.status = 'Absent'", 's', [$today]);
$onLeave  = (int)hr_val($conn, "SELECT COUNT(DISTINCT employee_id) FROM hrm_leave_requests WHERE status = 'Approved' AND from_date <= ? AND to_date >= ?", 'ss', [$today, $today]);
$pendLeave = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_leave_requests WHERE status = 'Pending'");
$unmarked = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees e WHERE " . hr_working_sql('e') . " AND e.joining_date <= ? AND NOT EXISTS (SELECT 1 FROM hrm_attendance a WHERE a.employee_id = e.id AND a.att_date = ?)", 'ss', [$today, $today]);
$pp = ['c' => 0, 't' => 0];
if ($seePay) $pp = hr_row($conn, "SELECT COUNT(*) c, COALESCE(SUM(net_salary),0) t FROM hrm_payroll WHERE payment_status = 'Pending'") ?: $pp;

// ---- chart data
$tc = array_fill_keys(['Present', 'Half Day', 'Leave', 'Holiday', 'Absent'], 0);
foreach (hr_rows($conn, "SELECT a.status, COUNT(*) c FROM hrm_attendance a JOIN hrm_employees e ON e.id = a.employee_id WHERE a.att_date = ? AND " . hr_working_sql('e') . " GROUP BY a.status", 's', [$today]) as $r) $tc[$r['status']] = (int)$r['c'];
$segs = [['Present', $tc['Present'], '#16a34a'], ['Half Day', $tc['Half Day'], '#f59e0b'], ['Leave', $tc['Leave'], '#3b82f6'],
         ['Holiday', $tc['Holiday'], '#8b5cf6'], ['Absent', $tc['Absent'], '#ef4444'], ['Not marked', $unmarked, '#d8cdd0']];
$segTotal = array_sum(array_column($segs, 1));
$presentPct = $active > 0 ? (int)round((($tc['Present'] + $tc['Half Day']) / $active) * 100) : 0;

$week = [];
for ($i = 6; $i >= 0; $i--) $week[date('Y-m-d', strtotime("-$i days"))] = 0;
foreach (hr_rows($conn, "SELECT a.att_date d, COUNT(*) c FROM hrm_attendance a JOIN hrm_employees e ON e.id = a.employee_id WHERE a.att_date BETWEEN ? AND ? AND a.status IN ('Present','Half Day') GROUP BY a.att_date", 'ss', [array_key_first($week), $today]) as $r) $week[$r['d']] = (int)$r['c'];
$weekMax = max(1, max($week));

$depts = hr_rows($conn, "SELECT COALESCE(d.name, 'Unassigned') n, COUNT(*) c FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id WHERE " . hr_working_sql('e') . " GROUP BY e.department_id, d.name ORDER BY c DESC LIMIT 8");
$deptMax = $depts ? max(1, (int)$depts[0]['c']) : 1;

$recent = hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name, e.photo, e.joining_date, e.status, d.name AS dept_name, g.name AS desig_name
                          FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id LEFT JOIN hrm_designations g ON g.id = e.designation_id WHERE NOT EXISTS (SELECT 1 FROM hrm_interns xi WHERE xi.employee_id = e.id) ORDER BY e.joining_date DESC, e.id DESC LIMIT 10");
$todayAtt = hr_rows($conn, "SELECT e.full_name, e.emp_code, a.check_in, a.check_out, a.status FROM hrm_attendance a JOIN hrm_employees e ON e.id = a.employee_id WHERE a.att_date = ? ORDER BY a.check_in IS NULL, a.check_in, e.full_name LIMIT 10", 's', [$today]);
$leaveReq = hr_rows($conn, "SELECT l.id, l.leave_type, l.from_date, l.to_date, l.status, e.full_name, e.emp_code FROM hrm_leave_requests l JOIN hrm_employees e ON e.id = l.employee_id WHERE l.status = 'Pending' ORDER BY l.from_date LIMIT 10");
$logs = hr_rows($conn, "SELECT actor, action, details, created_at FROM hrm_activity_logs WHERE module IN ('HR', 'Joining Form', 'Intern', 'Probation') ORDER BY id DESC LIMIT 8");

// probation completing within 30 days (or already past its end date and still not confirmed)
$probSoon = [];
if ($canProb || hr_can('employee.view')) $probSoon = hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name, e.probation_end_date, e.confirmation_status, d.name AS dept_name
        FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id
        WHERE e.probation_applicable = 1 AND e.confirmation_status IN ('In Probation', 'Extended') AND e.probation_end_date IS NOT NULL
          AND e.probation_end_date <= ? AND " . hr_working_sql('e') . " ORDER BY e.probation_end_date LIMIT 10", 's', [date('Y-m-d', strtotime('+30 days'))]);

$h = (int)date('G'); $greet = $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');

hr_head('HR Dashboard', 'hr.php');
?>
<div class="dhead">
    <div><span class="datepill"><?= e(date('l, d M Y')) ?></span><h1><?= e($greet) ?>, <?= e(hr_admin_name()) ?></h1><p><b><?= $present ?></b> of <?= $active ?> active employee<?= $active === 1 ? '' : 's' ?> present today</p></div>
    <div class="quick" aria-label="Quick actions">
    <?php foreach (hr_quick_items() as $q): if (!hr_can($q[3])) continue; ?>
        <a href="<?= e($q[1]) ?>"><?= hr_icon($q[2], 17) ?><span><?= e($q[0]) ?></span></a>
    <?php endforeach; ?>
    </div>
</div>

<?php
$kpis = [
    ['Active Employees', $active, 'ucheck', 'k-green', 'employees.php?status=working', 'of ' . $total . ' total'],
    ['New Joinings', $newEmp, 'uplus', 'k-blue', 'employees.php?from=' . date('Y-m-d', strtotime('-30 days')), 'last 30 days'],
    ['On Leave Today', $onLeave, 'sun', 'k-amber', 'leaves.php?status=Approved&from=' . $today . '&to=' . $today, 'approved leaves'],
    ['Absent Today', $absent, 'ux', 'k-red', 'attendance.php?mode=daily&status=Absent', 'see who'],
];
if ($canIn) $kpis[] = ['Interns', $internsActive, 'uplus', 'k-maroon', 'interns.php?status=Active', 'active now'];
if ($canProb) $kpis[] = ['On Probation', $onProb, 'clock', 'k-maroon', 'probation.php', $probDueN . ' ending soon'];
$todo = [
    ['Leave requests', $pendLeave, 'inbox', 'Waiting for your approval', 'leaves.php?status=Pending'],
    ['Attendance not marked', $unmarked, 'clock', 'Employees with no entry today', 'attendance.php?mode=daily&status=_none'],
];
if ($canJf) { $todo[] = ['Joining forms', $jfPending, 'file', 'Submitted, need verification', 'joining_forms.php?status=pending']; $todo[] = ['Documents pending', $docsPending, 'folder', 'Missing or unverified', 'joining_forms.php?docs=pending']; }
if ($canProb) $todo[] = ['Probation due', $probDueN, 'clock', 'Ending within ' . HR_PROB_SOON_DAYS . ' days', 'probation.php'];
if ($seePay) $todo[] = ['Payroll pending', (int)$pp['c'], 'wallet', hr_money($pp['t']) . ' to be paid', 'payroll.php?status=Pending'];
$todo = array_values(array_filter($todo, function ($t) { return (int)$t[1] > 0; }));
// 7-day area chart
$aw = 300; $ah = 120; $pts = []; $i = 0;
foreach ($week as $d => $c) { $pts[] = [round($i * $aw / 6, 1), round($ah - 12 - ($c / $weekMax) * ($ah - 28), 1)]; $i++; }
$line = implode(' ', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $pts));
?>
<div class="kpis">
<?php foreach ($kpis as $k): ?>
    <a class="kpi <?= $k[3] ?>" href="<?= e($k[4]) ?>"><span class="kic"><?= hr_icon($k[2], 18) ?></span>
        <span class="kt"><small><?= e($k[0]) ?></small><b><?= (int)$k[1] ?></b></span><em><?= e($k[5]) ?></em></a>
<?php endforeach; ?>
</div>

<div class="dgrid">
    <div class="panel"><h2>Today's Attendance</h2>
        <div class="donutwrap">
            <svg class="donut" viewBox="0 0 42 42" role="img" aria-label="Today's attendance breakdown">
                <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#f0f1f4" stroke-width="5.5"/>
                <?php $off = 25; if ($segTotal > 0) foreach ($segs as $s): if ($s[1] <= 0) continue; $pct = $s[1] / $segTotal * 100; ?>
                <circle cx="21" cy="21" r="15.9155" fill="none" stroke="<?= $s[2] ?>" stroke-width="5.5" stroke-dasharray="<?= round($pct, 3) ?> <?= round(100 - $pct, 3) ?>" stroke-dashoffset="<?= round($off, 3) ?>"><title><?= e($s[0]) ?>: <?= (int)$s[1] ?></title></circle>
                <?php $off -= $pct; endforeach; ?>
                <text x="21" y="21.5" text-anchor="middle" class="dn"><?= $presentPct ?>%</text><text x="21" y="26.5" text-anchor="middle" class="dl2">present</text>
            </svg>
            <ul class="legend"><?php foreach ($segs as $s): ?><li><i style="background:<?= $s[2] ?>"></i><?= e($s[0]) ?><b><?= (int)$s[1] ?></b></li><?php endforeach; ?></ul>
        </div>
    </div>
    <div class="panel"><h2>Present &mdash; Last 7 Days</h2>
        <svg class="area" viewBox="0 0 <?= $aw ?> <?= $ah ?>" preserveAspectRatio="none" role="img" aria-label="Employees present in the last 7 days">
            <defs><linearGradient id="ag" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7d1a33" stop-opacity=".28"/><stop offset="1" stop-color="#7d1a33" stop-opacity="0"/></linearGradient></defs>
            <polygon points="0,<?= $ah ?> <?= $line ?> <?= $aw ?>,<?= $ah ?>" fill="url(#ag)"/>
            <polyline points="<?= $line ?>" fill="none" stroke="#7d1a33" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
        </svg>
        <div class="area-l"><?php foreach ($week as $d => $c): ?><span<?= $d === $today ? ' class="now"' : '' ?> title="<?= e(date('d M', strtotime($d))) ?>: <?= $c ?> present"><?= e(date('D', strtotime($d))) ?><br><b><?= $c ?></b></span><?php endforeach; ?></div>
    </div>
    <div class="panel"><h2>Needs Your Attention</h2>
        <ul class="todo">
        <?php foreach ($todo as $t): ?><li><a href="<?= e($t[4]) ?>"><span class="ti"><?= hr_icon($t[2], 17) ?></span><span><b><?= e($t[0]) ?></b><small><?= e($t[3]) ?></small></span><span class="n"><?= (int)$t[1] ?></span></a></li><?php endforeach; ?>
        <?php if (!$todo): ?><li class="ok">All caught up. Nothing is pending.</li><?php endif; ?>
        </ul>
    </div>
</div>

<div class="panel"><h2>Employees by Department</h2>
    <?php if (!$depts): ?><div class="empty">No employees yet.</div><?php else: ?>
    <div class="hbars"><?php foreach ($depts as $d): ?>
        <div class="hb"><span class="n"><?= e($d['n']) ?></span><span class="tr"><span class="fl" style="width:<?= max(4, round($d['c'] / $deptMax * 100)) ?>%"></span></span><b><?= (int)$d['c'] ?></b></div>
    <?php endforeach; ?></div><?php endif; ?>
</div>

<?php if ($canProb || hr_can('employee.view')): ?>
<div class="panel" id="probation"><div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Probation Ending Soon</h2><a class="btn alt sm" href="<?= $canProb ? 'probation.php' : 'employees.php?status=Probation' ?>">Open Probation</a></div>
<?php if (!$probSoon): ?><div class="empty"><?= hr_icon('clock', 34) ?><br>No probation periods ending in the next 30 days.</div><?php else: ?>
<div class="card"><table class="rt"><thead><tr><th>Employee</th><th>Department</th><th>Probation Ends</th><th>Days Left</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($probSoon as $r): $left = (int)floor((strtotime($r['probation_end_date']) - strtotime($today)) / 86400); ?>
<tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td><td data-label="Department"><?= e($r['dept_name'] ?: '-') ?></td>
    <td data-label="Probation Ends" class="nowrap"><?= e(hr_fmt_date($r['probation_end_date'])) ?></td>
    <td data-label="Days Left"><?= $left < 0 ? '<span class="pill bad">' . abs($left) . ' day(s) overdue</span>' : ($left === 0 ? '<span class="pill warn">Today</span>' : $left) ?></td>
    <td data-label="Status"><?= hr_pill($r['confirmation_status']) ?></td><td class="act"><a class="btn alt sm" href="<?= $canProb ? 'probation.php?emp=' . (int)$r['id'] : 'employee_profile.php?id=' . (int)$r['id'] . '&amp;tab=employment' ?>">Review</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endif; ?>

<?php if ($canJf || $canIn): ?>
<div class="cols2">
<?php if ($canJf): ?><div class="panel"><div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Pending Joining Forms</h2><a class="btn alt sm" href="joining_forms.php?status=pending">View All</a></div>
    <?php if (!$pendForms): ?><div class="empty"><?= hr_icon('file', 34) ?><br>No joining forms are waiting for verification.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Form</th><th>Name</th><th>Joining</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($pendForms as $r): ?><tr><td data-label="Form"><b><?= e($r['form_no']) ?></b></td><td data-label="Name"><?= e($r['full_name']) ?></td><td data-label="Joining" class="nowrap"><?= e(hr_fmt_date($r['joining_date'])) ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td>
        <td class="act"><a class="btn alt sm" href="joining_form.php?id=<?= (int)$r['id'] ?>#verify">Review</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div><?php endif; ?>
<?php if ($canIn): ?><div class="panel"><div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Recent Interns</h2><a class="btn alt sm" href="interns.php">View All</a></div>
    <?php if (!$recentInterns): ?><div class="empty"><?= hr_icon('uplus', 34) ?><br>No interns yet.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Intern</th><th>Role</th><th>Start</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($recentInterns as $r): ?><tr><td data-label="Intern"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['intern_code']) ?></small></td><td data-label="Role"><?= e($r['internship_role']) ?></td><td data-label="Start" class="nowrap"><?= e(hr_fmt_date($r['start_date'])) ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td>
        <td class="act"><a class="btn alt sm" href="intern_view.php?id=<?= (int)$r['id'] ?>">View</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div><?php endif; ?>
</div>
<?php endif; ?>

<div class="panel"><div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Recent Joinings</h2><a class="btn alt sm" href="employees.php">View All</a></div>
<?php if (!$recent): ?><div class="empty"><?= hr_icon('users', 34) ?><br>No employees yet.</div><?php else: ?>
<div class="card"><table class="rt"><thead><tr><th>Employee ID</th><th>Employee Name</th><th>Department</th><th>Designation</th><th>Joining Date</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($recent as $r): ?><tr><td data-label="Employee ID"><b><?= e($r['emp_code']) ?></b></td>
    <td data-label="Employee Name"><div class="who"><?php if ($r['photo']): ?><img class="avatar" src="hr_file.php?t=photo&amp;id=<?= (int)$r['id'] ?>" alt="" loading="lazy"><?php else: ?><span class="avatar"><?= e(hr_initials($r['full_name'])) ?></span><?php endif; ?><b><?= e($r['full_name']) ?></b></div></td>
    <td data-label="Department"><?= e($r['dept_name'] ?: '-') ?></td><td data-label="Designation"><?= e($r['desig_name'] ?: '-') ?></td><td data-label="Joining Date" class="nowrap"><?= e(hr_fmt_date($r['joining_date'])) ?></td>
    <td data-label="Status"><?= hr_pill($r['status']) ?></td><td class="act"><a class="btn alt sm" href="employee_profile.php?id=<?= (int)$r['id'] ?>">View</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<div class="cols2">
    <div class="panel"><div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Today's Attendance</h2><a class="btn alt sm" href="attendance.php">Open</a></div>
    <?php if (!$todayAtt): ?><div class="empty"><?= hr_icon('calcheck', 34) ?><br>No attendance marked today.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Employee</th><th>Check In</th><th>Check Out</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($todayAtt as $r): ?><tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td><td data-label="Check In"><?= e(hr_fmt_time($r['check_in'])) ?></td><td data-label="Check Out"><?= e(hr_fmt_time($r['check_out'])) ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

    <div class="panel"><div class="pagehead" style="margin-bottom:8px"><h2 style="margin:0">Pending Leave Requests</h2><a class="btn alt sm" href="leaves.php?status=Pending">View All</a></div>
    <?php if (!$leaveReq): ?><div class="empty"><?= hr_icon('inbox', 34) ?><br>No pending leave requests.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Employee</th><th>Leave Type</th><th>Dates</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($leaveReq as $r): ?><tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td><td data-label="Leave Type"><?= e($r['leave_type']) ?></td><td data-label="Dates" class="nowrap"><?= e(date('d M', strtotime($r['from_date']))) ?><?= $r['to_date'] !== $r['from_date'] ? ' &ndash; ' . e(date('d M', strtotime($r['to_date']))) : '' ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td><td class="act"><a class="btn alt sm" href="leaves.php?view=<?= (int)$r['id'] ?>">Review</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
</div>

<?php if ($logs): ?>
<div class="panel"><h2>Recent HR Activity</h2><div class="card"><table class="rt"><thead><tr><th>When</th><th>By</th><th>Action</th><th>Details</th></tr></thead><tbody>
<?php foreach ($logs as $l): ?><tr><td data-label="When" class="nowrap"><?= e(date('d M, h:i A', strtotime($l['created_at']))) ?></td><td data-label="By"><?= e($l['actor']) ?></td><td data-label="Action"><?= e($l['action']) ?></td><td data-label="Details"><?= e($l['details'] ?: '-') ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
<?php hr_foot();
