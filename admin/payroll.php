<?php
// HR > Payroll: monthly payroll generation + single entries. Each month is a stored snapshot (history is never rewritten).
require_once __DIR__ . '/_hr_ui.php';
hr_guard('payroll.manage');

$MONEY = ['basic_salary', 'allowances', 'bonus', 'overtime', 'deductions', 'advance'];
$errors = [];
$editId = (int)($_GET['edit'] ?? 0); $showNew = !empty($_GET['new']);
$form = ['id' => 0, 'employee_id' => (int)($_GET['emp'] ?? 0), 'pay_month' => hr_month_ok($_GET['month'] ?? '') ? $_GET['month'] : date('Y-m'),
         'basic_salary' => '0', 'allowances' => '0', 'bonus' => '0', 'overtime' => '0', 'deductions' => '0', 'advance' => '0',
         'payment_date' => '', 'payment_mode' => '', 'payment_status' => 'Pending', 'remarks' => ''];

// Pre-fill from the employee's CURRENT salary when starting a new entry (it is copied, not linked)
if ($showNew && $form['employee_id'] > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $s = hr_row($conn, "SELECT basic_salary, allowances, deductions FROM hrm_employees WHERE id = ?", 'i', [$form['employee_id']]);
    if ($s) foreach (['basic_salary', 'allowances', 'deductions'] as $k) $form[$k] = (string)(float)$s[$k];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'generate') {
        $m = hr_in('month', 7);
        if (!hr_month_ok($m)) { hr_flash('err', 'Select a valid month.'); hr_redirect('payroll.php'); }
        [$ms, $me] = hr_month_bounds($m);
        $n = hr_exec($conn, "INSERT IGNORE INTO hrm_payroll (employee_id, pay_month, basic_salary, allowances, deductions, gross_salary, net_salary, payment_status)
                             SELECT id, ?, basic_salary, allowances, deductions, basic_salary + allowances, basic_salary + allowances - deductions, 'Pending'
                             FROM hrm_employees WHERE " . hr_working_sql() . " AND joining_date <= ? AND basic_salary > 0", 'ss', [$m, $me]);
        $noSal = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_employees WHERE " . hr_working_sql() . " AND joining_date <= ? AND basic_salary <= 0", 's', [$me]);
        if ($n === false) hr_flash('err', 'Could not generate payroll.');
        else {
            hr_log($conn, 'Payroll Generated', null, "Month $m: $n new record(s)");
            hr_flash('ok', "Payroll for " . date('F Y', strtotime($ms)) . ": $n new record(s) created" . ($n === 0 ? ' (already generated for all active employees)' : '') . '.' . ($noSal ? " $noSal active employee(s) without a basic salary were skipped." : ''));
        }
        hr_redirect('payroll.php?month=' . $m);
    }

    if ($action === 'save') {
        $old = $id > 0 ? hr_row($conn, "SELECT * FROM hrm_payroll WHERE id = ?", 'i', [$id]) : null;
        if ($id > 0 && !$old) { hr_flash('err', 'Payroll record not found.'); hr_redirect('payroll.php'); }
        $form = ['id' => $id, 'employee_id' => $old ? (int)$old['employee_id'] : (int)($_POST['employee_id'] ?? 0), 'pay_month' => $old ? $old['pay_month'] : hr_in('pay_month', 7),
                 'payment_date' => hr_in('payment_date', 10), 'payment_mode' => hr_in('payment_mode', 20), 'payment_status' => hr_in('payment_status', 12), 'remarks' => hr_in('remarks', 255)];
        foreach ($MONEY as $k) $form[$k] = hr_in($k, 14);
        if (!hr_val($conn, "SELECT id FROM hrm_employees WHERE id = ?", 'i', [$form['employee_id']])) $errors[] = 'Select an employee.';
        if (!hr_month_ok($form['pay_month'])) $errors[] = 'Select a valid payroll month.';
        $n = [];
        foreach ($MONEY as $k) {
            $v = $form[$k] === '' ? 0.0 : hr_num($form[$k]);
            if ($v === null || $v < 0) { $errors[] = ucfirst(str_replace('_', ' ', $k)) . ' must be a number (0 or more).'; $v = 0.0; }
            $n[$k] = $v;
        }
        if (!in_array($form['payment_status'], $HR['pay_stat'], true)) $errors[] = 'Select a valid payment status.';
        if ($form['payment_mode'] !== '' && !in_array($form['payment_mode'], $HR['pay_modes'], true)) $errors[] = 'Select a valid payment mode.';
        if ($form['payment_date'] !== '' && !hr_date_ok($form['payment_date'])) $errors[] = 'Payment date is not valid.';
        if ($form['payment_status'] === 'Paid' && ($form['payment_date'] === '' || $form['payment_mode'] === '')) $errors[] = 'Payment date and payment mode are required for Paid status.';
        $gross = $n['basic_salary'] + $n['allowances'] + $n['bonus'] + $n['overtime'];
        $net = $gross - $n['deductions'] - $n['advance'];
        if ($net < 0) $errors[] = 'Net salary cannot be negative (deductions + advance exceed gross).';
        if (!$errors && hr_val($conn, "SELECT id FROM hrm_payroll WHERE employee_id = ? AND pay_month = ? AND id <> ? LIMIT 1", 'isi', [$form['employee_id'], $form['pay_month'], $id])) $errors[] = 'Payroll for this employee and month already exists. Edit that record instead.';
        if (!$errors) {
            $pd = $form['payment_date'] !== '' ? $form['payment_date'] : null; $pm = $form['payment_mode'] !== '' ? $form['payment_mode'] : null; $rm = $form['remarks'] !== '' ? $form['remarks'] : null;
            if ($id > 0) $ok = hr_exec($conn, "UPDATE hrm_payroll SET basic_salary = ?, allowances = ?, bonus = ?, overtime = ?, deductions = ?, advance = ?, gross_salary = ?, net_salary = ?, payment_date = ?, payment_mode = ?, payment_status = ?, remarks = ? WHERE id = ?",
                'dddddddd' . 'ssss' . 'i', [$n['basic_salary'], $n['allowances'], $n['bonus'], $n['overtime'], $n['deductions'], $n['advance'], $gross, $net, $pd, $pm, $form['payment_status'], $rm, $id]) !== false;
            else $ok = hr_exec($conn, "INSERT INTO hrm_payroll (employee_id, pay_month, basic_salary, allowances, bonus, overtime, deductions, advance, gross_salary, net_salary, payment_date, payment_mode, payment_status, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'is' . 'dddddddd' . 'ssss', [$form['employee_id'], $form['pay_month'], $n['basic_salary'], $n['allowances'], $n['bonus'], $n['overtime'], $n['deductions'], $n['advance'], $gross, $net, $pd, $pm, $form['payment_status'], $rm]) !== false;
            if ($ok) { hr_log($conn, $id ? 'Payroll Updated' : 'Payroll Generated', $id ?: (int)$GLOBALS['hr_insert_id'], "Employee #{$form['employee_id']} {$form['pay_month']} net " . number_format($net, 2) . " {$form['payment_status']}", (int)$form['employee_id']);
                       hr_flash('ok', $id ? 'Payroll updated.' : 'Payroll entry created.'); hr_redirect('payroll.php?month=' . $form['pay_month']); }
            $errors[] = 'Could not save payroll.';
        }
        if ($id) $editId = $id; else $showNew = true;

    } elseif ($action === 'cancel' && $id > 0) {
        hr_exec($conn, "UPDATE hrm_payroll SET payment_status = 'Cancelled' WHERE id = ?", 'i', [$id]);
        hr_log($conn, 'Payroll Updated', $id, 'Cancelled'); hr_flash('ok', 'Payroll entry cancelled.'); hr_redirect('payroll.php');
    } elseif ($action === 'delete' && $id > 0) {
        $p = hr_row($conn, "SELECT employee_id, pay_month, payment_status FROM hrm_payroll WHERE id = ?", 'i', [$id]);
        if ($p && $p['payment_status'] === 'Paid') hr_flash('err', 'Paid payroll is part of salary history and cannot be deleted. Cancel it instead if it was a mistake.');
        elseif ($p) { hr_exec($conn, "DELETE FROM hrm_payroll WHERE id = ?", 'i', [$id]); hr_log($conn, 'Payroll Deleted', $id, "Employee #{$p['employee_id']} {$p['pay_month']}", (int)$p['employee_id']); hr_flash('ok', 'Payroll entry deleted.'); }
        hr_redirect('payroll.php');
    }
}

if ($editId > 0 && !$errors) {
    $r = hr_row($conn, "SELECT * FROM hrm_payroll WHERE id = ?", 'i', [$editId]);
    if ($r) {
        $form = ['id' => (int)$r['id'], 'employee_id' => (int)$r['employee_id'], 'pay_month' => $r['pay_month'], 'payment_date' => (string)$r['payment_date'], 'payment_mode' => (string)$r['payment_mode'],
                 'payment_status' => $r['payment_status'], 'remarks' => (string)$r['remarks']];
        foreach ($MONEY as $k) $form[$k] = (string)(float)$r[$k];
        if (!empty($_GET['paid'])) { $form['payment_status'] = 'Paid'; if ($form['payment_date'] === '') $form['payment_date'] = date('Y-m-d'); }
    } else $editId = 0;
}

// ---- filters + list
$femp = (int)($_GET['emp'] ?? 0); $fmonth = hr_month_ok($_GET['month'] ?? '') ? $_GET['month'] : ''; $fstat = hr_get('status', 12);
$where = []; $types = ''; $params = [];
if ($femp > 0 && !$showNew && !$editId) { $where[] = 'p.employee_id = ?'; $types .= 'i'; $params[] = $femp; } else $femp = 0;
if ($fmonth !== '') { $where[] = 'p.pay_month = ?'; $types .= 's'; $params[] = $fmonth; }
if (in_array($fstat, $HR['pay_stat'], true)) { $where[] = 'p.payment_status = ?'; $types .= 's'; $params[] = $fstat; } else $fstat = '';
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$perPage = 15; $page = max(1, (int)($_GET['page'] ?? 1));
$total = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_payroll p $ws", $types, $params);
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
$rows = hr_rows($conn, "SELECT p.*, e.full_name, e.emp_code FROM hrm_payroll p JOIN hrm_employees e ON e.id = p.employee_id $ws ORDER BY p.pay_month DESC, e.full_name LIMIT $perPage OFFSET $off", $types, $params);
$sums = ['Pending' => [0, 0], 'Paid' => [0, 0], 'Cancelled' => [0, 0]];
foreach (hr_rows($conn, "SELECT p.payment_status s, COUNT(*) c, COALESCE(SUM(p.net_salary),0) t FROM hrm_payroll p $ws GROUP BY p.payment_status", $types, $params) as $r) $sums[$r['s']] = [(int)$r['c'], (float)$r['t']];
$qs = array_filter(['emp' => $femp ?: '', 'month' => $fmonth, 'status' => $fstat], 'strlen');
$allEmps = hr_employee_options($conn, false);
$activeEmps = hr_employee_options($conn, true);

hr_head('Payroll', 'payroll.php', 'Payroll Report' . ($fmonth ? ' - ' . date('F Y', strtotime($fmonth . '-01')) : ''));
?>
<div class="pagehead"><h1>Payroll <small class="muted">(<?= $total ?>)</small></h1>
    <div class="acts noprint"><a class="btn" href="payroll.php?new=1">+ New Entry</a><button class="btn alt" type="button" onclick="window.print()">Print Report</button></div></div>
<?= hr_errors_html($errors) ?>

<div class="stats">
    <div class="stat c3"><small>Pending (<?= $sums['Pending'][0] ?>)</small><div><?= hr_money($sums['Pending'][1]) ?></div></div>
    <div class="stat c2"><small>Paid (<?= $sums['Paid'][0] ?>)</small><div><?= hr_money($sums['Paid'][1]) ?></div></div>
    <div class="stat c6"><small>Cancelled (<?= $sums['Cancelled'][0] ?>)</small><div><?= hr_money($sums['Cancelled'][1]) ?></div></div>
</div>

<?php if ($showNew || $editId): $isEdit = $form['id'] > 0; ?>
<div class="panel noprint"><h2><?= $isEdit ? 'Edit Payroll' : 'New Payroll Entry' ?></h2>
    <form method="post" action="payroll.php" data-calc="payroll"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
    <?php if ($isEdit): ?><input type="hidden" name="employee_id" value="<?= (int)$form['employee_id'] ?>"><?php endif; ?>
    <div class="g3">
        <div><label class="req" for="p_emp">Employee</label>
            <select id="p_emp" name="employee_id" required<?= $isEdit ? ' disabled' : '' ?>><option value="">- Select -</option>
            <?php foreach (($isEdit ? $allEmps : $activeEmps) as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)$form['employee_id'] === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label class="req" for="p_month">Payroll Month</label><input id="p_month" type="month" name="pay_month" required value="<?= e($form['pay_month']) ?>"<?= $isEdit ? ' readonly' : '' ?>></div>
        <div></div>
        <?php foreach (['basic_salary' => 'Basic Salary', 'allowances' => 'Allowances', 'bonus' => 'Bonus', 'overtime' => 'Overtime', 'deductions' => 'Deductions', 'advance' => 'Advance'] as $k => $lbl): ?>
        <div><label for="p_<?= $k ?>"><?= $lbl ?> (&#8377;)</label><input id="p_<?= $k ?>" name="<?= $k ?>" type="number" min="0" step="0.01" value="<?= e($form[$k]) ?>"></div>
        <?php endforeach; ?>
        <div><label>Gross Salary (auto)</label><div class="sumbox"><div class="big"><span>&#8377; <span data-gross>0.00</span></span></div></div><div class="hint">Basic + Allowances + Bonus + Overtime</div></div>
        <div><label>Net Salary (auto)</label><div class="sumbox"><div class="big"><span>&#8377; <span data-net>0.00</span></span></div></div><div class="hint">Gross &minus; Deductions &minus; Advance</div></div>
        <div></div>
        <div><label for="p_stat">Payment Status</label><select id="p_stat" name="payment_status"><?php foreach ($HR['pay_stat'] as $t): ?><option<?= $form['payment_status'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div><label for="p_date">Payment Date</label><input id="p_date" type="date" name="payment_date" value="<?= e($form['payment_date']) ?>"></div>
        <div><label for="p_mode">Payment Mode</label><select id="p_mode" name="payment_mode"><option value="">- Select -</option><?php foreach ($HR['pay_modes'] as $t): ?><option<?= $form['payment_mode'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div class="full"><label for="p_rem">Remarks</label><input id="p_rem" name="remarks" maxlength="255" value="<?= e($form['remarks']) ?>"></div>
    </div>
    <p style="margin-top:12px"><button class="btn" type="submit"><?= $isEdit ? 'Update Payroll' : 'Save Payroll' ?></button> <a class="btn alt" href="payroll.php">Cancel</a></p></form>
    <?php if (!$isEdit): ?><script>document.getElementById('p_emp').addEventListener('change',function(){if(this.value)location.href='payroll.php?new=1&emp='+encodeURIComponent(this.value)+'&month='+encodeURIComponent(document.getElementById('p_month').value);});</script>
    <p class="hint">Choosing an employee copies their current salary into this entry; you can adjust it for this month only.</p><?php endif; ?>
</div>
<?php else: ?>
<div class="panel noprint"><h2>Generate Monthly Payroll</h2>
    <p class="sub">Creates a Pending entry for every Active employee with a basic salary who has none for the month. Existing entries are never changed.</p>
    <form method="post" class="rowform" data-confirm="Generate payroll for the selected month?"><?= hr_csrf_field() ?><input type="hidden" name="action" value="generate">
        <div style="flex:0 1 220px"><label for="g_month">Month</label><input id="g_month" type="month" name="month" value="<?= e($fmonth ?: date('Y-m')) ?>" required></div>
        <div style="flex:0 0 auto"><button class="btn" type="submit">Generate Payroll</button></div></form></div>
<?php endif; ?>

<form method="get" class="filters hr noprint">
    <select name="emp"><option value="0">All employees</option><?php foreach ($allEmps as $m): ?><option value="<?= (int)$m['id'] ?>"<?= $femp === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['full_name'] . ' (' . $m['emp_code'] . ')') ?></option><?php endforeach; ?></select>
    <div><label for="fm">Month</label><input id="fm" type="month" name="month" value="<?= e($fmonth) ?>"></div>
    <select name="status"><option value="">All status</option><?php foreach ($HR['pay_stat'] as $t): ?><option<?= $fstat === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    <button class="btn" type="submit">Filter</button><a class="btn alt" href="payroll.php">Reset</a></form>

<div class="card"><?php if (!$rows): ?><div class="empty"><?= $where ? 'No payroll records match these filters.' : 'No payroll generated yet. Use &ldquo;Generate Payroll&rdquo; above.' ?></div><?php else: ?>
<table class="rt"><thead><tr><th>Employee</th><th>Month</th><th>Gross</th><th>Deductions + Advance</th><th>Net Salary</th><th>Status</th><th>Paid On</th><th class="noprint">Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): $id = (int)$r['id']; ?>
<tr><td data-label="Employee"><b><?= e($r['full_name']) ?></b><br><small class="muted"><?= e($r['emp_code']) ?></small></td><td data-label="Month" class="nowrap"><?= e(date('M Y', strtotime($r['pay_month'] . '-01'))) ?></td>
    <td data-label="Gross"><?= hr_money($r['gross_salary']) ?></td><td data-label="Deductions + Advance"><?= hr_money($r['deductions'] + $r['advance']) ?></td><td data-label="Net Salary"><b><?= hr_money($r['net_salary']) ?></b></td>
    <td data-label="Status"><?= hr_pill($r['payment_status']) ?></td><td data-label="Paid On" class="nowrap"><?= e(hr_fmt_date($r['payment_date'])) ?></td>
    <td class="act noprint"><?= hr_kebab([
        '<a href="payroll.php?edit=' . $id . '">Edit</a>',
        $r['payment_status'] === 'Pending' ? '<a href="payroll.php?edit=' . $id . '&amp;paid=1">Mark as Paid</a>' : '',
        '<a href="employee_profile.php?id=' . (int)$r['employee_id'] . '&amp;tab=payroll">Employee profile</a>',
        $r['payment_status'] !== 'Cancelled' && $r['payment_status'] !== 'Paid' ? hr_post_btn('payroll.php', ['action' => 'cancel', 'id' => $id], 'Cancel entry', '', 'Cancel this payroll entry?') : '',
        $r['payment_status'] !== 'Paid' ? hr_post_btn('payroll.php', ['action' => 'delete', 'id' => $id], 'Delete', 'dng', 'Delete this payroll entry permanently?') : '',
    ]) ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?></div>
<?= hr_pager($page, $pages, 'payroll.php', $qs) ?>
<?php hr_foot();
