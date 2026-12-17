<?php
// HR > Leave Management: requests, approve / reject with remarks, automatic attendance sync.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.view');

$canManage = hr_can('leave.manage');

// Approved leave -> attendance rows with status "Leave" (weekly off, holidays and already-Present days are left untouched)
function leave_apply_attendance($conn, $lr) {
    $marked = 0; $skipped = 0;
    for ($t = strtotime($lr['from_date']), $end = strtotime($lr['to_date']); $t <= $end; $t += 86400) {
        if ((int)date('w', $t) === HR_WEEKLY_OFF) continue;
        $d = date('Y-m-d', $t);
        $ex = hr_row($conn, "SELECT id, status FROM hrm_attendance WHERE employee_id = ? AND att_date = ?", 'is', [(int)$lr['employee_id'], $d]);
        if ($ex) {
            if (in_array($ex['status'], ['Present', 'Half Day', 'Holiday'], true)) { $skipped++; continue; }
            hr_exec($conn, "UPDATE hrm_attendance SET status = 'Leave', check_in = NULL, check_out = NULL, leave_id = ?, remarks = ? WHERE id = ?", 'isi', [(int)$lr['id'], $lr['leave_type'], (int)$ex['id']]);
        } else {
            hr_exec($conn, "INSERT INTO hrm_attendance (employee_id, att_date, status, remarks, leave_id) VALUES (?, ?, 'Leave', ?, ?)", 'issi', [(int)$lr['employee_id'], $d, $lr['leave_type'], (int)$lr['id']]);
        }
        $marked++;
    }
    return [$marked, $skipped];
}
function leave_remove_attendance($conn, $leaveId) { hr_exec($conn, "DELETE FROM hrm_attendance WHERE leave_id = ? AND status = 'Leave'", 'i', [$leaveId]); }
function fmt_days($d) { return rtrim(rtrim(number_format((float)$d, 1), '0'), '.'); }

