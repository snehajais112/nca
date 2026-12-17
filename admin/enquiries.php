<?php
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/admin.php';

$STATUSES = ['New', 'Contacted', 'Interested', 'Not Interested', 'Converted'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function wa_number($phone) {
    $d = preg_replace('/\D/', '', $phone);
    if (strlen($d) === 10) $d = '91' . $d;
    return $d;
}
function tel_number($phone) { return preg_replace('/[^\d+]/', '', $phone); }

// ---------- Logout ----------
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: enquiries.php');
    exit;
}

// ---------- Login ----------
$loginError = '';
if (!isset($_SESSION['admin_ok']) && ($_POST['action'] ?? '') === 'login') {
    $passHash = ADMIN_PASS_HASH;
    if (!empty($conn) && ($qq = @$conn->query("SELECT svalue FROM institute_settings WHERE skey = 'admin_pass_hash'")) && ($rr = $qq->fetch_assoc()) && $rr['svalue'] !== '') $passHash = $rr['svalue'];
    $fails = $_SESSION['login_fails'] ?? 0;
    $wait  = $_SESSION['login_wait'] ?? 0;
    if ($wait > time()) {
        $loginError = 'Too many attempts. Please wait a minute.';
    } elseif (hash_equals(ADMIN_USER, (string)($_POST['username'] ?? '')) &&
              password_verify((string)($_POST['password'] ?? ''), $passHash)) {
        session_regenerate_id(true);
        $_SESSION['admin_ok'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        unset($_SESSION['login_fails'], $_SESSION['login_wait']);
        header('Location: index.php');
        exit;
    } else {
        $_SESSION['login_fails'] = ++$fails;
        if ($fails >= 5) { $_SESSION['login_wait'] = time() + 60; $_SESSION['login_fails'] = 0; }
        $loginError = 'Invalid username or password.';
    }
}

if (!isset($_SESSION['admin_ok'])) {
    ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login - NCA IT Solution</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,Arial,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at right,#81213c,transparent 40%),#57091c;padding:16px}
form{width:100%;max-width:360px;background:#fff;padding:28px;border-radius:14px;box-shadow:0 20px 45px rgba(0,0,0,.3)}
h1{font-size:20px;color:#57091c;margin-bottom:4px}p.s{font-size:12px;color:#777;margin-bottom:16px}
label{display:block;font-size:12px;font-weight:600;color:#57091c;margin:10px 0 4px}
input{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:7px;font:inherit;font-size:14px}
input:focus{outline:none;border-color:#57091c}
button{width:100%;margin-top:18px;padding:11px;border:0;border-radius:22px;background:#57091c;color:#ffd27d;font:inherit;font-weight:700;cursor:pointer}
.err{background:#fde8e8;color:#9b1c1c;padding:8px 10px;border-radius:7px;font-size:12px;margin-bottom:8px}
</style></head><body>
<form method="post">
    <h1>NCA IT Solution</h1><p class="s">Enquiry Management - Admin Login</p>
    <?php if ($loginError): ?><div class="err"><?= e($loginError) ?></div><?php endif; ?>
    <input type="hidden" name="action" value="login">
    <label>Username</label><input name="username" required autofocus>
    <label>Password</label><input name="password" type="password" required>
    <button type="submit">Login</button>
</form></body></html>
    <?php
    exit;
}

$csrf = $_SESSION['csrf'];

// ---------- POST actions (update / delete) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Invalid request token.');
    }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $back = $_POST['back'] ?? 'enquiries.php';
    if (strpos($back, 'enquiries.php') !== 0) $back = 'enquiries.php';

    if ($action === 'status' && $id && in_array($_POST['status'] ?? '', $STATUSES, true)) {
        $st = $conn->prepare("UPDATE enquiries SET status=? WHERE id=?");
        $st->bind_param('si', $_POST['status'], $id);
        $st->execute();
        $_SESSION['flash'] = 'Status updated.';
    } elseif ($action === 'update' && $id && in_array($_POST['status'] ?? '', $STATUSES, true)) {
        $note = trim($_POST['admin_note'] ?? '');
        $st = $conn->prepare("UPDATE enquiries SET status=?, admin_note=? WHERE id=?");
        $st->bind_param('ssi', $_POST['status'], $note, $id);
        $st->execute();
        $_SESSION['flash'] = 'Enquiry updated.';
    } elseif ($action === 'delete' && $id) {
        $st = $conn->prepare("DELETE FROM enquiries WHERE id=?");
        $st->bind_param('i', $id);
        $st->execute();
        $_SESSION['flash'] = 'Enquiry deleted.';
        $back = 'enquiries.php';
    }
    header('Location: ' . $back);
    exit;
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// ---------- Filters ----------
$q      = trim($_GET['q'] ?? '');
$fstat  = $_GET['status'] ?? '';
$fcourse = trim($_GET['course'] ?? '');

$where = []; $types = ''; $params = [];
if ($q !== '') {
    $where[] = "(name LIKE ? OR phone LIKE ? OR email LIKE ? OR course LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like); $types .= 'ssss';
}
if (in_array($fstat, $STATUSES, true)) { $where[] = "status = ?"; $params[] = $fstat; $types .= 's'; }
if ($fcourse !== '') { $where[] = "course = ?"; $params[] = $fcourse; $types .= 's'; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

function run($conn, $sql, $types, $params) {
    $st = $conn->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    return $st->get_result();
}

// ---------- CSV export ----------
if (isset($_GET['export'])) {
    $res = run($conn, "SELECT id,name,phone,email,course,message,source,status,admin_note,created_at FROM enquiries $whereSql ORDER BY id DESC", $types, $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="enquiries-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID','Name','Phone','Email','Course','Message','Source','Status','Note','Date']);
    while ($r = $res->fetch_row()) {
        // prevent spreadsheet formula injection
        foreach ($r as $k => $v) if (is_string($v) && preg_match('/^[=+\-@]/', $v)) $r[$k] = "'" . $v;
        fputcsv($out, $r);
    }
    exit;
}

// ---------- Single enquiry view ----------
$viewId = (int)($_GET['view'] ?? 0);
$row = null;
if ($viewId) {
    $row = run($conn, "SELECT * FROM enquiries WHERE id=?", 'i', [$viewId])->fetch_assoc();
}

// ---------- Stats ----------
$counts = array_fill_keys($STATUSES, 0);
$rs = $conn->query("SELECT status, COUNT(*) c FROM enquiries GROUP BY status");
while ($r = $rs->fetch_assoc()) $counts[$r['status']] = (int)$r['c'];
$total = array_sum($counts);

// ---------- List + pagination ----------
$perPage = 15;
$page = max(1, (int)($_GET['page'] ?? 1));
$filtered = (int)run($conn, "SELECT COUNT(*) c FROM enquiries $whereSql", $types, $params)->fetch_assoc()['c'];
$pages = max(1, (int)ceil($filtered / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$list = run($conn, "SELECT * FROM enquiries $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset", $types, $params);

$courses = [];
$cr = $conn->query("SELECT DISTINCT course FROM enquiries WHERE course IS NOT NULL AND course<>'' ORDER BY course");
while ($r = $cr->fetch_row()) $courses[] = $r[0];

$qs = $_GET; unset($qs['view'], $qs['page']);
$baseQs = http_build_query($qs);
$qsRaw = $_SERVER['QUERY_STRING'] ?? '';
$currentUrl = 'enquiries.php' . ($qsRaw !== '' ? '?' . $qsRaw : '');
$badge = ['New'=>'#8a1c3a','Contacted'=>'#d97706','Interested'=>'#7c3aed','Not Interested'=>'#6b7280','Converted'=>'#16a34a'];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Enquiries - NCA IT Solution Admin</title>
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
.filters input,.filters select{padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px;background:#fff}
.filters input{flex:1;min-width:190px}
.btn{display:inline-block;padding:9px 16px;border:0;border-radius:20px;background:#57091c;color:#ffd27d;font:inherit;font-size:12px;font-weight:700;cursor:pointer}
.btn.alt{background:#fff;color:#57091c;border:1px solid #57091c}
.btn.danger{background:#b91c1c;color:#fff}
.btn.green{background:#16a34a;color:#fff}.btn.blue{background:#57091c;color:#ffd27d}
.card{background:#fff;border-radius:10px;box-shadow:0 2px 6px rgba(0,0,0,.05);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:760px}
th{background:#57091c;color:#ffd27d;text-align:left;padding:11px 12px;font-size:12px}
td{padding:10px 12px;border-bottom:1px solid #f0e6e8;font-size:13px;vertical-align:middle}
tr:hover td{background:#fdf8f9}
.pill{color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600;white-space:nowrap}
td select{padding:5px 6px;border:1px solid #d9c9cc;border-radius:6px;font:inherit;font-size:12px}
.acts{display:flex;gap:6px;flex-wrap:wrap}
.acts .btn{padding:6px 11px;font-size:11px}
.flash{background:#e7f7ec;color:#14612b;padding:10px 14px;border-radius:8px;margin-bottom:14px}
.pager{display:flex;gap:6px;justify-content:center;margin-top:14px;flex-wrap:wrap}
.pager a,.pager span{padding:6px 12px;border-radius:6px;background:#fff;border:1px solid #d9c9cc;font-size:12px}
.pager .cur{background:#57091c;color:#ffd27d;border-color:#57091c}
.empty{padding:34px;text-align:center;color:#888}
.detail{background:#fff;border-radius:12px;padding:22px;box-shadow:0 2px 6px rgba(0,0,0,.05);max-width:720px}
.detail h2{color:#57091c;margin-bottom:14px}
.grid{display:grid;grid-template-columns:130px 1fr;gap:8px 12px;margin-bottom:16px}
.grid dt{color:#777;font-size:12px}.grid dd{font-weight:500;word-break:break-word}
.detail textarea,.detail select{width:100%;padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px}
.detail label{display:block;font-size:12px;font-weight:600;color:#57091c;margin:12px 0 4px}
.msgbox{background:#faf4f5;padding:10px 12px;border-radius:8px;white-space:pre-wrap}
</style><link rel="stylesheet" href="assets/admin-common.css?v=15"><script src="assets/notify.js?v=15" defer></script></head><body>

<div class="top">
    <b>NCA IT Solution &middot; Admin</b>
    <div><a href="index.php">Dashboard</a><a href="enquiries.php" style="border-bottom:2px solid #ffd27d;padding-bottom:2px">Enquiries</a><a href="admissions.php">Admissions</a><a href="courses.php">Courses</a><a href="certificates.php">Certificates</a><a href="receipts.php">Receipts</a><a href="idcards.php">ID Cards</a><?php if (!isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms']) || in_array('hr.view', $_SESSION['admin_perms'], true)): ?><a href="hr.php" title="HR Management">HR</a><?php endif; ?><a href="settings.php">Settings</a><a href="../index.php" target="_blank">View Website</a><a href="?logout=1">Logout</a></div>
</div>

<div class="wrap">
<?php if ($flash): ?><div class="flash"><?= e($flash) ?></div><?php endif; ?>

<?php if ($viewId && !$row): ?>
    <div class="flash" style="background:#fde8e8;color:#9b1c1c">Enquiry not found.</div>
<?php endif; ?>

<?php if ($row): ?>
    <p style="margin-bottom:12px"><a class="btn alt" href="enquiries.php<?= $baseQs ? '?' . e($baseQs) : '' ?>">&larr; Back to list</a></p>
    <div class="detail">
        <h2>Enquiry #<?= (int)$row['id'] ?></h2>
        <dl class="grid">
            <dt>Name</dt><dd><?= e($row['name']) ?></dd>
            <dt>Phone</dt><dd><?= e($row['phone']) ?></dd>
            <dt>Email</dt><dd><?= $row['email'] ? '<a href="mailto:' . e($row['email']) . '">' . e($row['email']) . '</a>' : '-' ?></dd>
            <dt>Course</dt><dd><?= e($row['course'] ?: '-') ?></dd>
            <dt>Source</dt><dd><?= e($row['source'] ?: '-') ?></dd>
            <dt>Date</dt><dd><?= e(date('d M Y, h:i A', strtotime($row['created_at']))) ?></dd>
            <dt>Message</dt><dd><div class="msgbox"><?= e($row['message'] ?: '-') ?></div></dd>
        </dl>

        <div class="acts" style="margin-bottom:8px">
            <a class="btn blue" href="tel:<?= e(tel_number($row['phone'])) ?>">&#9742; Call</a>
            <a class="btn green" target="_blank" rel="noopener" href="https://wa.me/<?= e(wa_number($row['phone'])) ?>?text=<?= rawurlencode('Hello ' . $row['name'] . ', this is NCA IT Solution regarding your enquiry for ' . $row['course'] . '.') ?>">WhatsApp</a>
        </div>

        <form method="post">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <input type="hidden" name="back" value="enquiries.php?view=<?= (int)$row['id'] ?>">
            <label>Status</label>
            <select name="status">
                <?php foreach ($STATUSES as $s): ?>
                    <option <?= $row['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
            <label>Admin Note</label>
            <textarea name="admin_note" rows="4" placeholder="Call notes, follow-up date, etc."><?= e($row['admin_note']) ?></textarea>
            <p style="margin-top:14px"><button class="btn" type="submit">Save Changes</button></p>
        </form>

        <form method="post" style="margin-top:14px" onsubmit="return confirm('Delete this enquiry permanently?');">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <button class="btn danger" type="submit">Delete Enquiry</button>
        </form>
    </div>

<?php else: ?>

    <div class="stats">
        <div class="stat"><small>Total</small><div><?= $total ?></div></div>
        <?php foreach ($STATUSES as $s): ?>
            <div class="stat" style="border-left-color:<?= $badge[$s] ?>"><small><?= e($s) ?></small><div><?= $counts[$s] ?></div></div>
        <?php endforeach; ?>
    </div>

    <form class="filters" method="get">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, email, course...">
        <select name="status">
            <option value="">All Status</option>
            <?php foreach ($STATUSES as $s): ?><option <?= $fstat === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
        <select name="course">
            <option value="">All Courses</option>
            <?php foreach ($courses as $c): ?><option <?= $fcourse === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select>
        <button class="btn" type="submit">Filter</button>
        <a class="btn alt" href="enquiries.php">Reset</a>
        <a class="btn alt" href="?<?= e(http_build_query(array_merge($qs, ['export' => 1]))) ?>">Export CSV</a>
    </form>

    <div class="card">
    <?php if ($filtered === 0): ?>
        <div class="empty">No enquiries found.</div>
    <?php else: ?>
        <table>
            <tr><th>#</th><th>Name</th><th>Phone</th><th>Course</th><th>Date</th><th>Status</th><th>Action</th></tr>
            <?php while ($r = $list->fetch_assoc()): ?>
            <tr>
                <td><?= (int)$r['id'] ?></td>
                <td><?= e($r['name']) ?></td>
                <td><?= e($r['phone']) ?></td>
                <td><?= e($r['course']) ?></td>
                <td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td>
                <td>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($currentUrl) ?>">
                        <select name="status" onchange="this.form.submit()" style="border-color:<?= $badge[$r['status']] ?? '#999' ?>;color:<?= $badge[$r['status']] ?? '#333' ?>;font-weight:600">
                            <?php foreach ($STATUSES as $s): ?><option <?= $r['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                        </select>
                    </form>
                </td>
                <td><div class="acts">
                    <a class="btn" href="?view=<?= (int)$r['id'] ?><?= $baseQs ? '&' . e($baseQs) : '' ?>">View</a>
                    <a class="btn blue" href="tel:<?= e(tel_number($r['phone'])) ?>">Call</a>
                    <a class="btn green" target="_blank" rel="noopener" href="https://wa.me/<?= e(wa_number($r['phone'])) ?>?text=<?= rawurlencode('Hello ' . $r['name'] . ', this is NCA IT Solution regarding your enquiry for ' . $r['course'] . '.') ?>">WhatsApp</a>
                    <form method="post" onsubmit="return confirm('Delete this enquiry permanently?');">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button class="btn danger" type="submit">Delete</button>
                    </form>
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
</body></html>
