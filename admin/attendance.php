<?php
// HR > Attendance: daily marking grid, monthly summary, employee-wise view, single record add/edit/delete.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.view');

$canManage = hr_can('attendance.manage');
$mode = in_array($_GET['mode'] ?? '', ['daily', 'monthly', 'employee'], true) ? $_GET['mode'] : 'daily';

// Validate one attendance entry. Returns ['err'=>msg] or ['in'=>time|null,'out'=>time|null]
function att_clean($status, $inRaw, $outRaw, $date) {
    global $HR;
    if (!in_array($status, $HR['att_status'], true)) return ['err' => 'Invalid status.'];
    $in = hr_time_norm($inRaw); $out = hr_time_norm($outRaw);
    if ($in === false || $out === false) return ['err' => 'Invalid time (use HH:MM).'];
    if ($date > date('Y-m-d') && in_array($status, ['Present', 'Absent', 'Half Day'], true)) return ['err' => 'Cannot mark Present/Absent/Half Day for a future date.'];
    if (in_array($status, ['Absent', 'Leave', 'Holiday'], true)) { $in = null; $out = null; }
    if ($in && $out && $out <= $in) return ['err' => 'Check-out must be later than check-in.'];
    return ['in' => $in, 'out' => $out];
}
const ATT_UPSERT = "INSERT INTO hrm_attendance (employee_id, att_date, check_in, check_out, status, remarks) VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE check_in = VALUES(check_in), check_out = VALUES(check_out), status = VALUES(status), remarks = VALUES(remarks),
    leave_id = IF(VALUES(status) = 'Leave', leave_id, NULL)";

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (!$canManage) { http_response_code(403); die('Permission denied.'); }
    $action = $_POST['action'] ?? '';

    if ($action === 'bulk') {                                   // daily grid
        $date = hr_in('date', 10);
        if (!hr_date_ok($date)) { hr_flash('err', 'Invalid date.'); hr_redirect('attendance.php'); }
        $valid = array_column(hr_rows($conn, "SELECT id FROM hrm_employees WHERE " . hr_working_sql()), 'id');
        $saved = 0; $bad = [];
        foreach ((array)($_POST['rows'] ?? []) as $eid => $r) {
            $eid = (int)$eid;
            if (!in_array($eid, array_map('intval', $valid), true) || !is_array($r)) continue;
            $status = trim((string)($r['status'] ?? ''));
            if ($status === '') continue;                      // left unmarked
            $c = att_clean($status, $r['in'] ?? '', $r['out'] ?? '', $date);
            if (isset($c['err'])) { $bad[] = 'Employee #' . $eid . ': ' . $c['err']; continue; }
            $rem = mb_substr(trim((string)($r['rem'] ?? '')), 0, 255);
            if (hr_exec($conn, ATT_UPSERT, 'isssss', [$eid, $date, $c['in'], $c['out'], $status, $rem !== '' ? $rem : null]) !== false) $saved++;
        }
        if ($saved) hr_log($conn, 'Attendance Updated', null, "$saved record(s) for $date");
        hr_flash($bad ? 'err' : 'ok', "$saved attendance record(s) saved for " . hr_fmt_date($date) . '.' . ($bad ? ' Skipped: ' . implode('; ', array_slice($bad, 0, 5)) : ''));
        hr_redirect('attendance.php?mode=daily&date=' . $date);
    }

    if ($action === 'save') {                                   // single add / edit
        $aid = (int)($_POST['aid'] ?? 0);
        $eid = (int)($_POST['employee_id'] ?? 0); $date = hr_in('att_date', 10); $status = hr_in('status', 12); $rem = hr_in('remarks', 255);
        if (!$eid || !hr_val($conn, "SELECT id FROM hrm_employees WHERE id = ?", 'i', [$eid])) $errors[] = 'Select an employee.';
        if (!hr_date_ok($date)) $errors[] = 'Select a valid date.';
        if (!$errors) {
            $c = att_clean($status, $_POST['check_in'] ?? '', $_POST['check_out'] ?? '', $date);
            if (isset($c['err'])) $errors[] = $c['err'];
        }
        if (!$errors && hr_val($conn, "SELECT id FROM hrm_attendance WHERE employee_id = ? AND att_date = ? AND id <> ? LIMIT 1", 'isi', [$eid, $date, $aid])) {
            $errors[] = 'Attendance for this employee on ' . hr_fmt_date($date) . ' already exists. Edit the existing record instead of adding a duplicate.';
        }
        if (!$errors) {
            $remv = $rem !== '' ? $rem : null;
            if ($aid > 0) $ok = hr_exec($conn, "UPDATE hrm_attendance SET employee_id = ?, att_date = ?, check_in = ?, check_out = ?, status = ?, remarks = ?, leave_id = IF(? = 'Leave', leave_id, NULL) WHERE id = ?",
                                        'issssssi', [$eid, $date, $c['in'], $c['out'], $status, $remv, $status, $aid]) !== false;
            else $ok = hr_exec($conn, "INSERT INTO hrm_attendance (employee_id, att_date, check_in, check_out, status, remarks) VALUES (?, ?, ?, ?, ?, ?)", 'isssss', [$eid, $date, $c['in'], $c['out'], $status, $remv]) !== false;
            if ($ok) { hr_log($conn, 'Attendance Updated', $aid ?: (int)$GLOBALS['hr_insert_id'], "Employee #$eid $date $status", $eid); hr_flash('ok', 'Attendance saved.'); hr_redirect('attendance.php?mode=employee&emp=' . $eid . '&month=' . substr($date, 0, 7)); }
            $errors[] = 'Could not save attendance.';
        }
        $mode = 'employee'; $_GET['emp'] = $eid; $_GET['edit'] = $aid; $_GET['month'] = hr_date_ok($date) ? substr($date, 0, 7) : date('Y-m');
        $formPost = ['employee_id' => $eid, 'att_date' => $date, 'status' => $status, 'check_in' => hr_in('check_in', 8), 'check_out' => hr_in('check_out', 8), 'remarks' => $rem];
    } elseif ($action === 'delete') {
        $aid = (int)($_POST['aid'] ?? 0);
        $r = hr_row($conn, "SELECT employee_id, att_date FROM hrm_attendance WHERE id = ?", 'i', [$aid]);
        if ($r) { hr_exec($conn, "DELETE FROM hrm_attendance WHERE id = ?", 'i', [$aid]); hr_log($conn, 'Attendance Deleted', $aid, 'Employee #' . $r['employee_id'] . ' ' . $r['att_date'], (int)$r['employee_id']); hr_flash('ok', 'Attendance record deleted.'); hr_redirect('attendance.php?mode=employee&emp=' . (int)$r['employee_id'] . '&month=' . substr($r['att_date'], 0, 7)); }
        hr_redirect('attendance.php?mode=employee');
    }
}