$errors = [];
$viewId = (int)($_GET['view'] ?? 0); $editId = (int)($_GET['edit'] ?? 0); $showNew = !empty($_GET['new']);
$form = ['id' => 0, 'employee_id' => (int)($_GET['emp'] ?? 0), 'leave_type' => 'Casual Leave', 'from_date' => date('Y-m-d'), 'to_date' => date('Y-m-d'), 'days' => '', 'reason' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    if (!$canManage) { http_response_code(403); die('Permission denied.'); }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $form = ['id' => $id, 'employee_id' => (int)($_POST['employee_id'] ?? 0), 'leave_type' => hr_in('leave_type', 20), 'from_date' => hr_in('from_date', 10),
                 'to_date' => hr_in('to_date', 10), 'days' => hr_in('days', 6), 'reason' => hr_in('reason', 500)];
        $old = $id > 0 ? hr_row($conn, "SELECT * FROM hrm_leave_requests WHERE id = ?", 'i', [$id]) : null;
        if ($id > 0 && (!$old || $old['status'] !== 'Pending')) $errors[] = 'Only pending requests can be edited.';
        if (!hr_val($conn, "SELECT id FROM hrm_employees WHERE id = ?", 'i', [$form['employee_id']])) $errors[] = 'Select an employee.';
        if (!in_array($form['leave_type'], $HR['leave_types'], true)) $errors[] = 'Select a leave type.';
        if (!hr_date_ok($form['from_date']) || !hr_date_ok($form['to_date'])) $errors[] = 'Enter valid From and To dates.';
        elseif ($form['to_date'] < $form['from_date']) $errors[] = 'To date cannot be before From date.';
        if ($form['reason'] === '') $errors[] = 'Reason is required.';
        $days = null;
        if (!$errors) {
            $span = hr_days_between($form['from_date'], $form['to_date']);
            if ($span > 366) $errors[] = 'Leave period is too long.';
            if ($form['days'] === '') $days = max(1, $span - hr_count_weekly_off($form['from_date'], $form['to_date']));
            else { $days = hr_num($form['days']); if ($days === null || $days <= 0 || $days > $span) $errors[] = "Number of days must be between 0.5 and $span."; }
        }
        if (!$errors && hr_val($conn, "SELECT id FROM hrm_leave_requests WHERE employee_id = ? AND status IN ('Pending','Approved') AND from_date <= ? AND to_date >= ? AND id <> ? LIMIT 1",
                'issi', [$form['employee_id'], $form['to_date'], $form['from_date'], $id])) $errors[] = 'This employee already has a pending/approved leave overlapping these dates.';
        if (!$errors) {
            if ($id > 0) $ok = hr_exec($conn, "UPDATE hrm_leave_requests SET employee_id = ?, leave_type = ?, from_date = ?, to_date = ?, days = ?, reason = ? WHERE id = ?",
                                       'isssdsi', [$form['employee_id'], $form['leave_type'], $form['from_date'], $form['to_date'], $days, $form['reason'], $id]) !== false;
            else $ok = hr_exec($conn, "INSERT INTO hrm_leave_requests (employee_id, leave_type, from_date, to_date, days, reason, applied_on) VALUES (?, ?, ?, ?, ?, ?, ?)",
                               'isssdss', [$form['employee_id'], $form['leave_type'], $form['from_date'], $form['to_date'], $days, $form['reason'], date('Y-m-d')]) !== false;
            if ($ok) { hr_log($conn, $id ? 'Leave Updated' : 'Leave Requested', $id ?: (int)$GLOBALS['hr_insert_id'], "Employee #{$form['employee_id']} {$form['from_date']} to {$form['to_date']}", (int)$form['employee_id']);
                       hr_flash('ok', $id ? 'Leave request updated.' : 'Leave request created (status: Pending).'); hr_redirect('leaves.php'); }
            $errors[] = 'Could not save the leave request.';
        }
        if ($id) $editId = $id; else $showNew = true;

    } elseif ($action === 'decide') {
        $decision = ($_POST['decision'] ?? '') === 'approve' ? 'Approved' : (($_POST['decision'] ?? '') === 'reject' ? 'Rejected' : '');
        $remarks = hr_in('admin_remarks', 255);
        $lr = hr_row($conn, "SELECT * FROM hrm_leave_requests WHERE id = ?", 'i', [$id]);
        if (!$lr || $decision === '') { hr_flash('err', 'Invalid request.'); hr_redirect('leaves.php'); }
        if ($decision === 'Rejected' && $remarks === '') { hr_flash('err', 'Please add a remark explaining the rejection.'); hr_redirect('leaves.php?view=' . $id); }
        $conn->begin_transaction();
        $ok = hr_exec($conn, "UPDATE hrm_leave_requests SET status = ?, admin_remarks = ?, decided_at = NOW() WHERE id = ?", 'ssi', [$decision, $remarks !== '' ? $remarks : null, $id]) !== false;
        $msg = '';
        if ($ok) {
            leave_remove_attendance($conn, $id);                       // clean slate, then re-apply if approved
            if ($decision === 'Approved') { [$m, $s] = leave_apply_attendance($conn, $lr); $msg = " Attendance marked as Leave for $m day(s)" . ($s ? " ($s day(s) kept as Present/Half Day/Holiday)." : '.'); }
            $conn->commit();
            hr_log($conn, $decision === 'Approved' ? 'Leave Approved' : 'Leave Rejected', $id, "Employee #{$lr['employee_id']} {$lr['from_date']} to {$lr['to_date']}", (int)$lr['employee_id']);
            hr_flash('ok', "Leave $decision." . $msg);
        } else { $conn->rollback(); hr_flash('err', 'Could not update the leave request.'); }
        hr_redirect('leaves.php');

    } elseif ($action === 'delete') {
        $lr = hr_row($conn, "SELECT * FROM hrm_leave_requests WHERE id = ?", 'i', [$id]);
        if ($lr) {
            leave_remove_attendance($conn, $id);
            hr_exec($conn, "DELETE FROM hrm_leave_requests WHERE id = ?", 'i', [$id]);
            hr_log($conn, 'Leave Deleted', $id, "Employee #{$lr['employee_id']} {$lr['from_date']} to {$lr['to_date']}", (int)$lr['employee_id']);
            hr_flash('ok', 'Leave request deleted.');
        }
        hr_redirect('leaves.php');
    }
}

if ($editId > 0 && !$errors) {
    $r = hr_row($conn, "SELECT * FROM hrm_leave_requests WHERE id = ? AND status = 'Pending'", 'i', [$editId]);
    if ($r) { $form = ['id' => (int)$r['id'], 'employee_id' => (int)$r['employee_id'], 'leave_type' => $r['leave_type'], 'from_date' => $r['from_date'], 'to_date' => $r['to_date'], 'days' => fmt_days($r['days']), 'reason' => (string)$r['reason']]; }
    else $editId = 0;
}

