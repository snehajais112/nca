<?php
// Admin dashboard JSON API (read-only).
//   ?section=overview                       -> KPI cards + today's overview + recent lists
//   ?section=analytics&range=..&group=..    -> all analytics for the selected period
// Auth: the same admin session used by admin/enquiries.php (no separate login).
define('DB_JSON_MODE', true);
ini_set('display_errors', '0');
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function dash_out($ok, $payload = null, $code = 200) {
    http_response_code($code);
    echo json_encode($ok ? ['success' => true, 'data' => $payload] : ['success' => false, 'message' => $payload],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if (empty($_SESSION['admin_ok'])) dash_out(false, 'Please log in again.', 401);
session_write_close();   // release the session lock; we only read from here on
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') dash_out(false, 'Unable to load dashboard data.', 405);

require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../config/database.php';

class DashInputError extends Exception {}

// ---------- helpers ----------
/** Prepared query -> array of assoc rows. Throws on failure (caught below, never shown to the user). */
function dq($conn, $sql, $types = '', $params = []) {
    $st = $conn->prepare($sql);
    if (!$st) throw new RuntimeException('prepare failed: ' . $conn->error);
    if ($types !== '') $st->bind_param($types, ...$params);
    if (!$st->execute()) { $e = $st->error; $st->close(); throw new RuntimeException('execute failed: ' . $e); }
    $res = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $rows;
}
function dq1($conn, $sql, $types = '', $params = []) { $r = dq($conn, $sql, $types, $params); return $r ? $r[0] : []; }
function ni($v) { return (int)($v ?? 0); }
function nf($v) { return round((float)($v ?? 0), 2); }
function d_add($ymd, $days) { $d = new DateTime($ymd); $d->modify(($days >= 0 ? '+' : '') . $days . ' day'); return $d->format('Y-m-d'); }
function is_ymd($s) {
    if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}

/** Resolve + validate the date filter. Returns [start, end, key, label, days]. */
function dash_range($today, $range, $from, $to) {
    $first = (new DateTime($today))->format('Y-m-01');
    switch ($range) {
        case 'today':      $s = $e = $today; $label = 'Today'; break;
        case 'yesterday':  $s = $e = d_add($today, -1); $label = 'Yesterday'; break;
        case '7d':         $s = d_add($today, -6);  $e = $today; $label = 'Last 7 Days'; break;
        case '15d':        $s = d_add($today, -14); $e = $today; $label = 'Last 15 Days'; break;
        case '30d':        $s = d_add($today, -29); $e = $today; $label = 'Last 30 Days'; break;
        case 'this_month': $s = $first; $e = $today; $label = 'This Month'; break;
        case 'last_month': $s = d_add($first, -1); $s = (new DateTime($s))->format('Y-m-01'); $e = d_add($first, -1); $label = 'Last Month'; break;
        case 'custom':
            if ($from === '' || $to === '') throw new DashInputError('Please choose both a start date and an end date.');
            if (!is_ymd($from) || !is_ymd($to)) throw new DashInputError('Please enter valid dates.');
            if ($from < '2000-01-01' || $to > '2100-12-31') throw new DashInputError('Date is out of the allowed range.');
            if ($from > $to) throw new DashInputError('Start date cannot be after the end date.');
            $s = $from; $e = $to; $label = 'Custom Range';
            break;
        default: throw new DashInputError('Invalid date filter.');
    }
    $days = (int)((new DateTime($s))->diff(new DateTime($e))->days) + 1;
    if ($days > 731) throw new DashInputError('Please choose a range of 2 years or less.');
    return ['start' => $s, 'end' => $e, 'key' => $range, 'label' => $label, 'days' => $days];
}

/** SQL bucket expression for a DATE / TIMESTAMP column (column name comes from our own code, never from input). */
function bucket_expr($col, $group) {
    if ($group === 'week')  return "DATE_SUB(DATE($col), INTERVAL WEEKDAY($col) DAY)";
    if ($group === 'month') return "DATE_FORMAT($col, '%Y-%m-01')";
    return "DATE($col)";
}
/** Continuous bucket keys between start and end (so the chart has no gaps). */
function bucket_keys($start, $end, $group) {
    $keys = [];
    $d = new DateTime($start);
    if ($group === 'week')  { $d->modify('-' . ((int)$d->format('N') - 1) . ' day'); }
    if ($group === 'month') { $d = new DateTime($d->format('Y-m-01')); }
    $stop = new DateTime($end);
    while ($d <= $stop && count($keys) < 800) {
        $keys[] = $d->format('Y-m-d');
        $d->modify($group === 'week' ? '+7 day' : ($group === 'month' ? '+1 month' : '+1 day'));
    }
    return $keys;
}
/** Trend for one metric: $col is a DATE or TIMESTAMP column; $agg is COUNT(*) or SUM(...). */
function dash_trend($conn, $table, $col, $isTs, $agg, $extraWhere, $R, $group, $money = false) {
    $b = bucket_expr($col, $group);
    if ($isTs) { $cond = "$col >= ? AND $col < ?"; $p = [$R['start'] . ' 00:00:00', d_add($R['end'], 1) . ' 00:00:00']; }
    else       { $cond = "$col >= ? AND $col <= ?"; $p = [$R['start'], $R['end']]; }
    $rows = dq($conn, "SELECT $b AS b, $agg AS v FROM $table WHERE $cond" . ($extraWhere ? " AND $extraWhere" : '') . " GROUP BY b", 'ss', $p);
    $map = [];
    foreach ($rows as $r) $map[substr((string)$r['b'], 0, 10)] = $money ? nf($r['v']) : ni($r['v']);
    $labels = bucket_keys($R['start'], $R['end'], $group);
    $values = [];
    foreach ($labels as $k) $values[] = $map[$k] ?? 0;
    return ['labels' => $labels, 'values' => $values, 'total' => array_sum($values)];
}
/** [{label,value}] grouped list, with empty labels renamed and the tail folded into "Others". */
function dash_groups($rows, $emptyLabel, $limit = 12, $money = false) {
    $out = [];
    foreach ($rows as $r) {
        $l = trim((string)($r['k'] ?? ''));
        $out[] = ['label' => $l === '' ? $emptyLabel : $l, 'value' => $money ? nf($r['v']) : ni($r['v'])];
    }
    if (count($out) > $limit) {
        $rest = array_splice($out, $limit - 1);
        $sum = 0; foreach ($rest as $x) $sum += $x['value'];
        $out[] = ['label' => 'Others', 'value' => $money ? round($sum, 2) : $sum];
    }
    return $out;
}
function tsr($R) { return [$R['start'] . ' 00:00:00', d_add($R['end'], 1) . ' 00:00:00']; }

// ---------- overview: KPI + today + recent ----------
function dash_overview($conn, $today) {
    $t0 = $today . ' 00:00:00'; $t1 = d_add($today, 1) . ' 00:00:00';

    $stu = dq1($conn, "SELECT COUNT(*) total FROM students");
    $adm = dq1($conn, "SELECT COUNT(*) total, SUM(status='Pending') pending, SUM(status='Approved') approved, SUM(status='Rejected') rejected,
            SUM(submitted_at >= ? AND submitted_at < ?) today_new, SUM(approved_at >= ? AND approved_at < ?) today_approved FROM admissions",
            'ssss', [$t0, $t1, $t0, $t1]);
    $crs = dq1($conn, "SELECT COUNT(*) total, SUM(is_active = 1) active FROM courses");
    $cer = dq1($conn, "SELECT COUNT(*) total, SUM(status='Active') active, SUM(status='Revoked') revoked, SUM(issued_on = ?) today_issued FROM certificates", 's', [$today]);
    $enq = dq1($conn, "SELECT COUNT(*) total, SUM(status='New') pending, SUM(created_at >= ? AND created_at < ?) today_new FROM enquiries", 'ss', [$t0, $t1]);
    $fee = dq1($conn, "SELECT COALESCE(SUM(CASE WHEN status='Active' THEN amount_paid END),0) total_paid,
            SUM(status='Active' AND payment_date = ?) today_receipts,
            COALESCE(SUM(CASE WHEN status='Active' AND payment_date = ? THEN amount_paid END),0) today_paid FROM fee_receipts", 'ss', [$today, $today]);
    // Outstanding = balance left on each student's latest ACTIVE receipt (receipts are cumulative: previously_paid + amount_paid vs grand_total).
    $latest = "FROM fee_receipts r JOIN (SELECT MAX(id) mid FROM fee_receipts WHERE status='Active' GROUP BY enrollment_no) m ON m.mid = r.id";
    $due = dq1($conn, "SELECT COALESCE(SUM(GREATEST(r.balance_due,0)),0) total_due,
            COALESCE(SUM(CASE WHEN r.payment_date = ? THEN GREATEST(r.balance_due,0) END),0) today_due $latest", 's', [$today]);

    $kpi = [
        'total_students' => ni($stu['total'] ?? 0),
        'total_admissions' => ni($adm['total'] ?? 0), 'pending_admissions' => ni($adm['pending'] ?? 0),
        'approved_admissions' => ni($adm['approved'] ?? 0), 'rejected_admissions' => ni($adm['rejected'] ?? 0),
        'total_courses' => ni($crs['total'] ?? 0), 'active_courses' => ni($crs['active'] ?? 0),
        'total_certificates' => ni($cer['total'] ?? 0), 'active_certificates' => ni($cer['active'] ?? 0), 'revoked_certificates' => ni($cer['revoked'] ?? 0),
        'total_enquiries' => ni($enq['total'] ?? 0), 'pending_enquiries' => ni($enq['pending'] ?? 0),
        'todays_collection' => nf($fee['today_paid'] ?? 0), 'total_collected' => nf($fee['total_paid'] ?? 0), 'total_outstanding' => nf($due['total_due'] ?? 0),
    ];
    $todayBlock = [
        'admissions' => ni($adm['today_new'] ?? 0), 'approved' => ni($adm['today_approved'] ?? 0),
        'enquiries' => ni($enq['today_new'] ?? 0), 'certificates' => ni($cer['today_issued'] ?? 0),
        'receipts' => ni($fee['today_receipts'] ?? 0), 'collection' => nf($fee['today_paid'] ?? 0), 'outstanding' => nf($due['today_due'] ?? 0),
    ];

    $recent = [
        'admissions' => dq($conn, "SELECT student_id, full_name, enrollment_no, course, status, submitted_at FROM admissions ORDER BY id DESC LIMIT 10"),
        'enquiries' => dq($conn, "SELECT id, name, phone, course, status, created_at FROM enquiries ORDER BY id DESC LIMIT 10"),
        'certificates' => dq($conn, "SELECT id, student_name, certificate_no, program, issued_on, status FROM certificates ORDER BY id DESC LIMIT 10"),
        'receipts' => dq($conn, "SELECT receipt_no, student_name, amount_paid, payment_mode, payment_date, status FROM fee_receipts ORDER BY id DESC LIMIT 10"),
    ];
    foreach ($recent['receipts'] as &$r) $r['amount_paid'] = nf($r['amount_paid']);
    unset($r);
    return ['today' => $today, 'kpi' => $kpi, 'today_overview' => $todayBlock, 'recent' => $recent];
}

// ---------- analytics ----------
function dash_analytics($conn, $today, $R, $group) {
    [$ts0, $ts1] = tsr($R);
    $days = $R['days'];

    // Admissions (by submission date)
    $st = dq($conn, "SELECT status k, COUNT(*) v FROM admissions WHERE submitted_at >= ? AND submitted_at < ? GROUP BY status", 'ss', [$ts0, $ts1]);
    $adm = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
    foreach ($st as $r) $adm[$r['k']] = ni($r['v']);
    $admissions = [
        'total' => array_sum($adm), 'pending' => $adm['Pending'], 'approved' => $adm['Approved'], 'rejected' => $adm['Rejected'],
        'trend' => dash_trend($conn, 'admissions', 'submitted_at', true, 'COUNT(*)', '', $R, $group),
        'status' => array_map(function ($k, $v) { return ['label' => $k, 'value' => $v]; }, array_keys($adm), array_values($adm)),
        'by_course' => dash_groups(dq($conn, "SELECT course k, COUNT(*) v FROM admissions WHERE submitted_at >= ? AND submitted_at < ? GROUP BY course ORDER BY v DESC, k", 'ss', [$ts0, $ts1]), 'Not specified'),
    ];

    // Enquiries - statuses used by admin/enquiries.php, plus any other value found in the data
    $known = ['New', 'Contacted', 'Interested', 'Not Interested', 'Converted'];
    $st = dq($conn, "SELECT status k, COUNT(*) v FROM enquiries WHERE created_at >= ? AND created_at < ? GROUP BY status", 'ss', [$ts0, $ts1]);
    $enq = array_fill_keys($known, 0);
    foreach ($st as $r) $enq[$r['k']] = ni($r['v']);
    $statusRows = [];
    foreach ($enq as $k => $v) $statusRows[] = ['label' => $k, 'value' => $v];
    $enquiries = [
        'total' => array_sum($enq), 'statuses' => $statusRows,
        'trend' => dash_trend($conn, 'enquiries', 'created_at', true, 'COUNT(*)', '', $R, $group),
        'by_course' => dash_groups(dq($conn, "SELECT course k, COUNT(*) v FROM enquiries WHERE created_at >= ? AND created_at < ? GROUP BY course ORDER BY v DESC, k", 'ss', [$ts0, $ts1]), 'Not specified'),
    ];

    // Certificates (by issue date)
    $life = dq1($conn, "SELECT COUNT(*) total, SUM(status='Active') active, SUM(status='Revoked') revoked FROM certificates");
    $per = dq1($conn, "SELECT COUNT(*) total, SUM(status='Active') active, SUM(status='Revoked') revoked FROM certificates WHERE issued_on >= ? AND issued_on <= ?", 'ss', [$R['start'], $R['end']]);
    $certificates = [
        'total' => ni($life['total'] ?? 0), 'active' => ni($life['active'] ?? 0), 'revoked' => ni($life['revoked'] ?? 0),
        'issued_period' => ni($per['total'] ?? 0), 'issued_period_revoked' => ni($per['revoked'] ?? 0),
        'trend' => dash_trend($conn, 'certificates', 'issued_on', false, 'COUNT(*)', '', $R, $group),
        'by_program' => dash_groups(dq($conn, "SELECT program k, COUNT(*) v FROM certificates WHERE issued_on >= ? AND issued_on <= ? GROUP BY program ORDER BY v DESC, k", 'ss', [$R['start'], $R['end']]), 'Not specified'),
        'status' => [['label' => 'Active', 'value' => ni($life['active'] ?? 0)], ['label' => 'Revoked', 'value' => ni($life['revoked'] ?? 0)]],
    ];

    // Fees (receipts by payment date; cancelled receipts are never counted as money)
    $f = dq1($conn, "SELECT COALESCE(SUM(CASE WHEN status='Active' THEN amount_paid END),0) total_paid,
            COALESCE(SUM(CASE WHEN status='Active' AND payment_date = ? THEN amount_paid END),0) today_paid,
            COALESCE(SUM(CASE WHEN status='Active' AND payment_date >= ? AND payment_date <= ? THEN amount_paid END),0) period_paid,
            SUM(status='Active' AND payment_date >= ? AND payment_date <= ?) period_receipts,
            SUM(status='Cancelled' AND payment_date >= ? AND payment_date <= ?) period_cancelled
            FROM fee_receipts", 'sssssss', [$today, $R['start'], $R['end'], $R['start'], $R['end'], $R['start'], $R['end']]);
    $due = dq1($conn, "SELECT COALESCE(SUM(GREATEST(r.balance_due,0)),0) d FROM fee_receipts r JOIN (SELECT MAX(id) mid FROM fee_receipts WHERE status='Active' GROUP BY enrollment_no) m ON m.mid = r.id");
    $modeRows = dq($conn, "SELECT payment_mode k, SUM(amount_paid) v, COUNT(*) n FROM fee_receipts WHERE status='Active' AND payment_date >= ? AND payment_date <= ? GROUP BY payment_mode ORDER BY v DESC", 'ss', [$R['start'], $R['end']]);
    $fees = [
        'today' => nf($f['today_paid'] ?? 0), 'period' => nf($f['period_paid'] ?? 0), 'total' => nf($f['total_paid'] ?? 0),
        'outstanding' => nf($due['d'] ?? 0), 'receipts_period' => ni($f['period_receipts'] ?? 0), 'cancelled_period' => ni($f['period_cancelled'] ?? 0),
        'trend' => dash_trend($conn, 'fee_receipts', 'payment_date', false, 'SUM(amount_paid)', "status='Active'", $R, $group, true),
        'modes' => array_map(function ($r) { return ['label' => trim((string)$r['k']) === '' ? 'Not specified' : $r['k'], 'value' => nf($r['v']), 'count' => ni($r['n'])]; }, $modeRows),
        'by_course' => dash_groups(dq($conn, "SELECT course k, SUM(amount_paid) v FROM fee_receipts WHERE status='Active' AND payment_date >= ? AND payment_date <= ? GROUP BY course ORDER BY v DESC, k", 'ss', [$R['start'], $R['end']]), 'Not specified', 12, true),
        'paid_vs_due' => [['label' => 'Collected (all time)', 'value' => nf($f['total_paid'] ?? 0)], ['label' => 'Outstanding (now)', 'value' => nf($due['d'] ?? 0)]],
    ];

    // Courses - rows come from the courses table; counts are matched to receipts/admissions/etc. by the course NAME stored on each record
    $courseRows = dq($conn, "SELECT id, title, is_active FROM courses ORDER BY sort_order, title");
    $cAdm = dq($conn, "SELECT course k, COUNT(*) v FROM admissions WHERE submitted_at >= ? AND submitted_at < ? GROUP BY course", 'ss', [$ts0, $ts1]);
    $cEnq = dq($conn, "SELECT course k, COUNT(*) v FROM enquiries WHERE created_at >= ? AND created_at < ? GROUP BY course", 'ss', [$ts0, $ts1]);
    $cCer = dq($conn, "SELECT program k, COUNT(*) v FROM certificates WHERE issued_on >= ? AND issued_on <= ? GROUP BY program", 'ss', [$R['start'], $R['end']]);
    $cRev = dq($conn, "SELECT course k, SUM(amount_paid) v FROM fee_receipts WHERE status='Active' AND payment_date >= ? AND payment_date <= ? GROUP BY course", 'ss', [$R['start'], $R['end']]);
    $norm = function ($s) { $s = trim((string)$s); return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s); };
    $idx = function ($rows, $money = false) use ($norm) { $m = []; foreach ($rows as $r) { $k = $norm($r['k']); $m[$k] = ($m[$k] ?? 0) + ($money ? (float)$r['v'] : (int)$r['v']); } return $m; };
    $mA = $idx($cAdm); $mE = $idx($cEnq); $mC = $idx($cCer); $mR = $idx($cRev, true);
    $table = []; $used = [];
    $tot = ['admissions' => 0, 'enquiries' => 0, 'certificates' => 0, 'revenue' => 0.0];
    foreach ($courseRows as $c) {
        $k = $norm($c['title']); $used[$k] = true;
        $table[] = ['title' => $c['title'], 'active' => (int)$c['is_active'] === 1, 'admissions' => $mA[$k] ?? 0, 'enquiries' => $mE[$k] ?? 0, 'certificates' => $mC[$k] ?? 0, 'revenue' => round($mR[$k] ?? 0, 2)];
    }
    foreach ($table as $r) { $tot['admissions'] += $r['admissions']; $tot['enquiries'] += $r['enquiries']; $tot['certificates'] += $r['certificates']; $tot['revenue'] += $r['revenue']; }
    $other = [
        'admissions' => $admissions['total'] - $tot['admissions'], 'enquiries' => $enquiries['total'] - $tot['enquiries'],
        'certificates' => $certificates['issued_period'] - $tot['certificates'], 'revenue' => round($fees['period'] - $tot['revenue'], 2),
    ];
    $hasOther = $other['admissions'] > 0 || $other['enquiries'] > 0 || $other['certificates'] > 0 || $other['revenue'] > 0.004;
    $cs = dq1($conn, "SELECT COUNT(*) total, SUM(is_active = 1) active FROM courses");
    $courses = [
        'total' => ni($cs['total'] ?? 0), 'active' => ni($cs['active'] ?? 0), 'inactive' => ni($cs['total'] ?? 0) - ni($cs['active'] ?? 0),
        'table' => $table, 'other' => $hasOther ? $other : null,
    ];

    // Students - registrations by created_at; course-wise = students who submitted an admission form for that course (all time)
    $sl = dq1($conn, "SELECT COUNT(*) total, SUM(created_at >= ? AND created_at < ?) new_period FROM students", 'ss', [$ts0, $ts1]);
    $en = dq1($conn, "SELECT COUNT(*) c FROM admissions WHERE status='Approved'");
    $students = [
        'total' => ni($sl['total'] ?? 0), 'new_period' => ni($sl['new_period'] ?? 0), 'enrolled' => ni($en['c'] ?? 0),
        'trend' => dash_trend($conn, 'students', 'created_at', true, 'COUNT(*)', '', $R, $group),
        'by_course' => dash_groups(dq($conn, "SELECT course k, COUNT(*) v FROM admissions GROUP BY course ORDER BY v DESC, k"), 'Not specified'),
    ];

    return [
        'range' => ['key' => $R['key'], 'label' => $R['label'], 'start' => $R['start'], 'end' => $R['end'], 'days' => $days],
        'group' => $group,
        'admissions' => $admissions, 'enquiries' => $enquiries, 'certificates' => $certificates,
        'fees' => $fees, 'courses' => $courses, 'students' => $students,
    ];
}

// ---------- dispatch ----------
try {
    $section = (string)($_GET['section'] ?? '');
    $t = dq1($conn, "SELECT CURDATE() d");
    $today = (string)($t['d'] ?? date('Y-m-d'));   // the database's date is "today" everywhere

    if ($section === 'overview') dash_out(true, dash_overview($conn, $today));

    if ($section === 'analytics') {
        $R = dash_range($today, (string)($_GET['range'] ?? '30d'), trim((string)($_GET['from'] ?? '')), trim((string)($_GET['to'] ?? '')));
        $group = (string)($_GET['group'] ?? 'day');
        if (!in_array($group, ['day', 'week', 'month'], true)) throw new DashInputError('Invalid grouping.');
        if ($group === 'day' && $R['days'] > 120) $group = 'week';   // keep charts readable; the response reports the grouping actually used
        dash_out(true, dash_analytics($conn, $today, $R, $group));
    }
    dash_out(false, 'Unable to load dashboard data.', 400);
} catch (DashInputError $e) {
    dash_out(false, $e->getMessage(), 400);
} catch (Throwable $e) {
    error_log('dashboard api: ' . $e->getMessage());
    dash_out(false, 'Unable to load dashboard data.', 500);
}
