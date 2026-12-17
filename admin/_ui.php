<?php
// Shared admin layout for receipts.php and settings.php (same look as the other admin pages).
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/settings.php';

if (!isset($_SESSION['admin_ok'])) { header('Location: enquiries.php'); exit; }
$csrf = $_SESSION['csrf'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function csrf_or_die() {
    global $csrf;
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); die('Invalid request token.'); }
}

function admin_head($title, $active, $shell = '') {
    $links = ['index.php' => 'Dashboard', 'enquiries.php' => 'Enquiries', 'admissions.php' => 'Admissions', 'courses.php' => 'Courses',
              'certificates.php' => 'Certificates', 'receipts.php' => 'Receipts', 'idcards.php' => 'ID Cards', 'settings.php' => 'Settings'];
    // HR module link (shown only when the admin may open HR; see config/hr.php for the permission rules)
    if (!isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms']) || in_array('hr.view', $_SESSION['admin_perms'], true)) {
        $settingsLabel = $links['settings.php']; unset($links['settings.php']);
        $links['hr.php'] = 'HR'; $links['settings.php'] = $settingsLabel;
    }
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> - Admin</title>
<?= inst_favicon_tag('../') ?>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,Arial,sans-serif;background:#f6f1f2;color:#2b1016;font-size:14px}
a{color:inherit;text-decoration:none}
.top{background:#57091c;color:#fff;padding:14px 22px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.top b{color:#ffd27d;font-size:17px}.top a{color:#ffd27d;font-size:13px;margin-left:14px}
.top a.on{border-bottom:2px solid #ffd27d;padding-bottom:2px}
.wrap{max-width:1150px;margin:0 auto;padding:20px 16px}
.panel{background:#fff;border-radius:12px;padding:20px;box-shadow:0 2px 6px rgba(0,0,0,.05);margin-bottom:18px}
.panel h2{color:#57091c;font-size:16px;margin-bottom:12px}
.panel .sub{color:#777;font-size:12px;margin:-6px 0 12px}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:12px 16px}
.g3{display:grid;grid-template-columns:repeat(3,1fr);gap:12px 16px}
.g4{display:grid;grid-template-columns:repeat(4,1fr);gap:12px 16px}
.full{grid-column:1/-1}
label{display:block;font-size:12px;font-weight:600;color:#57091c;margin:0 0 4px}
input,select,textarea{width:100%;padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px;background:#fff}
input:focus,select:focus,textarea:focus{outline:none;border-color:#57091c}
input[readonly]{background:#faf4f5}
textarea{resize:vertical}
.btn{display:inline-block;padding:9px 18px;border:0;border-radius:20px;background:#57091c;color:#ffd27d;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-align:center}
.btn.alt{background:#fff;color:#57091c;border:1px solid #57091c}
.btn.danger{background:#b91c1c;color:#fff}.btn.green{background:#16a34a;color:#fff}
.btn.sm{padding:5px 12px;font-size:11px}
.flash{padding:10px 14px;border-radius:8px;margin-bottom:14px;background:#e7f7ec;color:#14612b}
.flash.err{background:#fde8e8;color:#9b1c1c}
.flash ul{margin:4px 0 0 18px}
.card{background:#fff;border-radius:10px;box-shadow:0 2px 6px rgba(0,0,0,.05);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:820px}
th{background:#57091c;color:#ffd27d;text-align:left;padding:11px 12px;font-size:12px}
td{padding:10px 12px;border-bottom:1px solid #f0e6e8;font-size:13px;vertical-align:middle}
tr:hover td{background:#fdf8f9}
.pill{color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600;white-space:nowrap}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px}
.stat{background:#fff;border-radius:10px;padding:12px 14px;border-left:4px solid #57091c;box-shadow:0 2px 6px rgba(0,0,0,.05)}
.stat small{color:#777;font-size:11px}.stat div{font-size:20px;font-weight:700}
.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
.filters input{flex:1;min-width:190px;width:auto}.filters select{width:auto}
.hint{font-size:11px;color:#888;margin-top:4px}
.empty{padding:34px;text-align:center;color:#888}
.sumbox{background:#faf4f5;border:1px dashed #57091c;border-radius:10px;padding:12px 16px}
.sumbox div{display:flex;justify-content:space-between;padding:4px 0;font-size:13px}
.sumbox .big{font-weight:700;font-size:16px;color:#57091c;border-top:1px solid #e6d3d7;margin-top:4px;padding-top:8px}
@media(max-width:760px){.g2,.g3,.g4{grid-template-columns:1fr}}
</style><link rel="stylesheet" href="assets/admin-common.css?v=15"><script src="assets/notify.js?v=15" defer></script></head><body<?= $shell === 'hr' ? ' class="hrbody"' : '' ?>>
<?php if ($shell !== 'hr'): ?><div class="top">
    <b>NCA IT Solution &middot; Admin</b>
    <div><?php foreach ($links as $f => $t): ?><a href="<?= $f ?>"<?= $f === $active ? ' class="on"' : '' ?>><?= $t ?></a><?php endforeach; ?><a href="../index.php" target="_blank">View Website</a><a href="enquiries.php?logout=1">Logout</a></div>
</div><?php endif; ?>
<div class="wrap">
<?php }

function admin_foot() { echo "</div>\n</body></html>"; }
