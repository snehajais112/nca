<?php
// Admin notifications feed (read-only JSON). Same admin session as the other admin pages.
define('DB_JSON_MODE', true);
ini_set('display_errors', '0');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['admin_ok'])) { http_response_code(401); echo json_encode(['success' => false]); exit; }
session_write_close();

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../config/database.php';

$items = [];
$counts = ['enquiries' => 0, 'admissions' => 0];

if (!empty($conn)) {
    if ($r = $conn->query("SELECT COUNT(*) c FROM enquiries WHERE status='New'")) $counts['enquiries'] = (int)$r->fetch_assoc()['c'];
    if ($r = $conn->query("SELECT COUNT(*) c FROM admissions WHERE status='Pending'")) $counts['admissions'] = (int)$r->fetch_assoc()['c'];

    if ($r = $conn->query("SELECT id, name, course, UNIX_TIMESTAMP(created_at) ts FROM enquiries ORDER BY id DESC LIMIT 8")) {
        while ($x = $r->fetch_assoc()) $items[] = [
            'id' => 'enq' . $x['id'], 'type' => 'enquiry', 'title' => 'New enquiry',
            'text' => trim($x['name'] . ($x['course'] ? ' · ' . $x['course'] : '')),
            'ts' => (int)$x['ts'], 'url' => 'enquiries.php?view=' . (int)$x['id']];
    }
    if ($r = $conn->query("SELECT id, full_name, course, status, UNIX_TIMESTAMP(submitted_at) ts FROM admissions ORDER BY id DESC LIMIT 8")) {
        while ($x = $r->fetch_assoc()) $items[] = [
            'id' => 'adm' . $x['id'], 'type' => 'admission',
            'title' => $x['status'] === 'Pending' ? 'Admission awaiting review' : 'Admission ' . $x['status'],
            'text' => trim($x['full_name'] . ' · ' . $x['course']),
            'ts' => (int)$x['ts'], 'url' => 'admissions.php?view=' . (int)$x['id']];
    }
    if ($r = $conn->query("SELECT id, name, UNIX_TIMESTAMP(created_at) ts FROM students ORDER BY id DESC LIMIT 6")) {
        while ($x = $r->fetch_assoc()) $items[] = [
            'id' => 'stu' . $x['id'], 'type' => 'student', 'title' => 'New student registered',
            'text' => $x['name'], 'ts' => (int)$x['ts'], 'url' => 'admissions.php'];
    }

    // ---- v26 HR Phase 1 reminders (derived live from the HR tables, like the items above; no second notification system).
    // Only users who may see the module get them (same rule as hr_can(): no admin_perms in the session = full access).
    try {
        $perms = $_SESSION['admin_perms'] ?? null;
        $can = function ($p) use ($perms) { return !is_array($perms) || in_array($p, $perms, true) || in_array('hr.*', $perms, true); };
        $has = function ($t) use ($conn) { $q = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'"); return $q && $q->num_rows > 0; };
        $day = strtotime('today'); $d0 = date('Y-m-d'); $d3 = date('Y-m-d', strtotime('+3 days')); $d7 = date('Y-m-d', strtotime('+7 days')); $dm14 = date('Y-m-d', strtotime('-14 days')); $dm7 = date('Y-m-d', strtotime('-7 days'));
        if ($can('hr.view') && $can('joining_form.view') && $has('hrm_joining_forms')) {
            if ($r = $conn->query("SELECT id, form_no, full_name, status, UNIX_TIMESTAMP(submitted_at) sts, UNIX_TIMESTAMP(verified_at) vts, UNIX_TIMESTAMP(rejected_at) rts FROM hrm_joining_forms
                                   WHERE status IN ('Submitted', 'Under Review') OR (status IN ('Verified', 'Completed') AND verified_at >= '$dm14') OR (status = 'Rejected' AND rejected_at >= '$dm14') ORDER BY id DESC LIMIT 12")) {
                while ($x = $r->fetch_assoc()) {
                    $map = ['Submitted' => ['Joining form submitted', (int)$x['sts']], 'Under Review' => ['Joining form under review', (int)$x['sts']], 'Verified' => ['Joining form verified', (int)$x['vts']],
                            'Completed' => ['Joining form verified', (int)$x['vts']], 'Rejected' => ['Joining form rejected', (int)$x['rts']]];
                    $m = $map[$x['status']];
                    $items[] = ['id' => 'jf' . $x['id'] . strtolower($x['status'][0]) . $m[1], 'type' => 'hr', 'title' => $m[0], 'text' => $x['form_no'] . ' · ' . $x['full_name'], 'ts' => $m[1] ?: $day, 'url' => 'joining_form.php?id=' . (int)$x['id'] . (in_array($x['status'], ['Submitted', 'Under Review'], true) ? '#verify' : '')];
                }
            }
            if ($r = $conn->query("SELECT id, emp_code, full_name, joining_date FROM hrm_employees WHERE status = 'Joining Pending' AND joining_date BETWEEN '$d0' AND '$d3' ORDER BY joining_date LIMIT 6")) {
                while ($x = $r->fetch_assoc()) $items[] = ['id' => 'jd' . $x['id'] . $x['joining_date'], 'type' => 'hr', 'title' => 'Joining date reminder',
                    'text' => $x['full_name'] . ' joins ' . ($x['joining_date'] === $d0 ? 'today' : date('d M', strtotime($x['joining_date']))), 'ts' => $day, 'url' => 'employee_profile.php?id=' . (int)$x['id'] . '&tab=onboarding'];
            }
        }
        if ($can('hr.view') && $can('probation.view') && $has('hrm_probation_history')) {
            if ($r = $conn->query("SELECT id, emp_code, full_name, probation_end_date FROM hrm_employees WHERE probation_applicable = 1 AND confirmation_status IN ('In Probation', 'Extended')
                                   AND probation_end_date IS NOT NULL AND probation_end_date <= '$d7' AND status IN ('Active', 'Probation', 'Confirmed', 'On Leave', 'Notice Period') ORDER BY probation_end_date LIMIT 8")) {
                while ($x = $r->fetch_assoc()) {
                    $left = (int)floor((strtotime($x['probation_end_date']) - $day) / 86400);
                    $items[] = ['id' => 'pr' . $x['id'] . $x['probation_end_date'] . $d0, 'type' => 'hr', 'title' => $left < 0 ? 'Probation overdue' : ($left === 0 ? 'Probation due today' : 'Probation ending soon'),
                        'text' => $x['full_name'] . ' · ' . ($left < 0 ? abs($left) . ' day(s) overdue' : ($left === 0 ? 'ends today' : 'ends in ' . $left . ' day(s)')), 'ts' => $day, 'url' => 'probation.php?emp=' . (int)$x['id']];
                }
            }
            if ($r = $conn->query("SELECT h.id, h.employee_id, e.full_name, UNIX_TIMESTAMP(h.created_at) ts FROM hrm_probation_history h JOIN hrm_employees e ON e.id = h.employee_id WHERE h.event = 'Confirmed' AND h.created_at >= '$dm7' ORDER BY h.id DESC LIMIT 4")) {
                while ($x = $r->fetch_assoc()) $items[] = ['id' => 'pc' . $x['id'], 'type' => 'hr', 'title' => 'Employee confirmed', 'text' => $x['full_name'], 'ts' => (int)$x['ts'], 'url' => 'probation.php?emp=' . (int)$x['employee_id']];
            }
        }
        if ($can('hr.view') && $can('intern.view') && $has('hrm_interns')) {
            if ($r = $conn->query("SELECT id, intern_code, full_name, end_date FROM hrm_interns WHERE status IN ('Active', 'Extended') AND end_date <= '$d7' ORDER BY end_date LIMIT 8")) {
                while ($x = $r->fetch_assoc()) {
                    $left = (int)floor((strtotime($x['end_date']) - $day) / 86400);
                    $items[] = ['id' => 'ie' . $x['id'] . $x['end_date'] . $d0, 'type' => 'hr', 'title' => $left < 0 ? 'Internship end date passed' : 'Internship ending soon',
                        'text' => $x['full_name'] . ' · ' . ($left < 0 ? abs($left) . ' day(s) overdue' : ($left === 0 ? 'ends today' : 'ends in ' . $left . ' day(s)')), 'ts' => $day, 'url' => 'intern_view.php?id=' . (int)$x['id']];
                }
            }
            if ($r = $conn->query("SELECT h.id, h.intern_id, i.full_name, UNIX_TIMESTAMP(h.created_at) ts FROM hrm_internship_history h JOIN hrm_interns i ON i.id = h.intern_id WHERE h.event = 'Completed' AND h.created_at >= '$dm7' ORDER BY h.id DESC LIMIT 4")) {
                while ($x = $r->fetch_assoc()) $items[] = ['id' => 'ic' . $x['id'], 'type' => 'hr', 'title' => 'Internship completed', 'text' => $x['full_name'], 'ts' => (int)$x['ts'], 'url' => 'intern_view.php?id=' . (int)$x['intern_id'] . '&tab=certificate'];
            }
        }
    } catch (Throwable $ex) { error_log('HR notifications: ' . $ex->getMessage()); }
}
usort($items, fn($a, $b) => $b['ts'] <=> $a['ts']);
echo json_encode(['success' => true, 'counts' => $counts, 'now' => time(), 'items' => array_slice($items, 0, 20)],
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
