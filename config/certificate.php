<?php
// Certificate helpers (used by admin/certificates.php, verify.php, certificate.php)
require_once __DIR__ . '/site.php';

const CERT_PREFIX = 'NCA-CERT-';   // certificate number: NCA-CERT-2026-0001
const VERIFY_PREFIX = 'NCA-VR-';   // verification id:    NCA-VR-8F2C1A9D
const ENROLL_PREFIX = 'NCA-ENR-';  // OLD enrollment format NCA-ENR-2026-0001 (still readable; new ones are NCA/2026/PY/0002)
const ENROLL_BRAND  = 'NCA';       // new enrollment format: NCA/<year>/<course code>/<serial>

// type => [line printed under "CERTIFICATE", sentence template]
function cert_types() {
    return [
        'Internship'        => ['line' => 'OF INTERNSHIP', 'text' => 'has completed their internship as a'],
        'Course Completion' => ['line' => 'OF COMPLETION', 'text' => 'has successfully completed the course'],
        'Training'          => ['line' => 'OF TRAINING',   'text' => 'has successfully completed the training program'],
    ];
}

// Course Completion uses the landscape blue & gold design; every other type keeps the portrait template.
function cert_layout($type) { return $type === 'Course Completion' ? 'landscape' : 'portrait'; }

// 2026-06-01 .. 2026-11-30 -> "6 Months" (under a month -> "N Days")
function cert_duration($start, $end) {
    $a = strtotime((string)$start); $b = strtotime((string)$end);
    if (!$a || !$b || $b < $a) return '';
    $days = (int)round(($b - $a) / 86400) + 1;
    $m = (int)round($days / 30.4375);
    if ($m < 1) return $days . ($days === 1 ? ' Day' : ' Days');
    return $m . ($m === 1 ? ' Month' : ' Months');
}

function cert_date($d) {           // 2026-06-01 -> 1 June 2026
    $t = strtotime((string)$d);
    return $t ? date('j F Y', $t) : '';
}

function cert_valid_date($d) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function cert_next_number($conn, $prefixBase, $year) {
    $like = $prefixBase . $year . '-%';
    $st = $conn->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(certificate_no, '-', -1) AS UNSIGNED)) FROM certificates WHERE certificate_no LIKE ?");
    $n = 0;
    if ($st) {
        $st->bind_param('s', $like);
        $st->execute();
        $st->bind_result($max);
        if ($st->fetch()) $n = (int)$max;
        $st->close();
    }
    return $prefixBase . $year . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}

// Course title -> short code used inside the enrollment number (NCA/2026/PY/0002).
// Edit / add lines here to change a code. Unknown courses get a code made from the first letters of the title.
function course_code($title) {
    $map = [
        'full stack developer'       => 'FS',
        'mern stack developer'       => 'MN',
        'python full stack'          => 'PF',
        'advanced digital marketing' => 'DM',
        'digital marketing'          => 'DM',
        'data analytics using python'=> 'DA',
        'data analytics'             => 'DA',
        'data science'               => 'DS',
        'python training course'     => 'PY',
        'python'                     => 'PY',
        'mobile app development'     => 'MA',
        'web development'            => 'WD',
        'web designing'              => 'WD',
        'cyber security'             => 'CS',
    ];
    $t = strtolower(trim(preg_replace('/\s+/', ' ', (string)$title)));
    if (isset($map[$t])) return $map[$t];
    $skip = ['using', 'and', 'of', 'the', 'in', 'for', 'with', 'course', 'training', 'advanced', 'basic', 'a'];
    $code = '';
    foreach (preg_split('/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if (in_array($w, $skip, true)) continue;
        $code .= strtoupper($w[0]);
        if (strlen($code) >= 3) break;
    }
    if (strlen($code) < 2) $code = strtoupper(substr(preg_replace('/[^a-z0-9]/', '', $t) . 'XX', 0, 2));
    return $code;
}

// One shared serial per year (across all courses and interns): NCA/2026/PY/0002, NCA/2026/INT/0003, NCA/2026/WD/0004 ...
// Enrollment numbers come from admissions (approved students) and certificates. The old NCA-ENR-2026-0001
// numbers are counted too, so the serial never repeats after switching format.
function cert_next_enrollment($conn, $year, $course = '', $intern = false) {
    $n = 0;
    $patterns = [
        [ENROLL_BRAND . '/' . $year . '/%', '/'],
        [ENROLL_PREFIX . $year . '-%',      '-'],
    ];
    foreach (['certificates' => 'enrollment_id', 'admissions' => 'enrollment_no'] as $table => $col) {
        foreach ($patterns as [$like, $sep]) {
            $st = $conn->prepare("SELECT MAX(CAST(SUBSTRING_INDEX($col, '$sep', -1) AS UNSIGNED)) FROM $table WHERE $col LIKE ?");
            if (!$st) continue;
            $st->bind_param('s', $like);
            $st->execute();
            $st->bind_result($max);
            if ($st->fetch()) $n = max($n, (int)$max);
            $st->close();
        }
    }
    // interns -> INT (NCA/2026/INT/0005); students -> code of their course; unknown -> GN
    $code = $intern ? 'INT' : ($course !== '' ? course_code($course) : 'GN');
    return ENROLL_BRAND . '/' . $year . '/' . $code . '/' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}

function cert_new_verification_id() {
    return VERIFY_PREFIX . strtoupper(bin2hex(random_bytes(4)));
}

// User input -> normalized code. "8f2c1a9d" becomes NCA-VR-8F2C1A9D
function cert_normalize_code($raw) {
    $c = strtoupper(trim((string)$raw));
    $c = preg_replace('/[\s_]+/', '-', $c);
    $c = preg_replace('/[^A-Z0-9\-]/', '', $c);
    if (preg_match('/^[0-9A-F]{8}$/', $c)) $c = VERIFY_PREFIX . $c;
    return substr($c, 0, 40);
}

function cert_find($conn, $code) {
    $st = $conn->prepare("SELECT * FROM certificates WHERE certificate_no = ? OR verification_id = ? LIMIT 1");
    if (!$st) return null;
    $st->bind_param('ss', $code, $code);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

function cert_find_by_vid($conn, $vid) {
    $st = $conn->prepare("SELECT * FROM certificates WHERE verification_id = ? LIMIT 1");
    if (!$st) return null;
    $st->bind_param('s', $vid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

function cert_verify_url($vid)  { return app_base_url() . '/verify.php?code=' . rawurlencode($vid); }
function cert_view_url($vid)    { return app_base_url() . '/certificate.php?v=' . rawurlencode($vid); }

// Brute-force protection for the public verify form: max 30 lookups / 10 minutes per IP
function cert_rate_limited($conn) {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $st = $conn->prepare("SELECT COUNT(*) FROM certificate_lookups WHERE ip = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)");
    if (!$st) return false;
    $st->bind_param('s', $ip);
    $st->execute();
    $st->bind_result($cnt);
    $st->fetch();
    $st->close();
    if ((int)$cnt >= 30) return true;
    $ins = $conn->prepare("INSERT INTO certificate_lookups (ip) VALUES (?)");
    if ($ins) { $ins->bind_param('s', $ip); $ins->execute(); $ins->close(); }
    if (mt_rand(1, 50) === 1) $conn->query("DELETE FROM certificate_lookups WHERE created_at < (NOW() - INTERVAL 1 DAY)");
    return false;
}
