<?php
// Admin: verify admission forms, approve (enrollment number) / reject, manage students. Login shared with enquiries.php
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/certificate.php';

if (!isset($_SESSION['admin_ok'])) { header('Location: enquiries.php'); exit; }
$csrf = $_SESSION['csrf'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function wa_number($phone) { $d = preg_replace('/\D/', '', (string)$phone); if (strlen($d) === 10) $d = '91' . $d; return $d; }
function dt($d, $time = false) { $t = strtotime((string)$d); return $t ? date($time ? 'd M Y, h:i A' : 'd M Y', $t) : ''; }
function aq($conn, $sql, $types = '', $params = []) {
    $st = $conn->prepare($sql);
    if (!$st) return false;
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    return $st->get_result();
}

$STATUSES = ['Pending', 'Approved', 'Rejected'];
$badge = ['Pending' => '#d97706', 'Approved' => '#16a34a', 'Rejected' => '#b91c1c', 'Not Filled' => '#6b7280'];

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); die('Invalid request token.'); }
    $action = $_POST['action'] ?? '';
    $sid = (int)($_POST['sid'] ?? 0);
    $back = 'admissions.php?view=' . $sid;
    $ar = aq($conn, "SELECT * FROM admissions WHERE student_id = ?", 'i', [$sid]);
    $a = $ar ? $ar->fetch_assoc() : null;

    if ($action === 'approve' && $a && $a['status'] !== 'Approved') {
        $no = null;
        for ($i = 0; $i < 6 && !$no; $i++) {
            $try = cert_next_enrollment($conn, date('Y'), (string)$a['course']);
            $st = $conn->prepare("UPDATE admissions SET status='Approved', enrollment_no=?, reject_reason=NULL, reviewed_at=NOW(), approved_at=NOW() WHERE id=? AND enrollment_no IS NULL");
            $st->bind_param('si', $try, $a['id']);
            if ($st->execute()) { $no = $try; break; }
            if ($st->errno !== 1062) break;   // 1062 = duplicate number (race) -> try next number
        }
        $_SESSION['flash'] = $no ? ['ok', 'Approved. Enrollment number: ' . $no] : ['err', 'Could not approve. Please try again.'];
    } elseif ($action === 'reject' && $a && $a['status'] !== 'Approved') {
        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') {
            $_SESSION['flash'] = ['err', 'Please write a reason so the student knows what to correct.'];
        } else {
            $reason = mb_substr($reason, 0, 255);
            $st = $conn->prepare("UPDATE admissions SET status='Rejected', reject_reason=?, reviewed_at=NOW() WHERE id=?");
            $st->bind_param('si', $reason, $a['id']);
            $st->execute();
            $_SESSION['flash'] = ['ok', 'Application sent back to the student with your reason.'];
        }
    } elseif ($action === 'note' && $a) {
        $note = mb_substr(trim($_POST['admin_note'] ?? ''), 0, 255);
        $st = $conn->prepare("UPDATE admissions SET admin_note=? WHERE id=?");
        $st->bind_param('si', $note, $a['id']);
        $st->execute();
        $_SESSION['flash'] = ['ok', 'Note saved.'];
    } elseif ($action === 'resetpw' && $sid) {
        $pw = (string)($_POST['new_password'] ?? '');
        if (strlen($pw) < 6) {
            $_SESSION['flash'] = ['err', 'New password must be at least 6 characters.'];
        } else {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $st = $conn->prepare("UPDATE students SET password_hash=? WHERE id=?");
            $st->bind_param('si', $hash, $sid);
            $st->execute();
            $_SESSION['flash'] = ['ok', 'Student password has been changed.'];
        }
    } elseif ($action === 'delete' && $sid) {
        if ($a && $a['status'] === 'Approved') {
            $_SESSION['flash'] = ['err', 'An approved student (with enrollment number) cannot be deleted.'];
        } else {
            if ($a && $a['photo']) @unlink(__DIR__ . '/../uploads/admissions/' . basename($a['photo']));
            $conn->query("DELETE FROM admissions WHERE student_id = " . $sid);
            $conn->query("DELETE FROM students WHERE id = " . $sid);
            $_SESSION['flash'] = ['ok', 'Student account deleted.'];
            $back = 'admissions.php';
        }
    }
    header('Location: ' . $back);
    exit;
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- Filters ----------
$q = trim($_GET['q'] ?? '');
$fstat = $_GET['status'] ?? '';
$fcourse = trim($_GET['course'] ?? '');
$where = []; $types = ''; $params = [];
if ($q !== '') {
    $where[] = "(s.name LIKE ? OR s.phone LIKE ? OR s.email LIKE ? OR a.full_name LIKE ? OR a.enrollment_no LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like); $types .= 'sssss';
}
if ($fstat === 'Not Filled') $where[] = "a.id IS NULL";
elseif (in_array($fstat, $STATUSES, true)) { $where[] = "a.status = ?"; $params[] = $fstat; $types .= 's'; }
if ($fcourse !== '') { $where[] = "a.course = ?"; $params[] = $fcourse; $types .= 's'; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = "FROM students s LEFT JOIN admissions a ON a.student_id = s.id";

// ---------- CSV export ----------
if (isset($_GET['export'])) {
    $res = aq($conn, "SELECT a.enrollment_no, s.name, s.email, s.phone, a.course, a.mode, a.timing, a.father_name, a.mother_name, a.dob, a.gender, a.guardian_phone, a.address, a.city, a.state, a.pincode, a.qualification, a.college, a.passing_year, a.source, COALESCE(a.status,'Not Filled') AS status, a.submitted_at, a.approved_at, s.created_at $from $whereSql ORDER BY s.id DESC", $types, $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="admissions-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Enrollment No', 'Name', 'Email', 'Phone', 'Course', 'Mode', 'Timing', "Father's Name", "Mother's Name", 'DOB', 'Gender', 'Guardian Phone', 'Address', 'City', 'State', 'Pincode', 'Qualification', 'College', 'Passing Year', 'Heard From', 'Status', 'Submitted At', 'Approved At', 'Registered At']);
    while ($res && ($r = $res->fetch_assoc())) fputcsv($out, $r);
    exit;
}

// ---------- Detail view ----------
$viewId = (int)($_GET['view'] ?? 0);
$stu = $adm = null;
if ($viewId) {
    $r = aq($conn, "SELECT * FROM students WHERE id = ?", 'i', [$viewId]);
    $stu = $r ? $r->fetch_assoc() : null;
    if ($stu) { $r = aq($conn, "SELECT * FROM admissions WHERE student_id = ?", 'i', [$viewId]); $adm = $r ? $r->fetch_assoc() : null; }
}

// ---------- Stats + list ----------
$stats = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0, 'Not Filled' => 0];
$r = $conn->query("SELECT COALESCE(a.status,'Not Filled') st, COUNT(*) c $from GROUP BY st");
while ($r && ($row = $r->fetch_assoc())) $stats[$row['st']] = (int)$row['c'];

$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));
$cr = aq($conn, "SELECT COUNT(*) c $from $whereSql", $types, $params);
$filtered = $cr ? (int)$cr->fetch_assoc()['c'] : 0;
$pages = max(1, (int)ceil($filtered / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$list = aq($conn, "SELECT s.id sid, s.name sname, s.phone, s.email, s.domains, s.created_at sreg, a.full_name, a.course, a.status, a.enrollment_no, a.submitted_at $from $whereSql ORDER BY COALESCE(a.submitted_at, s.created_at) DESC LIMIT $perPage OFFSET $offset", $types, $params);
$courseOpts = [];
$r = $conn->query("SELECT DISTINCT course FROM admissions ORDER BY course");
while ($r && ($row = $r->fetch_assoc())) $courseOpts[] = $row['course'];
$qs = $_GET; unset($qs['view'], $qs['page'], $qs['export']);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admissions - NCA IT Solution Admin</title>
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
.filters input,.filters select,.rev input,.rev textarea{padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px;background:#fff;width:100%}
.filters input{flex:1;min-width:190px;width:auto}.filters select{width:auto}
.btn{display:inline-block;padding:9px 16px;border:0;border-radius:20px;background:#57091c;color:#ffd27d;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-align:center}
.btn.alt{background:#fff;color:#57091c;border:1px solid #57091c}
.btn.danger{background:#b91c1c;color:#fff}.btn.green{background:#16a34a;color:#fff}
.card{background:#fff;border-radius:10px;box-shadow:0 2px 6px rgba(0,0,0,.05);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:860px}
th{background:#57091c;color:#ffd27d;text-align:left;padding:11px 12px;font-size:12px}
td{padding:10px 12px;border-bottom:1px solid #f0e6e8;font-size:13px;vertical-align:middle}
tr:hover td{background:#fdf8f9}
.pill{color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600;white-space:nowrap}
.flash{padding:10px 14px;border-radius:8px;margin-bottom:14px;background:#e7f7ec;color:#14612b}
.flash.err{background:#fde8e8;color:#9b1c1c}
.pager{display:flex;gap:6px;justify-content:center;margin-top:14px;flex-wrap:wrap}
.pager a,.pager span{padding:6px 12px;border-radius:6px;background:#fff;border:1px solid #d9c9cc;font-size:12px}
.pager .cur{background:#57091c;color:#ffd27d;border-color:#57091c}
.empty{padding:34px;text-align:center;color:#888}
.panel{background:#fff;border-radius:12px;padding:20px;box-shadow:0 2px 6px rgba(0,0,0,.05);margin-bottom:18px}
.panel h2{color:#57091c;font-size:17px;margin-bottom:12px}
.grid{display:grid;grid-template-columns:170px 1fr;gap:8px 12px;margin-bottom:6px}
.grid dt{color:#777;font-size:12px}.grid dd{font-weight:500;word-break:break-word}
.rev label{display:block;font-size:12px;font-weight:600;color:#57091c;margin:0 0 4px}
.rev{margin-top:10px}.rev textarea{resize:vertical}
.two{display:grid;grid-template-columns:1fr 1fr;gap:18px}
.photo{width:130px;height:165px;object-fit:cover;border-radius:8px;border:1px solid #d9c9cc;background:#fff}
.enr{background:#faf4f5;border:1px dashed #57091c;border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:13px}
.enr b{font-size:20px;color:#57091c;letter-spacing:.5px}
.hdr{display:flex;gap:18px;align-items:flex-start;flex-wrap:wrap;margin-bottom:14px}
@media(max-width:760px){.two{grid-template-columns:1fr}.grid{grid-template-columns:120px 1fr}}
@media print{.top,.noprint{display:none!important}body{background:#fff}.panel{box-shadow:none;border:1px solid #ddd}}
</style><link rel="stylesheet" href="assets/admin-common.css?v=15"><script src="assets/notify.js?v=15" defer></script></head><body>

<div class="top">
    <b>NCA IT Solution &middot; Admin</b>
    <div><a href="index.php">Dashboard</a><a href="enquiries.php">Enquiries</a><a href="admissions.php" style="border-bottom:2px solid #ffd27d;padding-bottom:2px">Admissions</a><a href="courses.php">Courses</a><a href="certificates.php">Certificates</a><a href="receipts.php">Receipts</a><a href="idcards.php">ID Cards</a><?php if (!isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms']) || in_array('hr.view', $_SESSION['admin_perms'], true)): ?><a href="hr.php" title="HR Management">HR</a><?php endif; ?><a href="settings.php">Settings</a><a href="../index.php" target="_blank">View Website</a><a href="enquiries.php?logout=1">Logout</a></div>
</div>

<div class="wrap">
<?php if ($flash): ?><div class="flash <?= $flash[0] === 'ok' ? '' : 'err' ?>"><?= e($flash[1]) ?></div><?php endif; ?>

<?php if ($viewId && !$stu): ?>
    <div class="flash err">Student not found.</div>
<?php endif; ?>

<?php if ($stu): $status = $adm['status'] ?? 'Not Filled'; ?>
    <p class="noprint" style="margin-bottom:12px"><a class="btn alt" href="admissions.php">&larr; All admissions</a></p>

    <div class="panel">
        <div class="hdr">
            <?php if ($adm && $adm['photo']): ?><img class="photo" src="../uploads/admissions/<?= e($adm['photo']) ?>" alt="Photo"><?php endif; ?>
            <div style="flex:1;min-width:220px">
                <h2 style="margin-bottom:4px"><?= e($adm['full_name'] ?? $stu['name']) ?> <span class="pill" style="background:<?= $badge[$status] ?>"><?= e($status) ?></span></h2>
                <?php if ($adm && $adm['enrollment_no']): ?>
                    <div class="enr">Enrollment Number<br><b><?= e($adm['enrollment_no']) ?></b></div>
                <?php endif; ?>
                <p style="color:#777;font-size:12px">Registered <?= e(dt($stu['created_at'], true)) ?><?= $stu['last_login'] ? ' &middot; Last login ' . e(dt($stu['last_login'], true)) : '' ?></p>
            </div>
            <div class="noprint"><button class="btn alt" onclick="window.print()">Print</button>
                <a class="btn green" target="_blank" href="https://wa.me/<?= e(wa_number($stu['phone'])) ?>">WhatsApp</a></div>
        </div>

        <div class="two">
            <div>
                <h2 style="font-size:15px">Account</h2>
                <dl class="grid">
                    <dt>Name</dt><dd><?= e($stu['name']) ?></dd>
                    <dt>Email</dt><dd><?= e($stu['email']) ?></dd>
                    <dt>Mobile</dt><dd><?= e($stu['phone']) ?></dd>
                    <dt>Interested In</dt><dd><?= e($stu['domains']) ?></dd>
                </dl>
            </div>
            <?php if ($adm): ?>
            <div>
                <h2 style="font-size:15px">Admission</h2>
                <dl class="grid">
                    <dt>Course</dt><dd><?= e($adm['course']) ?></dd>
                    <dt>Mode / Timing</dt><dd><?= e($adm['mode']) ?><?= $adm['timing'] ? ' / ' . e($adm['timing']) : '' ?></dd>
                    <dt>Submitted</dt><dd><?= e(dt($adm['submitted_at'], true)) ?></dd>
                    <?php if ($adm['approved_at']): ?><dt>Approved</dt><dd><?= e(dt($adm['approved_at'], true)) ?></dd><?php endif; ?>
                    <?php if ($adm['status'] === 'Rejected'): ?><dt>Sent back for</dt><dd><?= e($adm['reject_reason']) ?></dd><?php endif; ?>
                </dl>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($adm): ?>
        <h2 style="font-size:15px;margin-top:10px">Personal &amp; Education</h2>
        <dl class="grid">
            <dt>Father's Name</dt><dd><?= e($adm['father_name']) ?></dd>
            <dt>Mother's Name</dt><dd><?= e($adm['mother_name']) ?: '-' ?></dd>
            <dt>Date of Birth</dt><dd><?= e(dt($adm['dob'])) ?></dd>
            <dt>Gender</dt><dd><?= e($adm['gender']) ?></dd>
            <dt>Guardian Mobile</dt><dd><?= e($adm['guardian_phone']) ?: '-' ?></dd>
            <dt>Address</dt><dd><?= e($adm['address']) ?>, <?= e($adm['city']) ?>, <?= e($adm['state']) ?> - <?= e($adm['pincode']) ?></dd>
            <dt>Qualification</dt><dd><?= e($adm['qualification']) ?></dd>
            <dt>College / School</dt><dd><?= e($adm['college']) ?: '-' ?><?= $adm['passing_year'] ? ' (' . e($adm['passing_year']) . ')' : '' ?></dd>
            <dt>Heard About Us</dt><dd><?= e($adm['source']) ?: '-' ?></dd>
        </dl>
        <?php else: ?>
            <p style="color:#888;margin-top:8px">This student has created an account but has not filled the admission form yet.</p>
        <?php endif; ?>
    </div>

    <?php if ($adm): ?>
    <div class="panel noprint">
        <h2>Verification</h2>
        <?php if ($adm['status'] !== 'Approved'): ?>
            <form method="post" onsubmit="return confirm('Approve this admission and generate the enrollment number?');" style="display:inline">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="approve"><input type="hidden" name="sid" value="<?= (int)$stu['id'] ?>">
                <button class="btn green" type="submit">✔ Approve &amp; Generate Enrollment No. (<?= e(cert_next_enrollment($conn, date('Y'), (string)$adm['course'])) ?>)</button>
            </form>
            <form method="post" class="rev">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="reject"><input type="hidden" name="sid" value="<?= (int)$stu['id'] ?>">
                <label>Reject / send back to student (reason is shown to the student, who can edit and resubmit)</label>
                <textarea name="reason" rows="2" maxlength="255" placeholder="e.g. Photo is not clear. Please upload a passport-size photo."><?= e($adm['status'] === 'Rejected' ? $adm['reject_reason'] : '') ?></textarea>
                <p style="margin-top:8px"><button class="btn danger" type="submit">Reject with reason</button></p>
            </form>
        <?php else: ?>
            <p style="color:#14612b">Approved. The student can see their profile and enrollment number after login.</p>
            <p style="margin-top:10px">
                <a class="btn green" href="receipts.php?enroll=<?= e(rawurlencode($adm['enrollment_no'])) ?>">+ Create Fee Receipt</a>
                <a class="btn" href="certificates.php?enroll=<?= e(rawurlencode($adm['enrollment_no'])) ?>">+ Issue Certificate</a>
                <a class="btn alt" target="_blank" href="idcard.php?ids[]=<?= (int)$adm['id'] ?>">Generate ID Card</a>
            </p>
        <?php endif; ?>
        <form method="post" class="rev">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="note"><input type="hidden" name="sid" value="<?= (int)$stu['id'] ?>">
            <label>Internal note (admin only)</label>
            <input name="admin_note" maxlength="255" value="<?= e($adm['admin_note']) ?>" placeholder="Optional">
            <p style="margin-top:8px"><button class="btn alt" type="submit">Save note</button></p>
        </form>
    </div>
    <?php endif; ?>

    <div class="panel noprint">
        <h2>Student Account</h2>
        <form method="post" class="rev" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap" onsubmit="return confirm('Change this student\'s password?');">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="resetpw"><input type="hidden" name="sid" value="<?= (int)$stu['id'] ?>">
            <div style="flex:1;min-width:220px"><label>Reset password (if the student forgot it)</label><input name="new_password" type="text" minlength="6" placeholder="New password (min 6 characters)" autocomplete="off"></div>
            <button class="btn alt" type="submit">Change password</button>
        </form>
        <?php if (!$adm || $adm['status'] !== 'Approved'): ?>
        <form method="post" style="margin-top:14px" onsubmit="return confirm('Delete this student account and application permanently?');">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="sid" value="<?= (int)$stu['id'] ?>">
            <button class="btn danger" type="submit">Delete account</button>
        </form>
        <?php endif; ?>
    </div>

<?php else: ?>
    <div class="stats">
        <div class="stat"><small>Pending Review</small><div><?= $stats['Pending'] ?></div></div>
        <div class="stat"><small>Approved</small><div><?= $stats['Approved'] ?></div></div>
        <div class="stat"><small>Sent Back</small><div><?= $stats['Rejected'] ?></div></div>
        <div class="stat"><small>Form Not Filled</small><div><?= $stats['Not Filled'] ?></div></div>
    </div>

    <form class="filters" method="get">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, email, enrollment no...">
        <select name="status"><option value="">All status</option>
            <?php foreach (array_merge($STATUSES, ['Not Filled']) as $s): ?><option <?= $fstat === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
        <select name="course"><option value="">All courses</option>
            <?php foreach ($courseOpts as $c): ?><option <?= $fcourse === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
        <button class="btn" type="submit">Filter</button>
        <a class="btn alt" href="admissions.php">Reset</a>
        <a class="btn alt" href="admissions.php?<?= e(http_build_query($qs + ['export' => 1])) ?>">Export CSV</a>
    </form>

    <div class="card">
    <?php if ($list && $list->num_rows): ?>
        <table>
            <tr><th>Student</th><th>Contact</th><th>Course</th><th>Enrollment No.</th><th>Status</th><th>Date</th><th></th></tr>
            <?php while ($r = $list->fetch_assoc()): $st = $r['status'] ?? 'Not Filled'; ?>
            <tr>
                <td><b><?= e($r['full_name'] ?: $r['sname']) ?></b></td>
                <td><?= e($r['phone']) ?><br><small style="color:#777"><?= e($r['email']) ?></small></td>
                <td><?= e($r['course'] ?: ($r['domains'] ? 'Interested: ' . $r['domains'] : '-')) ?></td>
                <td><?= e($r['enrollment_no']) ?: '-' ?></td>
                <td><span class="pill" style="background:<?= $badge[$st] ?>"><?= e($st) ?></span></td>
                <td><?= e(dt($r['submitted_at'] ?: $r['sreg'])) ?></td>
                <td><a class="btn" href="admissions.php?view=<?= (int)$r['sid'] ?>">Open</a></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php else: ?>
        <div class="empty">No students found.</div>
    <?php endif; ?>
    </div>

    <?php if ($pages > 1): ?><div class="pager">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
            <?php else: ?><a href="admissions.php?<?= e(http_build_query($qs + ['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
        <?php endfor; ?>
    </div><?php endif; ?>
<?php endif; ?>
</div>
</body></html>
