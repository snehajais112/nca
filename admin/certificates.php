<?php
// Admin: issue / manage certificates. Login is shared with enquiries.php
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/certificate.php';

if (!isset($_SESSION['admin_ok'])) {
    header('Location: enquiries.php');
    exit;
}
$csrf = $_SESSION['csrf'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function wa_number($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (strlen($d) === 10) $d = '91' . $d;
    return $d;
}
function cq($conn, $sql, $types = '', $params = []) {
    $st = $conn->prepare($sql);
    if (!$st) return false;
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    return $st->get_result();
}

$TYPES = cert_types();
$today = date('Y-m-d');

// ---------- Form helpers ----------
function blank_form($today) {
    return ['student_name' => '', 'cert_type' => 'Internship', 'program' => '', 'start_date' => '', 'end_date' => $today,
            'issued_on' => $today, 'enrollment_id' => '', 'student_email' => '', 'student_phone' => '', 'admin_note' => ''];
}
function read_form($today) {
    $f = blank_form($today);
    foreach ($f as $k => $v) $f[$k] = trim((string)($_POST[$k] ?? ''));
    return $f;
}
function validate_form($f, $TYPES) {
    $err = [];
    $len = function ($s) { return mb_strlen($s, 'UTF-8'); };
    if ($len($f['student_name']) < 2 || $len($f['student_name']) > 120) $err[] = 'Student name must be 2-120 characters.';
    if (!isset($TYPES[$f['cert_type']])) $err[] = 'Select a valid certificate type.';
    if ($len($f['program']) < 2 || $len($f['program']) > 150) $err[] = 'Program / role must be 2-150 characters.';
    foreach (['start_date' => 'Start date', 'end_date' => 'End date', 'issued_on' => 'Issue date'] as $k => $lbl) {
        if (!cert_valid_date($f[$k])) $err[] = $lbl . ' is not a valid date.';
    }
    if (!$err && $f['end_date'] < $f['start_date']) $err[] = 'End date cannot be before the start date.';
    if ($len($f['enrollment_id']) > 40) $err[] = 'Enrollment ID is too long.';
    if (!preg_match('/^[A-Za-z0-9\-\/_ ]*$/', $f['enrollment_id'])) $err[] = 'Enrollment ID can contain only letters, numbers, - / _ and spaces.';
    if ($f['student_email'] !== '' && (!filter_var($f['student_email'], FILTER_VALIDATE_EMAIL) || $len($f['student_email']) > 150)) $err[] = 'Enter a valid student email or leave it empty.';
    if ($f['student_phone'] !== '' && !preg_match('/^[0-9+\-\s()]{8,20}$/', $f['student_phone'])) $err[] = 'Enter a valid student phone or leave it empty.';
    if ($len($f['admin_note']) > 255) $err[] = 'Note is too long (max 255).';
    return $err;
}

$formErrors = [];
$form = blank_form($today);
$editId = (int)($_GET['edit'] ?? 0);
$enrollGiven = trim((string)($_GET['enroll'] ?? ''));
$enrollMsg = '';
if ($enrollGiven !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {   // opened from the Admissions page: fill the form from the approved admission
    $ar = cq($conn, "SELECT a.enrollment_no, a.full_name, a.course, DATE(a.approved_at) ap, s.email, s.phone FROM admissions a JOIN students s ON s.id = a.student_id WHERE a.enrollment_no = ? AND a.status = 'Approved'", 's', [$enrollGiven]);
    $ad = $ar ? $ar->fetch_assoc() : null;
    if ($ad) {
        $form['enrollment_id'] = $ad['enrollment_no']; $form['student_name'] = $ad['full_name']; $form['program'] = $ad['course'];
        $form['student_email'] = (string)$ad['email']; $form['student_phone'] = (string)$ad['phone'];
        $form['cert_type'] = 'Course Completion';
        if ($ad['ap']) $form['start_date'] = $ad['ap'];
    } else {
        $form['enrollment_id'] = mb_substr($enrollGiven, 0, 40);
        $enrollMsg = 'No approved admission found for ' . $enrollGiven . '. You can still fill the details manually.';
    }
}

// HR > Interns hook (v26): certificates.php?intern=ID fills the form for a COMPLETED intern (Enrollment ID = the intern code, so HR can find the certificate again)
$internGiven = (int)($_GET['intern'] ?? 0);
if ($internGiven > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $ir = cq($conn, "SELECT intern_code, full_name, email, phone, internship_role, start_date, end_date, completion_date, status FROM hrm_interns WHERE id = ?", 'i', [$internGiven]);
    $ix = $ir ? $ir->fetch_assoc() : null;
    if ($ix && $ix['status'] === 'Completed') {
        $form['enrollment_id'] = $ix['intern_code']; $form['student_name'] = $ix['full_name']; $form['program'] = $ix['internship_role']; $form['cert_type'] = 'Internship';
        $form['student_email'] = (string)$ix['email']; $form['student_phone'] = (string)$ix['phone'];
        $form['start_date'] = (string)$ix['start_date']; $form['end_date'] = (string)($ix['completion_date'] ?: $ix['end_date']);
    } else {
        $enrollMsg = 'Certificates can be issued only for interns whose internship is Completed (HR > Interns).';
    }
}

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Invalid request token.');
    }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'issue') {
        $form = read_form($today);
        $formErrors = validate_form($form, $TYPES);
        if (!$formErrors) {
            $year = date('Y', strtotime($form['issued_on']));
            $newId = 0;
            for ($try = 0; $try < 5; $try++) {
                $no  = cert_next_number($conn, CERT_PREFIX, $year);
                $vid = cert_new_verification_id();
                $enr = $form['enrollment_id'] !== '' ? $form['enrollment_id'] : cert_next_enrollment($conn, $year, (string)$form['program'], $form['cert_type'] === 'Internship');
                $email = $form['student_email'] === '' ? null : $form['student_email'];
                $phone = $form['student_phone'] === '' ? null : $form['student_phone'];
                $note  = $form['admin_note'] === '' ? null : $form['admin_note'];
                $st = $conn->prepare("INSERT INTO certificates (certificate_no, verification_id, enrollment_id, student_name, cert_type, program, start_date, end_date, issued_on, student_email, student_phone, admin_note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
                if (!$st) { $formErrors[] = 'Database error. Please try again.'; break; }
                $st->bind_param('ssssssssssss', $no, $vid, $enr, $form['student_name'], $form['cert_type'], $form['program'], $form['start_date'], $form['end_date'], $form['issued_on'], $email, $phone, $note);
                if ($st->execute()) { $newId = (int)$conn->insert_id; break; }
                if ($st->errno !== 1062) { error_log('Certificate insert failed: ' . $st->error); $formErrors[] = 'Could not save the certificate. Please try again.'; break; }
            }
            if ($newId) {
                $_SESSION['flash_cert'] = ['ok', 'Certificate issued successfully. Share the link below with the student.'];
                header('Location: certificates.php?view=' . $newId);
                exit;
            }
            if (!$formErrors) $formErrors[] = 'Could not generate a unique certificate number. Please try again.';
        }
    } elseif ($action === 'update' && $id) {
        $form = read_form($today);
        $formErrors = validate_form($form, $TYPES);
        if (!$formErrors) {
            $email = $form['student_email'] === '' ? null : $form['student_email'];
            $phone = $form['student_phone'] === '' ? null : $form['student_phone'];
            $note  = $form['admin_note'] === '' ? null : $form['admin_note'];
            $enr   = $form['enrollment_id'];
            if ($enr === '') { $r = cq($conn, "SELECT enrollment_id FROM certificates WHERE id=?", 'i', [$id]); $rw = $r ? $r->fetch_assoc() : null; $enr = $rw ? $rw['enrollment_id'] : ''; }
            $st = $conn->prepare("UPDATE certificates SET student_name=?, cert_type=?, program=?, start_date=?, end_date=?, issued_on=?, enrollment_id=?, student_email=?, student_phone=?, admin_note=? WHERE id=?");
            $st->bind_param('ssssssssssi', $form['student_name'], $form['cert_type'], $form['program'], $form['start_date'], $form['end_date'], $form['issued_on'], $enr, $email, $phone, $note, $id);
            $st->execute();
            $_SESSION['flash_cert'] = ['ok', 'Certificate updated.'];
            header('Location: certificates.php?view=' . $id);
            exit;
        }
        $editId = $id;
    } elseif ($action === 'revoke' && $id) {
        $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255, 'UTF-8');
        $st = $conn->prepare("UPDATE certificates SET status='Revoked', revoke_reason=? WHERE id=?");
        $st->bind_param('si', $reason, $id);
        $st->execute();
        $_SESSION['flash_cert'] = ['ok', 'Certificate revoked. It now shows as invalid on the verification page.'];
        header('Location: ' . (($_POST['back'] ?? '') === 'view' ? 'certificates.php?view=' . $id : 'certificates.php'));
        exit;
    } elseif ($action === 'reinstate' && $id) {
        $st = $conn->prepare("UPDATE certificates SET status='Active', revoke_reason=NULL WHERE id=?");
        $st->bind_param('i', $id);
        $st->execute();
        $_SESSION['flash_cert'] = ['ok', 'Certificate is active again.'];
        header('Location: ' . (($_POST['back'] ?? '') === 'view' ? 'certificates.php?view=' . $id : 'certificates.php'));
        exit;
    } elseif ($action === 'delete' && $id) {
        $st = $conn->prepare("DELETE FROM certificates WHERE id=?");
        $st->bind_param('i', $id);
        $st->execute();
        $_SESSION['flash_cert'] = ['ok', 'Certificate deleted permanently.'];
        header('Location: certificates.php');
        exit;
    }
}

