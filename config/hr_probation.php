<?php
// HR > Probation (v26). The CURRENT probation state lives in the existing hrm_employees columns (probation_applicable, probation_months,
// probation_start_date, probation_end_date, confirmation_date, confirmation_status) - no duplicate columns. hrm_probation_history keeps
// what happened (start, each extension with old + new dates, confirmation, end of employment, reviews / remarks) and is never rewritten.
//   Active -> Performance / HR review -> Confirm | Extend | End employment

define('HR_PROB_SOON_DAYS', function_exists('hr_cfg_int') ? hr_cfg_int('hr_prob_soon_days', 30, 7, 90) : 30);       // "Due Soon" window (same 30 days the HR dashboard already used for probation completions)
const HR_PROB_MAX_MONTHS = 24;      // start -> end can never exceed this (same limit as the employee form)

function hr_prob_statuses() { return ['Not Started', 'Active', 'Due Soon', 'Due Today', 'Overdue', 'Confirmed', 'Extended', 'Failed/Terminated']; }
// Display status of one employee row (needs: probation_applicable, confirmation_status, probation_start_date, probation_end_date, status)
function hr_prob_status($e, $today = null) {
    $today = $today ?: date('Y-m-d');
    if ((int)$e['probation_applicable'] !== 1) return 'Not Applicable';
    if ($e['confirmation_status'] === 'Confirmed') return 'Confirmed';
    $st = (string)$e['status'];
    $pre = in_array($st, ['Offer Pending', 'Joining Pending'], true);
    if (!$pre && !in_array($st, hr_working_statuses(), true)) return 'Failed/Terminated';
    if ($pre || empty($e['probation_start_date']) || $e['probation_start_date'] > $today) return 'Not Started';
    if (empty($e['probation_end_date'])) return 'Active';
    $left = (int)floor((strtotime($e['probation_end_date']) - strtotime($today)) / 86400);
    if ($left < 0) return 'Overdue';
    if ($left === 0) return 'Due Today';
    if ($left <= HR_PROB_SOON_DAYS) return 'Due Soon';
    return $e['confirmation_status'] === 'Extended' ? 'Extended' : 'Active';
}
// SQL predicate (alias e) for one display status; literals only (the date is generated here)
function hr_prob_status_sql($status, $a = 'e') {
    $t = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+' . HR_PROB_SOON_DAYS . ' days'));
    $w = "$a.status IN ('" . implode("','", hr_working_statuses()) . "')";
    $run = "$a.confirmation_status <> 'Confirmed' AND $w AND $a.probation_start_date IS NOT NULL AND $a.probation_start_date <= '$t'";
    switch ($status) {
        case 'Confirmed': return "$a.confirmation_status = 'Confirmed'";
        case 'Failed/Terminated': return "$a.confirmation_status <> 'Confirmed' AND $a.status NOT IN ('Offer Pending', 'Joining Pending', '" . implode("','", hr_working_statuses()) . "')";
        case 'Not Started': return "$a.confirmation_status <> 'Confirmed' AND $a.status IN ('Offer Pending', 'Joining Pending', " . implode(', ', array_map(function ($s) { return "'$s'"; }, hr_working_statuses())) . ") AND ($a.status IN ('Offer Pending', 'Joining Pending') OR $a.probation_start_date IS NULL OR $a.probation_start_date > '$t')";
        case 'Overdue':   return "$run AND $a.probation_end_date IS NOT NULL AND $a.probation_end_date < '$t'";
        case 'Due Today': return "$run AND $a.probation_end_date = '$t'";
        case 'Due Soon':  return "$run AND $a.probation_end_date > '$t' AND $a.probation_end_date <= '$soon'";
        case 'Extended':  return "$run AND $a.confirmation_status = 'Extended'";
        case 'Active':    return "$run AND ($a.probation_end_date IS NULL OR $a.probation_end_date > '$soon')";
    }
    return '1 = 1';
}
function hr_prob_days_left($e) { return empty($e['probation_end_date']) ? null : (int)floor((strtotime($e['probation_end_date']) - strtotime(date('Y-m-d'))) / 86400); }

