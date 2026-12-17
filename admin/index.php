<?php
// Admin Dashboard: KPI cards, today's overview, quick actions, analytics and recent activity.
// Data is loaded from admin/api/dashboard.php (same admin session as the other admin pages).
require_once __DIR__ . '/_ui.php';   // starts the session, redirects to the admin login if not logged in, shared layout

// Report module hook: set this to the reports page URL (e.g. 'reports.php') when it exists. Until then the button is shown disabled.
$REPORTS_URL = file_exists(__DIR__ . '/reports.php') ? 'reports.php' : null;

// Single-admin project today. If per-admin permissions are added later, put the allowed action keys in $_SESSION['admin_perms'].
function dash_can($key) {
    return !isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms']) || in_array($key, $_SESSION['admin_perms'], true);
}
function dash_page($file) { return file_exists(__DIR__ . '/' . $file) ? $file : null; }   // never link to a missing page

$pages = [];
foreach (['enquiries', 'admissions', 'courses', 'certificates', 'receipts', 'settings'] as $p) $pages[$p] = dash_page($p . '.php');

$actions = [
    ['key' => 'student',      'label' => 'Add Student / Admission', 'href' => file_exists(__DIR__ . '/../admission/register.php') ? '../admission/register.php' : null, 'blank' => true, 'icon' => '+'],
    ['key' => 'course',       'label' => 'Add Course',              'href' => $pages['courses'],      'icon' => '+'],
    ['key' => 'certificate',  'label' => 'Generate Certificate',    'href' => $pages['certificates'] ? 'certificates.php?new=1' : null, 'icon' => '&#9733;'],
    ['key' => 'receipt',      'label' => 'Generate Fee Receipt',    'href' => $pages['receipts'] ? 'receipts.php?new=1' : null, 'icon' => '&#8377;'],
    ['key' => 'enquiries',    'label' => 'View Enquiries',          'href' => $pages['enquiries'],    'icon' => '&#9993;'],
    ['key' => 'reports',      'label' => 'View Reports',            'href' => $REPORTS_URL,           'icon' => '&#9776;', 'soon' => true],
    ['key' => 'settings',     'label' => 'Institute Settings',      'href' => $pages['settings'],     'icon' => '&#9881;'],
];

$cfg = ['api' => 'api/dashboard.php', 'login' => 'enquiries.php', 'pages' => array_filter($pages)];

admin_head('Dashboard', 'index.php');
?>
<script src="C:\xampp\htdocs\New folder\public_html\seo.txt"></script>
<link rel="stylesheet" href="assets/dashboard.css?v=1">
<div class="dash" id="dash">
    <div class="dash-title">
        <div><h1>Admin Dashboard</h1><p class="sub" id="asOf">Loading&hellip;</p></div>
        <button class="btn alt sm" type="button" id="refreshAll">&#8635; Refresh</button>
    </div>

    <section aria-label="Key numbers">
        <div class="sec-head"><h2>Key Numbers</h2><span class="tag life">All time</span></div>
        <div class="kpis" id="kpis"><div class="loading">Loading&hellip;</div></div>
    </section>

    <section aria-label="Today's overview">
        <div class="sec-head"><h2>Today's Overview</h2><span class="tag today" id="todayTag">Today</span></div>
        <div class="todays" id="todays"><div class="loading">Loading&hellip;</div></div>
    </section>

    <section aria-label="Quick actions">
        <div class="sec-head"><h2>Quick Actions</h2></div>
        <div class="qa">
            <?php foreach ($actions as $a): if (!dash_can($a['key'])) continue; ?>
                <?php if ($a['href']): ?>
                    <a class="btn qa-btn" href="<?= e($a['href']) ?>"<?= !empty($a['blank']) ? ' target="_blank" rel="noopener"' : '' ?>><span class="ic"><?= $a['icon'] ?></span><?= e($a['label']) ?></a>
                <?php elseif (!empty($a['soon'])): ?>
                    <span class="btn qa-btn off" title="Reports module is not available yet" aria-disabled="true"><span class="ic"><?= $a['icon'] ?></span><?= e($a['label']) ?> <small>(coming soon)</small></span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </section>

    <section aria-label="Analytics">
        <div class="sec-head"><h2>Analytics</h2></div>
        <div class="filterbar">
            <div class="fb-item"><label for="fRange">Date range</label>
                <select id="fRange">
                    <option value="today">Today</option><option value="yesterday">Yesterday</option>
                    <option value="7d">Last 7 Days</option><option value="15d">Last 15 Days</option>
                    <option value="30d" selected>Last 30 Days</option>
                    <option value="this_month">This Month</option><option value="last_month">Last Month</option>
                    <option value="custom">Custom Date Range</option>
                </select></div>
            <div class="fb-item cust" id="custBox" hidden>
                <div><label for="fFrom">From</label><input type="date" id="fFrom"></div>
                <div><label for="fTo">To</label><input type="date" id="fTo"></div>
                <button class="btn sm" type="button" id="fApply">Apply</button>
            </div>
            <div class="fb-item"><label for="fGroup">Trend charts</label>
                <select id="fGroup"><option value="day">Daily</option><option value="week">Weekly</option><option value="month">Monthly</option></select></div>
            <div class="fb-note"><span class="tag per">Selected period</span> <span id="periodText">&mdash;</span></div>
        </div>
        <div class="fb-err" id="fErr" hidden></div>

        <div class="grid2">
            <div class="panel" id="pAdm"><div class="loading">Loading&hellip;</div></div>
            <div class="panel" id="pEnq"><div class="loading">Loading&hellip;</div></div>
            <div class="panel" id="pCer"><div class="loading">Loading&hellip;</div></div>
            <div class="panel" id="pFee"><div class="loading">Loading&hellip;</div></div>
        </div>
        <div class="panel" id="pCrs"><div class="loading">Loading&hellip;</div></div>
        <div class="panel" id="pStu"><div class="loading">Loading&hellip;</div></div>
    </section>

    <section aria-label="Recent activity">
        <div class="panel"><div class="sec-head in"><h2>Recent Admissions</h2><?php if ($pages['admissions']): ?><a class="btn alt sm" href="admissions.php">View All</a><?php endif; ?></div><div id="rAdm"><div class="loading">Loading&hellip;</div></div></div>
        <div class="panel"><div class="sec-head in"><h2>Recent Enquiries</h2><?php if ($pages['enquiries']): ?><a class="btn alt sm" href="enquiries.php">View All</a><?php endif; ?></div><div id="rEnq"><div class="loading">Loading&hellip;</div></div></div>
        <div class="panel"><div class="sec-head in"><h2>Recent Certificates</h2><?php if ($pages['certificates']): ?><a class="btn alt sm" href="certificates.php">View All</a><?php endif; ?></div><div id="rCer"><div class="loading">Loading&hellip;</div></div></div>
        <div class="panel"><div class="sec-head in"><h2>Recent Fee Receipts</h2><?php if ($pages['receipts']): ?><a class="btn alt sm" href="receipts.php">View All</a><?php endif; ?></div><div id="rRec"><div class="loading">Loading&hellip;</div></div></div>
    </section>
</div>
<div id="dTip" class="dtip" role="tooltip" hidden></div>
<script>window.DASH_CFG = <?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="assets/dashboard.js?v=1"></script>
<?php admin_foot();