$flash = $_SESSION['flash_cert'] ?? null;
unset($_SESSION['flash_cert']);

// ---------- Filters ----------
$q      = trim((string)($_GET['q'] ?? ''));
$fstat  = (string)($_GET['status'] ?? '');
$ftype  = (string)($_GET['type'] ?? '');
$where = []; $types = ''; $params = [];
if ($q !== '') {
    $where[] = "(student_name LIKE ? OR certificate_no LIKE ? OR verification_id LIKE ? OR enrollment_id LIKE ? OR program LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like); $types .= 'sssss';
}
if (in_array($fstat, ['Active', 'Revoked'], true)) { $where[] = "status = ?"; $params[] = $fstat; $types .= 's'; }
if (isset($TYPES[$ftype])) { $where[] = "cert_type = ?"; $params[] = $ftype; $types .= 's'; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ---------- CSV export ----------
if (isset($_GET['export'])) {
    $res = cq($conn, "SELECT certificate_no, verification_id, enrollment_id, student_name, cert_type, program, start_date, end_date, issued_on, student_email, student_phone, status, admin_note, created_at FROM certificates $whereSql ORDER BY id DESC", $types, $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="certificates-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Certificate No', 'Verification ID', 'Enrollment ID', 'Student', 'Type', 'Program', 'Start', 'End', 'Issued On', 'Email', 'Phone', 'Status', 'Note', 'Created']);
    while ($res && ($r = $res->fetch_row())) {
        foreach ($r as $k => $v) if (is_string($v) && preg_match('/^[=+\-@]/', $v)) $r[$k] = "'" . $v;   // block spreadsheet formula injection
        fputcsv($out, $r);
    }
    exit;
}

// ---------- Single certificate (view / edit) ----------
$viewId = (int)($_GET['view'] ?? 0);
$row = null;
if ($viewId) {
    $r = cq($conn, "SELECT * FROM certificates WHERE id=?", 'i', [$viewId]);
    $row = $r ? $r->fetch_assoc() : null;
}
$editRow = null;
if ($editId) {
    $r = cq($conn, "SELECT * FROM certificates WHERE id=?", 'i', [$editId]);
    $editRow = $r ? $r->fetch_assoc() : null;
    if ($editRow && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        foreach ($form as $k => $v) $form[$k] = (string)($editRow[$k] ?? '');
    }
}

// ---------- Stats + list ----------
$stats = ['total' => 0, 'active' => 0, 'revoked' => 0, 'month' => 0];
$rs = $conn->query("SELECT COUNT(*) t, SUM(status='Active') a, SUM(status='Revoked') r, SUM(DATE_FORMAT(issued_on,'%Y-%m') = DATE_FORMAT(CURDATE(),'%Y-%m')) m FROM certificates");
if ($rs && ($sr = $rs->fetch_assoc())) { $stats = ['total' => (int)$sr['t'], 'active' => (int)$sr['a'], 'revoked' => (int)$sr['r'], 'month' => (int)$sr['m']]; }

$perPage = 15;
$page = max(1, (int)($_GET['page'] ?? 1));
$cr = cq($conn, "SELECT COUNT(*) c FROM certificates $whereSql", $types, $params);
$filtered = $cr ? (int)$cr->fetch_assoc()['c'] : 0;
$pages = max(1, (int)ceil($filtered / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$list = cq($conn, "SELECT * FROM certificates $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset", $types, $params);

$qs = $_GET; unset($qs['view'], $qs['edit'], $qs['page'], $qs['export']);
$nextEnr = cert_next_enrollment($conn, date('Y'), '', true);
$showForm = !$viewId && (!$stats['total'] || $formErrors || $editRow || isset($_GET['new']) || $enrollGiven !== '' || $internGiven > 0);

function form_html($f, $TYPES, $csrf, $action, $id, $nextEnr) { ?>
    <form method="post" class="cform" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <?php if ($id): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>
        <div class="fgrid">
            <div class="f2"><label>Enrollment Number</label><input name="enrollment_id" list="enrList" value="<?= e($f['enrollment_id']) ?>" maxlength="40" placeholder="Type or pick an enrollment number - student details fill in automatically">
                <p class="hint enr-msg" style="margin-top:4px">Leave empty to auto-create one, e.g. <?= e($nextEnr) ?> for interns (Internship &rarr; INT; other types use the course code) - for people not admitted through the website. The student will see this certificate in their dashboard under this enrollment number.</p></div>
            <div class="f2"><label>Student Name *</label><input name="student_name" value="<?= e($f['student_name']) ?>" maxlength="120" required placeholder="As it should be printed on the certificate"></div>
            <div><label>Certificate Type *</label>
                <select name="cert_type"><?php foreach ($TYPES as $k => $t): ?><option value="<?= e($k) ?>" <?= $f['cert_type'] === $k ? 'selected' : '' ?>><?= e($k) ?> (<?= e($t['line']) ?>)</option><?php endforeach; ?></select></div>
            <div class="f2"><label>Program / Role *</label><input name="program" value="<?= e($f['program']) ?>" maxlength="150" required placeholder="e.g. Full Stack Development"></div>
            <div><label>Start Date *</label><input type="date" name="start_date" value="<?= e($f['start_date']) ?>" required></div>
            <div><label>End Date *</label><input type="date" name="end_date" value="<?= e($f['end_date']) ?>" required></div>
            <div><label>Issue Date *</label><input type="date" name="issued_on" value="<?= e($f['issued_on']) ?>" required></div>
            <div><label>Student Email</label><input type="email" name="student_email" value="<?= e($f['student_email']) ?>" maxlength="150" placeholder="Optional (not shown publicly)"></div>
            <div><label>Student Phone</label><input type="tel" name="student_phone" value="<?= e($f['student_phone']) ?>" maxlength="20" placeholder="Optional - for WhatsApp share"></div>
            <div class="f2"><label>Internal Note</label><input name="admin_note" value="<?= e($f['admin_note']) ?>" maxlength="255" placeholder="Optional (admin only)"></div>
        </div>
        <p class="hint">Certificate Number and Verification ID are generated automatically and cannot be edited.</p>
        <p style="margin-top:12px"><button class="btn" type="submit"><?= $action === 'issue' ? 'Issue Certificate' : 'Save Changes' ?></button>
        <?php if ($action === 'update'): ?><a class="btn alt" href="certificates.php?view=<?= (int)$id ?>">Cancel</a><?php endif; ?></p>
    </form>
<?php }

$badge = ['Active' => '#16a34a', 'Revoked' => '#b91c1c'];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Certificates - NCA IT Solution Admin</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,Arial,sans-serif;background:#f6f1f2;color:#2b1016;font-size:14px}
a{color:inherit;text-decoration:none}
.top{background:#57091c;color:#fff;padding:14px 22px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.top b{color:#ffd27d;font-size:17px}.top a{color:#ffd27d;font-size:13px;margin-left:14px}
.wrap{max-width:1150px;margin:0 auto;padding:20px 16px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:16px}
.stat{background:#fff;border-radius:10px;padding:12px 14px;border-left:4px solid #57091c;box-shadow:0 2px 6px rgba(0,0,0,.05)}
.stat small{color:#777;font-size:11px}.stat div{font-size:22px;font-weight:700}
.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
.filters input,.filters select,.cform input,.cform select,.rev input{padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px;background:#fff;width:100%}
.filters input{flex:1;min-width:190px;width:auto}.filters select{width:auto}
.btn{display:inline-block;padding:9px 16px;border:0;border-radius:20px;background:#57091c;color:#ffd27d;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-align:center}
.btn.alt{background:#fff;color:#57091c;border:1px solid #57091c}
.btn.danger{background:#b91c1c;color:#fff}.btn.green{background:#16a34a;color:#fff}.btn.blue{background:#57091c;color:#ffd27d}.btn.amber{background:#d97706;color:#fff}
.card{background:#fff;border-radius:10px;box-shadow:0 2px 6px rgba(0,0,0,.05);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:900px}
th{background:#57091c;color:#ffd27d;text-align:left;padding:11px 12px;font-size:12px}
td{padding:10px 12px;border-bottom:1px solid #f0e6e8;font-size:13px;vertical-align:middle}
tr:hover td{background:#fdf8f9}
.pill{color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600;white-space:nowrap}
.acts{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.acts .btn{padding:6px 11px;font-size:11px}
.acts form{display:inline}
.flash{padding:10px 14px;border-radius:8px;margin-bottom:14px;background:#e7f7ec;color:#14612b}
.flash.err{background:#fde8e8;color:#9b1c1c}
.pager{display:flex;gap:6px;justify-content:center;margin-top:14px;flex-wrap:wrap}
.pager a,.pager span{padding:6px 12px;border-radius:6px;background:#fff;border:1px solid #d9c9cc;font-size:12px}
.pager .cur{background:#57091c;color:#ffd27d;border-color:#57091c}
.empty{padding:34px;text-align:center;color:#888}
.panel{background:#fff;border-radius:12px;padding:20px;box-shadow:0 2px 6px rgba(0,0,0,.05);margin-bottom:18px}
.panel h2{color:#57091c;font-size:17px;margin-bottom:12px}
.fgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.fgrid .f2{grid-column:span 2}
.cform label,.rev label{display:block;font-size:12px;font-weight:600;color:#57091c;margin:0 0 4px}
.hint{font-size:12px;color:#888;margin-top:10px}
.grid{display:grid;grid-template-columns:150px 1fr;gap:8px 12px;margin-bottom:16px}
.grid dt{color:#777;font-size:12px}.grid dd{font-weight:500;word-break:break-word}
.linkbox{background:#faf4f5;border:1px dashed #d9c9cc;border-radius:8px;padding:9px 12px;font-size:12px;word-break:break-all;margin-bottom:8px}
.rev{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-top:8px}.rev>div{flex:1;min-width:200px}
details.newc>summary{cursor:pointer;font-weight:700;color:#57091c;font-size:15px;list-style:none}
details.newc>summary::-webkit-details-marker{display:none}
details.newc[open]>summary{margin-bottom:14px}
@media(max-width:760px){.fgrid{grid-template-columns:1fr}.fgrid .f2{grid-column:auto}.grid{grid-template-columns:110px 1fr}}
</style><link rel="stylesheet" href="assets/admin-common.css?v=15"><script src="assets/notify.js?v=15" defer></script></head><body>

<div class="top">
    <b>NCA IT Solution &middot; Admin</b>
    <div><a href="index.php">Dashboard</a><a href="enquiries.php">Enquiries</a><a href="admissions.php">Admissions</a><a href="courses.php">Courses</a><a href="certificates.php" style="border-bottom:2px solid #ffd27d;padding-bottom:2px">Certificates</a><a href="receipts.php">Receipts</a><a href="idcards.php">ID Cards</a><?php if (!isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms']) || in_array('hr.view', $_SESSION['admin_perms'], true)): ?><a href="hr.php" title="HR Management">HR</a><?php endif; ?><a href="settings.php">Settings</a><a href="../index.php" target="_blank">View Website</a><a href="enquiries.php?logout=1">Logout</a></div>
</div>

<div class="wrap">
<?php if ($enrollMsg): ?><div class="flash err"><?= e($enrollMsg) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="flash <?= $flash[0] === 'ok' ? '' : 'err' ?>"><?= e($flash[1]) ?></div><?php endif; ?>

<?php if ($viewId && !$row): ?>
    <div class="flash err">Certificate not found.</div>
<?php endif; ?>

<?php if ($row): ?>
    <?php
        $vUrl = cert_verify_url($row['verification_id']);
        $cUrl = cert_view_url($row['verification_id']);
        $waText = 'Hello ' . $row['student_name'] . ', your NCA IT Solution certificate (' . $row['certificate_no'] . ') is ready. View & download: ' . $cUrl . ' | Verify anytime: ' . $vUrl;
    ?>
    <p style="margin-bottom:12px"><a class="btn alt" href="certificates.php">&larr; All certificates</a></p>
    <div class="panel" style="max-width:820px">
        <h2>Certificate <?= e($row['certificate_no']) ?> <span class="pill" style="background:<?= $badge[$row['status']] ?? '#999' ?>;margin-left:6px"><?= e($row['status']) ?></span></h2>
        <dl class="grid">
            <dt>Student</dt><dd><?= e($row['student_name']) ?></dd>
            <dt>Type</dt><dd><?= e($row['cert_type']) ?></dd>
            <dt>Program / Role</dt><dd><?= e($row['program']) ?></dd>
            <dt>Duration</dt><dd><?= e(cert_date($row['start_date'])) ?> &ndash; <?= e(cert_date($row['end_date'])) ?></dd>
            <dt>Issue Date</dt><dd><?= e(cert_date($row['issued_on'])) ?></dd>
            <dt>Certificate No.</dt><dd><?= e($row['certificate_no']) ?></dd>
            <dt>Enrollment ID</dt><dd><?= e($row['enrollment_id']) ?></dd>
            <dt>Verification ID</dt><dd><?= e($row['verification_id']) ?></dd>
            <dt>Email</dt><dd><?= $row['student_email'] ? '<a href="mailto:' . e($row['student_email']) . '">' . e($row['student_email']) . '</a>' : '-' ?></dd>
            <dt>Phone</dt><dd><?= e($row['student_phone'] ?: '-') ?></dd>
            <dt>Note</dt><dd><?= e($row['admin_note'] ?: '-') ?></dd>
            <?php if ($row['status'] === 'Revoked'): ?><dt>Revoke reason</dt><dd><?= e($row['revoke_reason'] ?: '-') ?></dd><?php endif; ?>
        </dl>

        <div class="acts" style="margin-bottom:14px">
            <a class="btn blue" href="../certificate.php?v=<?= e(rawurlencode($row['verification_id'])) ?>" target="_blank" rel="noopener">View / Download Certificate</a>
            <a class="btn alt" href="../verify.php?code=<?= e(rawurlencode($row['certificate_no'])) ?>" target="_blank" rel="noopener">Open Verification Page</a>
            <a class="btn alt" href="certificates.php?edit=<?= (int)$row['id'] ?>">Edit</a>
            <?php if ($row['student_phone']): ?><a class="btn green" target="_blank" rel="noopener" href="https://wa.me/<?= e(wa_number($row['student_phone'])) ?>?text=<?= rawurlencode($waText) ?>">Send on WhatsApp</a><?php endif; ?>
            <?php if ($row['student_email']): ?><a class="btn alt" href="mailto:<?= e($row['student_email']) ?>?subject=<?= rawurlencode('Your NCA IT Solution certificate') ?>&body=<?= rawurlencode($waText) ?>">Send by Email</a><?php endif; ?>
        </div>

        <label style="font-size:12px;font-weight:600;color:#57091c">Certificate link (share with student)</label>
        <div class="linkbox" id="lnkCert"><?= e($cUrl) ?></div>
        <label style="font-size:12px;font-weight:600;color:#57091c">Verification link (also inside the QR code)</label>
        <div class="linkbox" id="lnkVerify"><?= e($vUrl) ?></div>
        <div class="acts"><button type="button" class="btn alt" data-copy="lnkCert">Copy certificate link</button><button type="button" class="btn alt" data-copy="lnkVerify">Copy verification link</button></div>

        <hr style="border:0;border-top:1px solid #f0e6e8;margin:18px 0">
        <?php if ($row['status'] === 'Active'): ?>
            <form method="post" class="rev" onsubmit="return confirm('Revoke this certificate? It will show as INVALID on the verification page.');">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="back" value="view">
                <div><label>Revoke reason (optional)</label><input name="reason" maxlength="255" placeholder="e.g. Issued by mistake"></div>
                <button class="btn amber" type="submit">Revoke</button>
            </form>
        <?php else: ?>
            <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="reinstate"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="back" value="view"><button class="btn green" type="submit">Reinstate (make valid again)</button></form>
        <?php endif; ?>
        <form method="post" style="display:inline;margin-left:8px" onsubmit="return confirm('Delete this certificate permanently? Its QR code will stop working.');">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <button class="btn danger" type="submit">Delete</button>
        </form>
    </div>

<?php elseif ($editRow): ?>
    <p style="margin-bottom:12px"><a class="btn alt" href="certificates.php?view=<?= (int)$editRow['id'] ?>">&larr; Back</a></p>
    <div class="panel" style="max-width:820px">
        <h2>Edit <?= e($editRow['certificate_no']) ?></h2>
        <?php foreach ($formErrors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
        <?php form_html($form, $TYPES, $csrf, 'update', $editRow['id'], $nextEnr); ?>
    </div>

<?php else: ?>

    <div class="stats">
        <div class="stat"><small>Total Issued</small><div><?= $stats['total'] ?></div></div>
        <div class="stat" style="border-left-color:#16a34a"><small>Active</small><div><?= $stats['active'] ?></div></div>
        <div class="stat" style="border-left-color:#b91c1c"><small>Revoked</small><div><?= $stats['revoked'] ?></div></div>
        <div class="stat" style="border-left-color:#57091c"><small>This Month</small><div><?= $stats['month'] ?></div></div>
    </div>

    <div class="panel">
        <details class="newc" <?= $showForm ? 'open' : '' ?>>
            <summary>+ Issue New Certificate</summary>
            <?php foreach ($formErrors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
            <?php form_html($form, $TYPES, $csrf, 'issue', 0, $nextEnr); ?>
        </details>
    </div>

    <form class="filters" method="get">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, certificate no, verification ID, enrollment ID, program...">
        <select name="status"><option value="">All Status</option><option <?= $fstat === 'Active' ? 'selected' : '' ?>>Active</option><option <?= $fstat === 'Revoked' ? 'selected' : '' ?>>Revoked</option></select>
        <select name="type"><option value="">All Types</option><?php foreach ($TYPES as $k => $t): ?><option <?= $ftype === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
        <button class="btn" type="submit">Filter</button>
        <a class="btn alt" href="certificates.php">Reset</a>
        <a class="btn alt" href="?<?= e(http_build_query(array_merge($qs, ['export' => 1]))) ?>">Export CSV</a>
    </form>

    <div class="card">
    <?php if ($filtered === 0): ?>
        <div class="empty">No certificates found.</div>
    <?php else: ?>
        <table>
            <tr><th>Certificate No.</th><th>Student</th><th>Program</th><th>Duration</th><th>Issued</th><th>Status</th><th>Action</th></tr>
            <?php while ($r = $list->fetch_assoc()): ?>
            <tr>
                <td><b><?= e($r['certificate_no']) ?></b><br><small style="color:#888"><?= e($r['verification_id']) ?></small></td>
                <td><?= e($r['student_name']) ?><br><small style="color:#888"><?= e($r['cert_type']) ?></small></td>
                <td><?= e($r['program']) ?></td>
                <td><?= e(date('d M Y', strtotime($r['start_date']))) ?> &ndash; <?= e(date('d M Y', strtotime($r['end_date']))) ?></td>
                <td><?= e(date('d M Y', strtotime($r['issued_on']))) ?></td>
                <td><span class="pill" style="background:<?= $badge[$r['status']] ?? '#999' ?>"><?= e($r['status']) ?></span></td>
                <td><div class="acts">
                    <a class="btn" href="?view=<?= (int)$r['id'] ?>">Manage</a>
                    <a class="btn blue" href="../certificate.php?v=<?= e(rawurlencode($r['verification_id'])) ?>" target="_blank" rel="noopener">Certificate</a>
                    <a class="btn alt" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
                </div></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
    </div>

    <?php if ($pages > 1): ?>
    <div class="pager">
        <?php for ($p = 1; $p <= $pages; $p++): ?>
            <?php if ($p === $page): ?><span class="cur"><?= $p ?></span>
            <?php else: ?><a href="?<?= e(http_build_query(array_merge($qs, ['page' => $p]))) ?>"><?= $p ?></a><?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

<?php endif; ?>
</div>

<script>
document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-copy]'); if (!b) return;
    var el = document.getElementById(b.getAttribute('data-copy')); if (!el) return;
    var t = el.textContent.trim(), old = b.textContent;
    function ok() { b.textContent = 'Copied \u2713'; setTimeout(function () { b.textContent = old; }, 1500); }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(ok, function () { window.prompt('Copy:', t); });
    else window.prompt('Copy:', t);
});
</script>
<?php
$enrRes = $conn->query("SELECT a.enrollment_no, a.full_name, a.course, DATE(a.approved_at) ap, s.email, s.phone FROM admissions a JOIN students s ON s.id = a.student_id WHERE a.status = 'Approved' AND a.enrollment_no IS NOT NULL ORDER BY a.id DESC LIMIT 500");
?>
<datalist id="enrList">
<?php while ($enrRes && ($er = $enrRes->fetch_assoc())): ?>
    <option value="<?= e($er['enrollment_no']) ?>" data-start="<?= e($er['ap']) ?>" data-name="<?= e($er['full_name']) ?>" data-program="<?= e($er['course']) ?>" data-email="<?= e($er['email']) ?>" data-phone="<?= e($er['phone']) ?>"><?= e($er['full_name']) ?> - <?= e($er['course']) ?></option>
<?php endwhile; ?>
</datalist>
<script>
// Enrollment number entered / picked -> fill the approved student's details
document.querySelectorAll('input[name="enrollment_id"]').forEach(function (inp) {
    var msg = inp.parentNode.querySelector('.enr-msg'), orig = msg ? msg.innerHTML : '';
    function fill() {
        var v = inp.value.trim();
        var opt = Array.prototype.find.call(document.querySelectorAll('#enrList option'), function (o) { return o.value === v; });
        if (!opt) { if (msg && v) { msg.style.color = '#b45309'; msg.textContent = 'Not an approved enrollment number. You can continue and type the details manually.'; } return; }
        var form = inp.form;
        [['student_name', 'name'], ['program', 'program'], ['student_email', 'email'], ['student_phone', 'phone']].forEach(function (m) {
            var el = form.elements[m[0]]; if (el) el.value = opt.dataset[m[1]] || '';
        });
        var st = form.elements['start_date']; if (st && !st.value && opt.dataset.start) st.value = opt.dataset.start;
        if (msg) { msg.style.color = '#14612b'; msg.textContent = 'Found: ' + opt.dataset.name + ' \u00b7 ' + opt.dataset.program + '. Set the start date, end date and type, then issue.'; }
    }
    inp.addEventListener('change', fill);
    inp.addEventListener('input', function () { if (inp.value.trim().length >= 12) fill(); });
});
</script>
</body></html>