function hr_prob_get($conn, $empId) {
    return hr_row($conn, "SELECT e.*, d.name AS dept_name, g.name AS desig_name FROM hrm_employees e LEFT JOIN hrm_departments d ON d.id = e.department_id
                          LEFT JOIN hrm_designations g ON g.id = e.designation_id WHERE e.id = ? AND e.probation_applicable = 1", 'i', [(int)$empId]);
}
function hr_prob_history($conn, $empId) { return hr_rows($conn, "SELECT * FROM hrm_probation_history WHERE employee_id = ? ORDER BY id DESC", 'i', [(int)$empId]); }
function hr_prob_hist_add($conn, $empId, $event, $o = []) {
    return hr_exec($conn, "INSERT INTO hrm_probation_history (employee_id, event, old_start_date, old_end_date, new_end_date, confirmation_date, reason, remarks, actor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'issssssss', [(int)$empId, $event, $o['old_start'] ?? null, $o['old_end'] ?? null, $o['new_end'] ?? null, $o['conf'] ?? null, $o['reason'] ?? null, $o['remarks'] ?? null, hr_actor()]) !== false;
}
function hr_prob_log($conn, $action, $e, $extra = '') {
    hr_log($conn, $action, (int)$e['id'], trim($e['emp_code'] . ' ' . $e['full_name'] . ($extra !== '' ? ' | ' . $extra : '')), (int)$e['id'], 'Probation');
}
// Logs "Probation Started" once per employee (called when an employee with probation starts / is verified / saved)
function hr_prob_ensure_started($conn, $empId) {
    if (!hr_table_exists($conn, 'hrm_probation_history')) return;
    $e = hr_row($conn, "SELECT id, emp_code, full_name, status, probation_applicable, probation_start_date, probation_end_date FROM hrm_employees WHERE id = ?", 'i', [(int)$empId]);
    if (!$e || (int)$e['probation_applicable'] !== 1 || !$e['probation_start_date']) return;
    if (!in_array($e['status'], hr_working_statuses(), true)) return;          // starts when the person actually joins
    if (hr_val($conn, "SELECT id FROM hrm_probation_history WHERE employee_id = ? AND event = 'Started' LIMIT 1", 'i', [(int)$empId])) return;
    hr_prob_hist_add($conn, $empId, 'Started', ['old_start' => $e['probation_start_date'], 'new_end' => $e['probation_end_date']]);
    hr_prob_log($conn, 'Probation Started', $e, 'Ends ' . hr_fmt_date($e['probation_end_date']));
}

// HR remarks / review note (no state change)
function hr_prob_remark($conn, $empId, $remarks, $kind = 'Review') {
    $e = hr_prob_get($conn, $empId);
    if (!$e) return 'This employee has no probation.';
    $remarks = mb_substr(trim($remarks), 0, 500);
    if (mb_strlen($remarks) < 3) return 'Enter the remarks (at least 3 characters).';
    if (!hr_prob_hist_add($conn, $empId, $kind === 'Review' ? 'Review' : 'Remark', ['remarks' => $remarks])) return 'Could not save the remarks.';
    hr_prob_log($conn, 'Probation Remark Added', $e, mb_substr($remarks, 0, 150));
    return null;
}
function hr_prob_open($e) {          // probation can still be decided (confirm / extend / end)
    return (int)$e['probation_applicable'] === 1 && in_array($e['confirmation_status'], ['In Probation', 'Extended'], true) && in_array($e['status'], hr_working_statuses(), true);
}
function hr_prob_confirm($conn, $empId, $date, $remarks) {
    $e = hr_prob_get($conn, $empId);
    if (!$e) return 'This employee has no probation.';
    if (!hr_prob_open($e)) return $e['confirmation_status'] === 'Confirmed' ? 'This employee is already confirmed.' : 'Only an employee currently in probation can be confirmed (status: ' . $e['status'] . ').';
    if (!hr_date_ok($date) || $date > date('Y-m-d')) return 'Enter a valid confirmation date (not in the future).';
    if ($e['probation_start_date'] && $date < $e['probation_start_date']) return 'The confirmation date cannot be before the probation start (' . hr_fmt_date($e['probation_start_date']) . ').';
    $remarks = mb_substr(trim($remarks), 0, 500);
    $conn->begin_transaction();
    $r = hr_exec($conn, "UPDATE hrm_employees SET confirmation_status = 'Confirmed', confirmation_date = ? WHERE id = ? AND confirmation_status IN ('In Probation', 'Extended')", 'si', [$date, (int)$empId]);
    if ($r === false || $r < 1) { $conn->rollback(); return 'Could not confirm the employee (it may already have been changed).'; }
    if (!hr_prob_hist_add($conn, $empId, 'Confirmed', ['conf' => $date, 'old_start' => $e['probation_start_date'], 'old_end' => $e['probation_end_date'], 'remarks' => $remarks !== '' ? $remarks : null])) { $conn->rollback(); return 'Could not save the probation history.'; }
    $conn->commit();
    // employee status: Probation / Active -> Confirmed (other states such as On Leave / Notice Period are left as they are)
    $note = '';
    if (in_array($e['status'], ['Probation', 'Active'], true) && ($m = hr_change_status($conn, $empId, 'Confirmed', 'Probation completed'))) $note = ' (status not changed: ' . $m . ')';
    hr_prob_log($conn, 'Employee Confirmed', $e, 'Confirmed on ' . hr_fmt_date($date) . ($remarks !== '' ? '. ' . mb_substr($remarks, 0, 150) : '') . $note);
    return null;
}
function hr_prob_extend($conn, $empId, $newEnd, $reason, $remarks) {
    $e = hr_prob_get($conn, $empId);
    if (!$e) return 'This employee has no probation.';
    if (!hr_prob_open($e)) return 'Only an employee currently in probation can be extended.';
    $reason = mb_substr(trim($reason), 0, 300); $remarks = mb_substr(trim($remarks), 0, 500);
    if (!hr_date_ok($newEnd) || !$e['probation_end_date'] || $newEnd <= $e['probation_end_date']) return 'The new end date must be after the current end date (' . hr_fmt_date($e['probation_end_date']) . ').';
    if ($e['probation_start_date'] && $newEnd > hr_add_months($e['probation_start_date'], HR_PROB_MAX_MONTHS)) return 'The probation cannot run longer than ' . HR_PROB_MAX_MONTHS . ' months in total.';
    if (mb_strlen($reason) < 5) return 'Please give a reason for the extension (at least 5 characters).';
    $conn->begin_transaction();
    // old dates are written to the history FIRST, in the same transaction as the change
    $ok = hr_prob_hist_add($conn, $empId, 'Extended', ['old_start' => $e['probation_start_date'], 'old_end' => $e['probation_end_date'], 'new_end' => $newEnd, 'reason' => $reason, 'remarks' => $remarks !== '' ? $remarks : null]);
    $r = $ok ? hr_exec($conn, "UPDATE hrm_employees SET probation_end_date = ?, confirmation_status = 'Extended' WHERE id = ? AND confirmation_status IN ('In Probation', 'Extended')", 'si', [$newEnd, (int)$empId]) : false;
    if ($r === false || $r < 1) { $conn->rollback(); return 'Could not extend the probation.'; }
    $conn->commit();
    hr_prob_log($conn, 'Probation Extended', $e, hr_fmt_date($e['probation_end_date']) . ' -> ' . hr_fmt_date($newEnd) . '. Reason: ' . $reason);
    return null;
}
// End probation = end of employment (status Terminated; the probation record and history stay)
function hr_prob_end($conn, $empId, $reason, $remarks) {
    $e = hr_prob_get($conn, $empId);
    if (!$e) return 'This employee has no probation.';
    if (!hr_prob_open($e)) return 'Only an employee currently in probation can have the probation ended.';
    $reason = mb_substr(trim($reason), 0, 300); $remarks = mb_substr(trim($remarks), 0, 500);
    if (mb_strlen($reason) < 5) return 'Please give a reason for ending the probation (at least 5 characters).';
    if ($m = hr_change_status($conn, $empId, 'Terminated', 'Probation ended: ' . $reason)) return $m;
    hr_prob_hist_add($conn, $empId, 'Ended', ['old_start' => $e['probation_start_date'], 'old_end' => $e['probation_end_date'], 'reason' => $reason, 'remarks' => $remarks !== '' ? $remarks : null]);
    hr_prob_log($conn, 'Employee Probation Ended', $e, 'Employment ended. Reason: ' . $reason);
    return null;
}