$depts = hr_departments($conn, false);
$allEmps = hr_employee_options($conn, false);
$month = hr_month_ok($_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$date  = hr_date_ok($_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
$fdept = (int)($_GET['dept'] ?? 0); $q = hr_get('q', 60);

hr_head('Attendance', 'attendance.php', 'Attendance Report');
?>
<div class="pagehead"><h1>Attendance</h1><div class="acts noprint"><button class="btn alt" type="button" onclick="window.print()">Print Report</button></div></div>
<div class="hrtabs noprint">
    <a href="attendance.php?mode=daily"<?= $mode === 'daily' ? ' class="on"' : '' ?>>Date-wise (Mark)</a>
    <a href="attendance.php?mode=monthly"<?= $mode === 'monthly' ? ' class="on"' : '' ?>>Monthly Summary</a>
    <a href="attendance.php?mode=employee"<?= $mode === 'employee' ? ' class="on"' : '' ?>>Employee-wise</a>
</div>
<?= hr_errors_html($errors) ?>

<?php if ($mode === 'daily'):
    $where = "WHERE " . hr_working_sql('e') . " AND e.joining_date <= ?"; $types = 'ss'; $params = [$date, $date];
    if ($fdept > 0) { $where .= " AND e.department_id = ?"; $types .= 'i'; $params[] = $fdept; }
    if ($q !== '') { $where .= " AND (e.full_name LIKE ? OR e.emp_code LIKE ?)"; $types .= 'ss'; $params[] = "%$q%"; $params[] = "%$q%"; }
    $fs = hr_get('status', 12);
    if ($fs === '_none') $where .= " AND a.id IS NULL";
    elseif (in_array($fs, $HR['att_status'], true)) { $where .= " AND a.status = ?"; $types .= 's'; $params[] = $fs; }
    $rows = hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name, a.status, a.check_in, a.check_out, a.remarks FROM hrm_employees e
                            LEFT JOIN hrm_attendance a ON a.employee_id = e.id AND a.att_date = ? $where ORDER BY e.full_name LIMIT 500", $types, $params);
    $cnt = array_fill_keys($HR['att_status'], 0);
    foreach (hr_rows($conn, "SELECT status, COUNT(*) c FROM hrm_attendance WHERE att_date = ? GROUP BY status", 's', [$date]) as $c) $cnt[$c['status']] = (int)$c['c']; ?>
    <form method="get" class="filters hr noprint"><input type="hidden" name="mode" value="daily">
        <div><label for="date">Date</label><input id="date" type="date" name="date" value="<?= e($date) ?>"></div>
        <select name="dept"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
        <select name="status"><option value="">All status</option><option value="_none"<?= $fs === '_none' ? ' selected' : '' ?>>Not marked</option><?php foreach ($HR['att_status'] as $s): ?><option<?= $fs === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
        <input name="q" placeholder="Search name / ID" value="<?= e($q) ?>"><button class="btn" type="submit">Filter</button><a class="btn alt" href="attendance.php">Today</a></form>
    <div class="stats"><?php $i = 1; foreach ($cnt as $s => $n): $i++; ?><div class="stat c<?= $i ?>"><small><?= e($s) ?></small><div><?= $n ?></div></div><?php endforeach; ?></div>
    <?php if (!$rows): ?><div class="card"><div class="empty">No active employees found for this date / filter.</div></div><?php else: ?>
    <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="bulk"><input type="hidden" name="date" value="<?= e($date) ?>">
    <div class="card"><table class="rt"><thead><tr><th>Employee</th><th>Status</th><th>Check In</th><th>Check Out</th><th>Remarks</th></tr></thead><tbody>
    <?php foreach ($rows as $r): $eid = (int)$r['id']; ?>
    <tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td>
        <?php if ($canManage): ?>
        <td data-label="Status"><select class="att-in att-status" name="rows[<?= $eid ?>][status]"><option value="">- Not marked -</option><?php foreach ($HR['att_status'] as $s): ?><option<?= $r['status'] === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></td>
        <td data-label="Check In"><input class="att-in" type="time" name="rows[<?= $eid ?>][in]" value="<?= e(substr((string)$r['check_in'], 0, 5)) ?>"></td>
        <td data-label="Check Out"><input class="att-in" type="time" name="rows[<?= $eid ?>][out]" value="<?= e(substr((string)$r['check_out'], 0, 5)) ?>"></td>
        <td data-label="Remarks"><input class="att-in" name="rows[<?= $eid ?>][rem]" maxlength="255" value="<?= e($r['remarks']) ?>"></td>
        <?php else: ?>
        <td data-label="Status"><?= $r['status'] ? hr_pill($r['status']) : '<span class="muted">Not marked</span>' ?></td><td data-label="Check In"><?= e(hr_fmt_time($r['check_in'])) ?></td><td data-label="Check Out"><?= e(hr_fmt_time($r['check_out'])) ?></td><td data-label="Remarks"><?= e($r['remarks'] ?: '-') ?></td>
        <?php endif; ?></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php if ($canManage): ?><p class="noprint" style="margin-top:12px"><button class="btn" type="submit">Save Attendance</button>
        <button class="btn alt" type="button" id="allPresent" data-nowait>Mark unmarked as Present</button></p>
    <script>document.getElementById('allPresent').addEventListener('click',function(){document.querySelectorAll('.att-status').forEach(function(s){if(!s.value)s.value='Present';});});</script><?php endif; ?>
    </form>
    <?php endif; ?>

<?php elseif ($mode === 'monthly'):
    [$ms, $me] = hr_month_bounds($month);
    $where = "WHERE e.joining_date <= ? AND (" . hr_working_sql('e') . " OR EXISTS (SELECT 1 FROM hrm_attendance x WHERE x.employee_id = e.id AND x.att_date BETWEEN ? AND ?))";
    $types = 'sss'; $params = [$me, $ms, $me];
    if ($fdept > 0) { $where .= " AND e.department_id = ?"; $types .= 'i'; $params[] = $fdept; }
    if ($q !== '') { $where .= " AND (e.full_name LIKE ? OR e.emp_code LIKE ?)"; $types .= 'ss'; $params[] = "%$q%"; $params[] = "%$q%"; }
    $emps = hr_rows($conn, "SELECT e.id, e.emp_code, e.full_name FROM hrm_employees e $where ORDER BY e.full_name LIMIT 500", $types, $params);
    $byEmp = [];
    foreach (hr_rows($conn, "SELECT employee_id, att_date, status FROM hrm_attendance WHERE att_date BETWEEN ? AND ?", 'ss', [$ms, $me]) as $r) $byEmp[(int)$r['employee_id']][] = $r; ?>
    <form method="get" class="filters hr noprint"><input type="hidden" name="mode" value="monthly">
        <div><label for="month">Month</label><input id="month" type="month" name="month" value="<?= e($month) ?>"></div>
        <select name="dept"><option value="0">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $fdept === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
        <input name="q" placeholder="Search name / ID" value="<?= e($q) ?>"><button class="btn" type="submit">Show</button></form>
    <p class="sub">Working days = calendar days minus weekly off (<?= e(date('l', strtotime('Sunday +' . HR_WEEKLY_OFF . ' days'))) ?>) minus holidays marked for the employee. &ldquo;Not marked&rdquo; = working days with no record.</p>
    <div class="card"><?php if (!$emps): ?><div class="empty">No employees for this month / filter.</div><?php else: ?>
    <table class="rt"><thead><tr><th>Employee</th><th>Working Days</th><th>Present</th><th>Absent</th><th>Half Days</th><th>Leave</th><th>Holiday</th><th>Not Marked</th><th class="noprint">Details</th></tr></thead><tbody>
    <?php foreach ($emps as $e1): $s = hr_summarize($byEmp[(int)$e1['id']] ?? [], $ms, $me); ?>
    <tr><td data-label="Employee"><b><?= e($e1['full_name']) ?></b><br><small class="muted"><?= e($e1['emp_code']) ?></small></td><td data-label="Working Days"><?= $s['working'] ?></td><td data-label="Present"><?= $s['present'] ?></td>
        <td data-label="Absent"><?= $s['absent'] ?></td><td data-label="Half Days"><?= $s['half'] ?></td><td data-label="Leave"><?= $s['leave'] ?></td><td data-label="Holiday"><?= $s['holiday'] ?></td><td data-label="Not Marked"><?= $s['unmarked'] ?></td>
        <td class="act noprint"><a class="btn alt sm" href="attendance.php?mode=employee&amp;emp=<?= (int)$e1['id'] ?>&amp;month=<?= e($month) ?>">View</a></td></tr>
    <?php endforeach; ?></tbody></table><?php endif; ?></div>

<?php else: // employee-wise
    $eid = (int)($_GET['emp'] ?? 0); $editId = (int)($_GET['edit'] ?? 0);
    $form = ['employee_id' => $eid, 'att_date' => date('Y-m-d'), 'status' => 'Present', 'check_in' => '', 'check_out' => '', 'remarks' => ''];
    if (isset($formPost)) $form = $formPost;
    elseif ($editId > 0) {
        $r = hr_row($conn, "SELECT * FROM hrm_attendance WHERE id = ?", 'i', [$editId]);
        if ($r) { $form = ['employee_id' => (int)$r['employee_id'], 'att_date' => $r['att_date'], 'status' => $r['status'], 'check_in' => substr((string)$r['check_in'], 0, 5), 'check_out' => substr((string)$r['check_out'], 0, 5), 'remarks' => (string)$r['remarks']]; $eid = (int)$r['employee_id']; }
        else $editId = 0;
    }
    $emp = $eid ? hr_row($conn, "SELECT id, emp_code, full_name FROM hrm_employees WHERE id = ?", 'i', [$eid]) : null; ?>
    <form method="get" class="filters hr noprint"><input type="hidden" name="mode" value="employee">
        <select name="emp" required style="min-width:240px"><option value="">- Select employee -</option><?php foreach ($allEmps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $eid === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
        <div><label for="month">Month</label><input id="month" type="month" name="month" value="<?= e($month) ?>"></div><button class="btn" type="submit">Show</button></form>

    <?php if (!$emp): ?><div class="card"><div class="empty">Select an employee to see their attendance.</div></div><?php else:
        [$ms, $me] = hr_month_bounds($month);
        $arows = hr_rows($conn, "SELECT * FROM hrm_attendance WHERE employee_id = ? AND att_date BETWEEN ? AND ? ORDER BY att_date", 'iss', [$eid, $ms, $me]);
        $s = hr_summarize($arows, $ms, $me); ?>
        <h2 style="color:#57091c;font-size:16px;margin-bottom:10px"><?= e($emp['full_name']) ?> <small class="muted">(<?= e($emp['emp_code']) ?>) &middot; <?= e(date('F Y', strtotime($ms))) ?></small></h2>
        <div class="stats"><div class="stat"><small>Total Working Days</small><div><?= $s['working'] ?></div></div><div class="stat c2"><small>Present</small><div><?= $s['present'] ?></div></div>
            <div class="stat c5"><small>Absent</small><div><?= $s['absent'] ?></div></div><div class="stat c3"><small>Half Days</small><div><?= $s['half'] ?></div></div><div class="stat c4"><small>Leave</small><div><?= $s['leave'] ?></div></div></div>

        <?php if ($canManage): ?>
        <div class="panel noprint"><h2><?= $editId ? 'Edit Attendance Record' : 'Add Attendance Record' ?></h2>
            <form method="post" action="attendance.php?mode=employee&amp;emp=<?= $eid ?>&amp;month=<?= e($month) ?>"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="aid" value="<?= $editId ?>">
            <input type="hidden" name="employee_id" value="<?= $eid ?>">
            <div class="g4">
                <div><label class="req" for="a_date">Date</label><input id="a_date" type="date" name="att_date" required value="<?= e($form['att_date']) ?>"></div>
                <div><label class="req" for="a_status">Status</label><select id="a_status" name="status"><?php foreach ($HR['att_status'] as $st): ?><option<?= $form['status'] === $st ? ' selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?></select></div>
                <div><label for="a_in">Check In</label><input id="a_in" type="time" name="check_in" value="<?= e($form['check_in']) ?>"></div>
                <div><label for="a_out">Check Out</label><input id="a_out" type="time" name="check_out" value="<?= e($form['check_out']) ?>"></div>
                <div class="full"><label for="a_rem">Remarks</label><input id="a_rem" name="remarks" maxlength="255" value="<?= e($form['remarks']) ?>"></div></div>
            <p style="margin-top:12px"><button class="btn" type="submit"><?= $editId ? 'Update' : 'Save' ?></button> <?php if ($editId): ?><a class="btn alt" href="attendance.php?mode=employee&amp;emp=<?= $eid ?>&amp;month=<?= e($month) ?>">Cancel</a><?php endif; ?></p></form></div>
        <?php endif; ?>

        <div class="card"><?php if (!$arows): ?><div class="empty">No attendance recorded for this month.</div><?php else: ?>
        <table class="rt"><thead><tr><th>Date</th><th>Check In</th><th>Check Out</th><th>Status</th><th>Remarks</th><th class="noprint">Action</th></tr></thead><tbody>
        <?php foreach ($arows as $r): ?><tr><td data-label="Date"><?= e(date('D, d M Y', strtotime($r['att_date']))) ?></td><td data-label="Check In"><?= e(hr_fmt_time($r['check_in'])) ?></td><td data-label="Check Out"><?= e(hr_fmt_time($r['check_out'])) ?></td>
            <td data-label="Status"><?= hr_pill($r['status']) ?></td><td data-label="Remarks"><?= e($r['remarks'] ?: '-') ?></td>
            <td class="act noprint"><?php if ($canManage): ?><?= hr_kebab(['<a href="attendance.php?mode=employee&amp;emp=' . $eid . '&amp;month=' . e($month) . '&amp;edit=' . (int)$r['id'] . '">Edit</a>',
                hr_post_btn('attendance.php', ['action' => 'delete', 'aid' => $r['id']], 'Delete', 'dng', 'Delete this attendance record?')]) ?><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?></div>
    <?php endif; ?>
<?php endif; ?>
<?php hr_foot();