// ---- filters + list
$femp = (int)($_GET['emp_f'] ?? 0); $ftype = hr_get('type', 20); $fstat = hr_get('status', 10); $from = hr_get('from', 10); $to = hr_get('to', 10);
$where = []; $types = ''; $params = [];
if ($femp > 0) { $where[] = 'l.employee_id = ?'; $types .= 'i'; $params[] = $femp; }
if (in_array($ftype, $HR['leave_types'], true)) { $where[] = 'l.leave_type = ?'; $types .= 's'; $params[] = $ftype; } else $ftype = '';
if (in_array($fstat, $HR['leave_stat'], true)) { $where[] = 'l.status = ?'; $types .= 's'; $params[] = $fstat; } else $fstat = '';
if (hr_date_ok($from)) { $where[] = 'l.to_date >= ?'; $types .= 's'; $params[] = $from; } else $from = '';
if (hr_date_ok($to))   { $where[] = 'l.from_date <= ?'; $types .= 's'; $params[] = $to; } else $to = '';
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_leave_requests l $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT l.*, e.full_name, e.emp_code FROM hrm_leave_requests l JOIN hrm_employees e ON e.id = l.employee_id $ws
                        ORDER BY (l.status = 'Pending') DESC, l.id DESC LIMIT $perPage OFFSET $off", $types, $params);
$qs = array_filter(['emp_f' => $femp ?: '', 'type' => $ftype, 'status' => $fstat, 'from' => $from, 'to' => $to], 'strlen');
$emps = hr_employee_options($conn, false);
$view = $viewId ? hr_row($conn, "SELECT l.*, e.full_name, e.emp_code FROM hrm_leave_requests l JOIN hrm_employees e ON e.id = l.employee_id WHERE l.id = ?", 'i', [$viewId]) : null;

hr_head('Leave Management', 'leaves.php', 'Leave Report');
?>
<div class="pagehead"><h1>Leave Management <small class="muted">(<?= $total ?>)</small></h1>
    <div class="acts noprint"><?php if ($canManage): ?><a class="btn" href="leaves.php?new=1">+ New Leave Request</a><?php endif; ?><button class="btn alt" type="button" onclick="window.print()">Print Report</button></div></div>
<?= hr_errors_html($errors) ?>

<?php if ($view): ?>
<div class="panel"><h2>Leave Request #<?= (int)$view['id'] ?> <?= hr_pill($view['status']) ?></h2>
    <div class="dl">
        <div><small>Employee</small><span><a href="employee_profile.php?id=<?= (int)$view['employee_id'] ?>"><u><?= e($view['full_name']) ?></u></a> (<?= e($view['emp_code']) ?>)</span></div>
        <div><small>Leave Type</small><span><?= e($view['leave_type']) ?></span></div><div><small>Applied Date</small><span><?= e(hr_fmt_date($view['applied_on'])) ?></span></div>
        <div><small>From</small><span><?= e(hr_fmt_date($view['from_date'])) ?></span></div><div><small>To</small><span><?= e(hr_fmt_date($view['to_date'])) ?></span></div><div><small>Days</small><span><?= e(fmt_days($view['days'])) ?></span></div>
        <div style="grid-column:1/-1"><small>Reason</small><span><?= nl2br(e($view['reason'])) ?></span></div>
        <?php if ($view['admin_remarks']): ?><div style="grid-column:1/-1"><small>Admin Remarks</small><span><?= e($view['admin_remarks']) ?></span></div><?php endif; ?>
    </div>
    <?php if ($canManage): ?>
    <form method="post" action="leaves.php" class="noprint" style="margin-top:16px" data-nowait><?= hr_csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
        <label for="rm">Admin Remarks <span class="muted">(required when rejecting)</span></label><textarea id="rm" name="admin_remarks" rows="2" maxlength="255"><?= e($view['admin_remarks']) ?></textarea>
        <p style="margin-top:10px"><button class="btn green" type="submit" name="decision" value="approve"<?= $view['status'] === 'Approved' ? ' disabled' : '' ?>>Approve</button>
            <button class="btn danger" type="submit" name="decision" value="reject"<?= $view['status'] === 'Rejected' ? ' disabled' : '' ?>>Reject</button>
            <a class="btn alt" href="leaves.php">Close</a></p></form>
    <?php endif; ?>
