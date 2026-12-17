<?php
// Shared layout for all HR pages. Reuses _ui.php (session + login check + CSRF + top navbar + e()).
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/hr.php';

$hrOk = hr_boot($conn);

// Call at the top of every HR page, BEFORE handling POST / printing anything.
function hr_guard($perm = 'hr.view') {
    global $hrOk;
    if (!hr_can('hr.view') || !hr_can($perm)) {
        http_response_code(403);
        admin_head('Access denied', 'hr.php');
        echo '<div class="panel"><h2>Access denied</h2><p>You do not have permission to open this HR page.</p><p style="margin-top:12px"><a class="btn alt" href="index.php">Back to Dashboard</a></p></div>';
        admin_foot(); exit;
    }
    if (!$hrOk) {
        admin_head('HR setup problem', 'hr.php');
        echo '<div class="flash err">The HR tables could not be created. ' . e($GLOBALS['hr_schema_error'] ?? 'Check the PHP error log and that the MySQL user has CREATE/ALTER rights.') . '</div>';
        admin_foot(); exit;
    }
}

// Feather-style inline SVG icons (no external files)
function hr_icon($n, $size = 18) {
    static $p = [
        'dash' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
        'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'calcheck' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'wallet' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><circle cx="17" cy="15" r="1"/>',
        'folder' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'ucheck' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="m17 11 2 2 4-4"/>',
        'uminus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M18 11h5"/>',
        'uplus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/>',
        'ux' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="m18 8 5 5M23 8l-5 5"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'idcard' => '<rect x="4" y="2" width="16" height="20" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M8 17h8M10 5h4"/>',
        'back' => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'chev' => '<path d="m9 18 6-6-6-6"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'print' => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    ];
    return '<svg class="ic" width="' . (int)$size . '" height="' . (int)$size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

function hr_menu() {
    return [
        'Overview' => [['hr.php', 'Dashboard', 'dash', 'hr.view']],
        'People'   => [['employees.php', 'Employees', 'users', 'employee.view'], ['departments.php', 'Departments', 'building', 'hr.view'],
                       ['designations.php', 'Designations', 'briefcase', 'hr.view'], ['employee_documents.php', 'Documents', 'folder', 'documents.manage'],
                       ['hr_idcards.php', 'ID Cards', 'idcard', 'hr.idcard.view'], ['probation.php', 'Probation', 'clock', 'probation.view']],
        'Settings' => [['hr_settings.php', 'HR Settings', 'gear', 'hr.view']],
    ];
}
// Everything that is not in the sidebar lives here: shown as chips on the dashboard and as a menu in the top bar.
function hr_quick_items() {
    return [['Add Employee', 'employee_form.php', 'plus', 'employee.create'], ['Attendance', 'attendance.php', 'calcheck', 'hr.view'], ['Leave', 'leaves.php', 'sun', 'hr.view'],
            ['Joining Forms', 'joining_forms.php', 'file', 'joining_form.view'], ['Interns', 'interns.php', 'users', 'intern.view'], ['Letters', 'letters.php', 'mail', 'hr.documents.view'],
            ['Letter Templates', 'letter_templates.php', 'edit', 'hr.templates.manage'], ['Payroll', 'payroll.php', 'wallet', 'payroll.manage']];
}
function hr_admin_name() { $n = trim(inst('hr_admin_name')); return $n !== '' ? $n : 'Admin'; }
function hr_admin_role() { $n = trim(inst('hr_admin_role')); return $n !== '' ? $n : 'HR Admin'; }
function hr_letter_types() {
    return ['offer' => 'Offer', 'appointment' => 'Appointment', 'joining' => 'Joining', 'int_offer' => 'Internship offer', 'int_joining' => 'Internship joining', 'other' => 'Other'];
}

function hr_head($title, $activeTab, $printTitle = '') {
    global $conn;
    admin_head($title, 'hr.php', 'hr');
    $pendLeave = (int)hr_val($conn, "SELECT COUNT(*) FROM hrm_leave_requests WHERE status = 'Pending'");
    $aBase = strtok($activeTab, '?');
    ?>
<link rel="stylesheet" href="assets/hr.css?v=4"><link rel="stylesheet" href="assets/hr-shell.css?v=6"><script src="assets/hr.js?v=4" defer></script><script src="assets/hr-shell.js?v=4" defer></script>
<div class="print-only"><b><?= e(function_exists('inst') ? inst('institute_name') : 'NCA IT Solution') ?></b> &mdash; <?= e($printTitle ?: $title) ?><br><small>Printed on <?= e(date('d M Y, h:i A')) ?></small></div>
<div class="hrshell" id="hrshell">
<aside class="hrside noprint" id="hrside" aria-label="HR menu">
    <a class="hrbrand" href="hr.php"><span class="bi"><?= hr_icon('users', 20) ?></span><div><b>HR Management</b><small>NCA IT Solution</small></div></a>
    <nav>
    <?php foreach (hr_menu() as $grp => $items): $gi = ($gi ?? 0) + 1; $shown = array_filter($items, function ($i) { return hr_can($i[3]); }); if (!$shown) continue; ?>
        <div class="grp"><?= e($grp) ?></div>
        <?php foreach ($shown as $i): $on = strtok($i[0], '?') === $aBase; ?>
        <a class="gi<?= $gi ?><?= $on ? ' on' : '' ?>" href="<?= e($i[0]) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= hr_icon($i[2]) ?><span><?= e($i[1]) ?></span><?php if ($i[0] === 'leaves.php' && $pendLeave > 0): ?><em class="bdg"><?= $pendLeave ?></em><?php endif; ?></a>
        <?php if ($i[0] === 'letters.php' && $on): ?><div class="subnav"><?php foreach (hr_letter_types() as $k => $l): ?><a href="letters.php?type=<?= e($k) ?>"<?= $activeTab === 'letters.php?type=' . $k ? ' class="on"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></div><?php endif; ?>
        <?php endforeach; ?>
    <?php endforeach; ?>
    </nav>
</aside>
<div class="hrscrim" id="hrscrim"></div>
<div class="hrcol">
<header class="hrtop noprint">
    <button type="button" class="tbtn burger" id="hrburger" aria-label="Open menu"><?= hr_icon('menu', 20) ?></button>
    <div class="crumb"><span>HR</span><?= hr_icon('chev', 14) ?><b><?= e($title) ?></b></div>
    <form class="tsearch" action="employees.php" method="get" role="search"><?= hr_icon('search', 16) ?><input type="search" name="q" placeholder="Search employees" aria-label="Search employees" maxlength="80"></form>
    <div class="bellwrap"><button type="button" class="tbtn" id="hrbell" aria-label="Notifications"><?= hr_icon('bell', 19) ?><span class="nb" id="hrbellN"></span></button><div class="bellpanel" id="hrbellP"><div class="bh">Notifications</div><div id="hrbellL"><div class="bempty">Loading&hellip;</div></div></div></div>
    <div class="profwrap"><button type="button" class="prof" id="hrprof" aria-haspopup="true"><span class="pav"><?= e(hr_initials(hr_admin_name())) ?></span><span class="pn"><b><?= e(hr_admin_name()) ?></b><small><?= e(hr_admin_role()) ?></small></span></button>
        <div class="profpanel" id="hrprofP"><div class="ph"><span class="pav big"><?= e(hr_initials(hr_admin_name())) ?></span><div><b><?= e(hr_admin_name()) ?></b><small><?= e(inst('hr_admin_email') ?: hr_admin_role()) ?></small></div></div>
            <a href="hr_settings.php#profile"><?= hr_icon('user', 16) ?> My profile</a><a href="hr_settings.php#password"><?= hr_icon('lock', 16) ?> Change password</a><a class="lo" href="enquiries.php?logout=1"><?= hr_icon('logout', 16) ?> Log out</a></div></div>
    <a class="backadmin" href="index.php"><?= hr_icon('back', 16) ?><span>Back to Admin Panel</span></a>
</header>
<main class="hrmain">
<?php
    if (!empty($_SESSION['hr_flash'])) {
        [$ft, $fm] = $_SESSION['hr_flash']; unset($_SESSION['hr_flash']);
        echo '<div class="flash ' . ($ft === 'ok' ? '' : 'err') . '" role="status">' . e($fm) . '</div>';
    }
}
function hr_foot() { echo "</main>\n</div>\n</div>\n"; admin_foot(); }

function hr_errors_html($errors) {
    if (!$errors) return '';
    $h = '<div class="flash err"><b>Please fix the following:</b><ul>';
    foreach ($errors as $m) $h .= '<li>' . e($m) . '</li>';
    return $h . '</ul></div>';
}
function hr_csrf_field() { global $csrf; return '<input type="hidden" name="csrf" value="' . e($csrf) . '">'; }

// Small POST form button (used inside the three-dot menu and tables). $confirm = text for the confirmation dialog.
function hr_post_btn($url, $fields, $label, $class = '', $confirm = '') {
    $h = '<form method="post" action="' . e($url) . '"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . hr_csrf_field();
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button type="submit" class="' . e($class) . '">' . e($label) . '</button></form>';
}
// Three-dot action menu. $items = [ ['html' => '<a ...>' or hr_post_btn(...)], ... ]
function hr_kebab($items, $label = '') {     // $label '' = the classic three-dots button, otherwise a text button such as "More"
    $items = array_filter($items);
    if (!$items) return '';
    $btn = $label === '' ? '<button type="button" class="kb" aria-label="Actions" aria-haspopup="true">&#8942;</button>'
                         : '<button type="button" class="kb more" aria-haspopup="true">' . e($label) . ' &#9662;</button>';
    return '<div class="kebab">' . $btn . '<div class="km" role="menu">' . implode('', $items) . '</div></div>';
}