</div>
<?php elseif ($viewId): ?><div class="flash err">Leave request not found.</div><?php endif; ?>

<?php if ($canManage && ($showNew || $editId)): ?>
<div class="panel noprint"><h2><?= $form['id'] ? 'Edit Leave Request' : 'New Leave Request' ?></h2>
    <form method="post" action="leaves.php"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
    <div class="g3">
        <div><label class="req" for="l_emp">Employee</label><select id="l_emp" name="employee_id" required><option value="">- Select -</option>
            <?php foreach ($emps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$form['employee_id'] === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label class="req" for="l_type">Leave Type</label><select id="l_type" name="leave_type"><?php foreach ($HR['leave_types'] as $t): ?><option<?= $form['leave_type'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div><label for="l_days">Number of Days</label><input id="l_days" name="days" type="number" step="0.5" min="0.5" value="<?= e($form['days']) ?>" placeholder="auto"><div class="hint">Leave empty to count automatically (weekly off excluded). Use 0.5 for a half day.</div></div>
        <div><label class="req" for="l_from">From Date</label><input id="l_from" type="date" name="from_date" required value="<?= e($form['from_date']) ?>"></div>
        <div><label class="req" for="l_to">To Date</label><input id="l_to" type="date" name="to_date" required value="<?= e($form['to_date']) ?>"></div>
        <div></div>
        <div class="full"><label class="req" for="l_reason">Reason</label><textarea id="l_reason" name="reason" rows="2" maxlength="500" required><?= e($form['reason']) ?></textarea></div>
    </div>
    <p style="margin-top:12px"><button class="btn" type="submit"><?= $form['id'] ? 'Update Request' : 'Submit Request' ?></button> <a class="btn alt" href="leaves.php">Cancel</a></p></form>
</div>
<?php endif; ?>

<form method="get" class="filters hr noprint">
    <select name="emp_f"><option value="0">All employees</option><?php foreach ($emps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $femp === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
    <select name="type"><option value="">All leave types</option><?php foreach ($HR['leave_types'] as $t): ?><option<?= $ftype === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <select name="status"><option value="">All status</option><?php foreach ($HR['leave_stat'] as $t): ?><option<?= $fstat === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <div><label for="from">From</label><input id="from" type="date" name="from" value="<?= e($from) ?>"></div><div><label for="to">To</label><input id="to" type="date" name="to" value="<?= e($to) ?>"></div>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="leaves.php">Reset</a></form>

<div class="card"><?php if (!$rows): ?><div class="empty"><?= $where ? 'No leave requests match these filters.' : 'No leave requests yet.' ?></div><?php else: ?>
<table class="rt"><thead><tr><th>Employee</th><th>Leave Type</th><th>From</th><th>To</th><th>Days</th><th>Applied</th><th>Status</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; ?>
<tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td><td data-label="Leave Type"><?= e($r['leave_type']) ?></td>
    <td data-label="From" class="nowrap"><?= e(hr_fmt_date($r['from_date'])) ?></td><td data-label="To" class="nowrap"><?= e(hr_fmt_date($r['to_date'])) ?></td><td data-label="Days"><?= e(fmt_days($r['days'])) ?></td>
    <td data-label="Applied" class="nowrap"><?= e(hr_fmt_date($r['applied_on'])) ?></td><td data-label="Status"><?= hr_pill($r['status']) ?></td>
    <td class="act noprint"><?= hr_kebab([
        '<a href="leaves.php?view=' . $id . '">' . ($canManage && $r['status'] === 'Pending' ? 'Review (Approve / Reject)' : 'View') . '</a>',
        $canManage && $r['status'] === 'Pending' ? '<a href="leaves.php?edit=' . $id . '">Edit</a>' : '',
        $canManage ? hr_post_btn('leaves.php', ['action' => 'delete', 'id' => $id], 'Delete', 'dng', 'Delete this leave request?' . ($r['status'] === 'Approved' ? ' Attendance marked as Leave for it will be removed.' : '')) : '',
    ]) ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?></div>
<?= hr_pager($page, $pages, 'leaves.php', $qs) ?>
<?php hr_foot();
