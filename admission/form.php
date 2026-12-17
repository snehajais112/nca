<?php
require_once __DIR__ . '/../config/student_auth.php';
require_once __DIR__ . '/../config/certificate.php';
require_once __DIR__ . '/../config/settings.php';

$stu = student_current();
if (!$stu) { header('Location: login.php'); exit; }

$QUAL    = ['10th Pass', '12th Pass', 'Diploma', 'Graduation (Pursuing)', 'Graduation (Completed)', 'Post Graduation', 'Other'];
$MODES   = ['Offline', 'Online'];
$TIMINGS = ['Morning', 'Afternoon', 'Evening', 'Weekend'];
$SOURCES = ['Google / Internet', 'Instagram / Facebook', 'Friend / Relative', 'Ex-student', 'Banner / Pamphlet', 'Other'];
$GENDERS = ['Male', 'Female', 'Other'];
$courses = student_courses();
$UPLOAD_DIR = __DIR__ . '/../uploads/admissions/';

function adm_date($d) { $t = strtotime((string)$d); return $t ? date('d M Y', $t) : ''; }

function save_photo($file, &$err) {
    global $UPLOAD_DIR;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) { $err = 'Photo upload failed. Please try again.'; return null; }
    if ($file['size'] > 2 * 1024 * 1024) { $err = 'Photo must be smaller than 2 MB.'; return null; }
    $info = @getimagesize($file['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) { $err = 'Photo must be a JPG, PNG or WEBP image.'; return null; }
    if (!is_dir($UPLOAD_DIR) && !@mkdir($UPLOAD_DIR, 0755, true)) { $err = 'Could not save photo (server folder error).'; return null; }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $UPLOAD_DIR . $name)) { $err = 'Could not save photo.'; return null; }
    return $name;
}

// ---------- Load this student's application ----------
$adm = null;
if (!empty($conn)) {
    $q = $conn->prepare("SELECT * FROM admissions WHERE student_id = ?");
    $q->bind_param('i', $stu['id']);
    $q->execute();
    $adm = $q->get_result()->fetch_assoc() ?: null;
}
$canEdit = !$adm || $adm['status'] === 'Rejected';

$firstDomain = trim(explode(',', (string)$stu['domains'])[0]);
$f = [
    'course' => in_array($firstDomain, $courses, true) ? $firstDomain : '', 'mode' => 'Offline', 'timing' => '',
    'full_name' => $stu['name'], 'father_name' => '', 'mother_name' => '', 'dob' => '', 'gender' => '',
    'guardian_phone' => '', 'address' => '', 'city' => '', 'state' => '', 'pincode' => '',
    'qualification' => '', 'college' => '', 'passing_year' => '', 'source' => '',
];
if ($adm) foreach ($f as $k => $_) $f[$k] = (string)$adm[$k];

$errors = [];
if ($canEdit && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($f as $k => $_) $f[$k] = trim((string)($_POST[$k] ?? ''));
    $len = function ($s) { return mb_strlen($s); };
    $gph = student_clean_phone($f['guardian_phone']);

    if (empty($conn))         $errors[] = 'Server error. Please try again later.';
    if (!student_csrf_ok())   $errors[] = 'Session expired. Please try again.';
    if (!in_array($f['course'], $courses, true)) $errors[] = 'Please select a course.';
    if (!in_array($f['mode'], $MODES, true))     $errors[] = 'Please select a mode of learning.';
    if ($f['timing'] !== '' && !in_array($f['timing'], $TIMINGS, true)) $errors[] = 'Invalid batch timing.';
    if ($len($f['full_name']) < 2 || $len($f['full_name']) > 100)   $errors[] = 'Please enter your full name.';
    if ($len($f['father_name']) < 2 || $len($f['father_name']) > 100) $errors[] = "Please enter father's name.";
    if ($len($f['mother_name']) > 100) $errors[] = "Mother's name is too long.";
    $dt = DateTime::createFromFormat('Y-m-d', $f['dob']);
    if (!$dt || $dt->format('Y-m-d') !== $f['dob']) {
        $errors[] = 'Please enter a valid date of birth.';
    } else {
        $age = (new DateTime())->diff($dt)->y;
        if ($age < 10 || $age > 70) $errors[] = 'Please check your date of birth.';
    }
    if (!in_array($f['gender'], $GENDERS, true)) $errors[] = 'Please select gender.';
    if ($gph !== '' && !preg_match('/^[6-9]\d{9}$/', $gph)) $errors[] = 'Guardian mobile number must be a valid 10-digit number.';
    if ($len($f['address']) < 5 || $len($f['address']) > 300) $errors[] = 'Please enter your full address.';
    if ($len($f['city']) < 2 || $len($f['city']) > 80)   $errors[] = 'Please enter your city.';
    if ($len($f['state']) < 2 || $len($f['state']) > 80) $errors[] = 'Please enter your state.';
    if (!preg_match('/^\d{6}$/', $f['pincode'])) $errors[] = 'Pincode must be 6 digits.';
    if (!in_array($f['qualification'], $QUAL, true)) $errors[] = 'Please select your qualification.';
    if ($len($f['college']) > 150) $errors[] = 'College name is too long.';
    if ($f['passing_year'] !== '' && !preg_match('/^(19|20)\d{2}$/', $f['passing_year'])) $errors[] = 'Please enter a valid passing year.';
    if ($f['source'] !== '' && !in_array($f['source'], $SOURCES, true)) $errors[] = 'Invalid selection for "How did you hear about us".';
    if (empty($_POST['declare'])) $errors[] = 'Please accept the declaration.';

    $photoErr = '';
    $newPhoto = save_photo($_FILES['photo'] ?? null, $photoErr);
    if ($photoErr) $errors[] = $photoErr;
    if (!$newPhoto && !($adm && $adm['photo'])) $errors[] = 'Please upload your passport-size photo.';

    if (!$errors) {
        $photo = $newPhoto ?: $adm['photo'];
        $cols = array_keys($f);
        $vals = array_values($f);
        $vals[array_search('guardian_phone', $cols)] = $gph;
        foreach ($vals as $i => $v) if ($v === '' && in_array($cols[$i], ['timing','mother_name','guardian_phone','college','passing_year','source'], true)) $vals[$i] = null;
        if ($adm) {
            $set = implode(',', array_map(function ($c) { return "$c=?"; }, $cols));
            $st = $conn->prepare("UPDATE admissions SET $set, photo=?, status='Pending', reject_reason=NULL, submitted_at=NOW(), reviewed_at=NULL WHERE id=? AND status='Rejected'");
            $params = array_merge($vals, [$photo, $adm['id']]);
            $st->bind_param(str_repeat('s', count($vals) + 1) . 'i', ...$params);
        } else {
            $ph = implode(',', array_fill(0, count($cols) + 2, '?'));
            $st = $conn->prepare("INSERT INTO admissions (student_id," . implode(',', $cols) . ",photo) VALUES ($ph)");
            $params = array_merge([$stu['id']], $vals, [$photo]);
            $st->bind_param('i' . str_repeat('s', count($vals) + 1), ...$params);
        }
        if ($st && $st->execute()) {
            if ($newPhoto && $adm && $adm['photo'] && is_file($UPLOAD_DIR . basename($adm['photo']))) @unlink($UPLOAD_DIR . basename($adm['photo']));
            $_SESSION['adm_flash'] = 'Your admission form has been submitted. Our team will verify it shortly.';
            header('Location: form.php');
            exit;
        }
        if ($newPhoto) @unlink($UPLOAD_DIR . $newPhoto);
        $errors[] = 'Could not submit the form. Please try again.';
    }
}
// ---------- Approved student: update own profile (address, guardian, education, photo) ----------
$pErrors = [];
$pf = ['mother_name' => '', 'guardian_phone' => '', 'address' => '', 'city' => '', 'state' => '', 'pincode' => '', 'qualification' => '', 'college' => '', 'passing_year' => ''];
if ($adm && $adm['status'] === 'Approved') foreach ($pf as $k => $_) $pf[$k] = (string)$adm[$k];
$openTab = '';
if ($adm && $adm['status'] === 'Approved' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'profile') {
    $openTab = 'profile';
    foreach ($pf as $k => $_) $pf[$k] = trim((string)($_POST[$k] ?? ''));
    $gph = student_clean_phone($pf['guardian_phone']);
    if (empty($conn))       $pErrors[] = 'Server error. Please try again later.';
    if (!student_csrf_ok()) $pErrors[] = 'Session expired. Please try again.';
    if (mb_strlen($pf['mother_name']) > 100) $pErrors[] = "Mother's name is too long.";
    if ($gph !== '' && !preg_match('/^[6-9]\d{9}$/', $gph)) $pErrors[] = 'Guardian mobile number must be a valid 10-digit number.';
    if (mb_strlen($pf['address']) < 5 || mb_strlen($pf['address']) > 300) $pErrors[] = 'Please enter your full address.';
    if (mb_strlen($pf['city']) < 2 || mb_strlen($pf['city']) > 80)   $pErrors[] = 'Please enter your city.';
    if (mb_strlen($pf['state']) < 2 || mb_strlen($pf['state']) > 80) $pErrors[] = 'Please enter your state.';
    if (!preg_match('/^\d{6}$/', $pf['pincode'])) $pErrors[] = 'Pincode must be 6 digits.';
    if (!in_array($pf['qualification'], $QUAL, true)) $pErrors[] = 'Please select your qualification.';
    if (mb_strlen($pf['college']) > 150) $pErrors[] = 'College name is too long.';
    if ($pf['passing_year'] !== '' && !preg_match('/^(19|20)\d{2}$/', $pf['passing_year'])) $pErrors[] = 'Please enter a valid passing year.';
    $photoErr = '';
    $newPhoto = save_photo($_FILES['photo'] ?? null, $photoErr);
    if ($photoErr) $pErrors[] = $photoErr;
    if (!$pErrors) {
        $photo = $newPhoto ?: $adm['photo'];
        $nul = function ($v) { return $v === '' ? null : $v; };
        $mn = $nul($pf['mother_name']); $gp = $nul($gph); $cl = $nul($pf['college']); $py = $nul($pf['passing_year']);
        $st = $conn->prepare("UPDATE admissions SET mother_name=?, guardian_phone=?, address=?, city=?, state=?, pincode=?, qualification=?, college=?, passing_year=?, photo=? WHERE id=? AND status='Approved'");
        $aid = (int)$adm['id'];
        $st->bind_param('ssssssssssi', $mn, $gp, $pf['address'], $pf['city'], $pf['state'], $pf['pincode'], $pf['qualification'], $cl, $py, $photo, $aid);
        if ($st->execute()) {
            if ($newPhoto && $adm['photo'] && is_file($UPLOAD_DIR . basename($adm['photo']))) @unlink($UPLOAD_DIR . basename($adm['photo']));
            $_SESSION['adm_flash'] = 'Your profile has been updated.';
            header('Location: form.php#profile');
            exit;
        }
        if ($newPhoto) @unlink($UPLOAD_DIR . $newPhoto);
        $pErrors[] = 'Could not save your changes. Please try again.';
    }
}
$flash = $_SESSION['adm_flash'] ?? '';
unset($_SESSION['adm_flash']);

// ---------- Row helper for read-only views ----------
function rows($pairs) {
    echo '<dl class="dl">';
    foreach ($pairs as $k => $v) if ($v !== '' && $v !== null) echo '<dt>' . h($k) . '</dt><dd>' . h($v) . '</dd>';
    echo '</dl>';
}
function details($a, $stu) {
    return [
        'Course' => $a['course'], 'Mode' => $a['mode'], 'Batch Timing' => $a['timing'],
        "Father's Name" => $a['father_name'], "Mother's Name" => $a['mother_name'],
        'Date of Birth' => adm_date($a['dob']), 'Gender' => $a['gender'],
        'Email' => $stu['email'], 'Mobile' => $stu['phone'], 'Guardian Mobile' => $a['guardian_phone'],
        'Address' => $a['address'] . ', ' . $a['city'] . ', ' . $a['state'] . ' - ' . $a['pincode'],
        'Qualification' => $a['qualification'], 'College / School' => $a['college'], 'Passing Year' => $a['passing_year'],
    ];
}
function sel($name, $opts, $cur, $ph = 'Select') {
    echo '<select name="' . $name . '" required><option value="">' . h($ph) . '</option>';
    foreach ($opts as $o) echo '<option value="' . h($o) . '"' . ($cur === $o ? ' selected' : '') . '>' . h($o) . '</option>';
    echo '</select>';
}

student_page_start($adm && $adm['status'] === 'Approved' ? 'My Dashboard' : 'Admission Form', true);
?>
<div class="welcome-row">
    <div>
        <h1><?= $adm && $adm['status'] === 'Approved' ? 'My Dashboard' : 'Admission Form' ?></h1>
        <p class="sub">Logged in as <b><?= h($stu['name']) ?></b> &middot; <?= h($stu['email']) ?></p>
    </div>
    <a class="logout" href="logout.php">Logout</a>
</div>

<?php if ($flash): ?><div class="adm-ok"><?= h($flash) ?></div><?php endif; ?>

<?php if ($adm && $adm['status'] === 'Approved'): /* ================= APPROVED: STUDENT DASHBOARD ================= */
    // ---- data for the dashboard ----
    $photoUrl = ($adm['photo'] && is_file($UPLOAD_DIR . basename($adm['photo']))) ? '../uploads/admissions/' . rawurlencode(basename($adm['photo'])) : '';
    $certs = [];
    $cq = $conn->prepare("SELECT certificate_no, cert_type, program, issued_on, verification_id FROM certificates WHERE enrollment_id = ? AND status = 'Active' ORDER BY id DESC");
    $cq->bind_param('s', $adm['enrollment_no']);
    $cq->execute();
    $cr = $cq->get_result();
    while ($cr && ($row = $cr->fetch_assoc())) $certs[] = $row;

    $recs = [];
    $rq = $conn->prepare("SELECT receipt_no, payment_date, payment_mode, amount_paid, balance_due FROM fee_receipts WHERE enrollment_no = ? AND status = 'Active' ORDER BY id DESC");
    if ($rq) {
        $rq->bind_param('s', $adm['enrollment_no']);
        $rq->execute();
        $rr = $rq->get_result();
        while ($rr && ($row = $rr->fetch_assoc())) $recs[] = $row;
    }
    $idc = null;
    $iq = $conn->prepare("SELECT issued_at FROM id_cards WHERE admission_id = ?");
    if ($iq) { $iq->bind_param('i', $adm['id']); $iq->execute(); $idc = $iq->get_result()->fetch_assoc() ?: null; }
    $paidTotal = 0; foreach ($recs as $rc) $paidTotal += (float)$rc['amount_paid'];
    $addrFull = trim($adm['address'] . ', ' . $adm['city'] . ', ' . $adm['state'] . ' - ' . $adm['pincode']);
    $tabs = ['overview' => 'Overview', 'profile' => 'My Profile', 'idcard' => 'ID Card', 'certs' => 'Certificates', 'fees' => 'Fee Receipts'];
?>
<section class="db-hero">
    <div class="db-photo">
        <?php if ($photoUrl): ?><img src="<?= h($photoUrl) ?>" alt="Photo" onerror="this.replaceWith(Object.assign(document.createElement('span'),{textContent:'<?= h(strtoupper(mb_substr($adm['full_name'], 0, 1))) ?>'}))"><?php else: ?><span><?= h(strtoupper(mb_substr($adm['full_name'], 0, 1))) ?></span><?php endif; ?>
        <a href="#profile" class="db-cam" data-go="profile" title="Change photo">&#128247;</a>
    </div>
    <div class="db-hero-txt">
        <span class="badge ok">Admission Approved</span>
        <div class="enr-label">Enrollment Number</div>
        <div class="enr-no"><?= h($adm['enrollment_no']) ?></div>
        <div class="enr-name"><?= h($adm['full_name']) ?> &middot; <?= h($adm['course']) ?></div>
        <div class="enr-meta">Approved on <?= h(adm_date($adm['approved_at'])) ?></div>
    </div>
</section>

<div class="db-stats">
    <div class="db-stat"><small>Course</small><b><?= h($adm['course']) ?></b><span><?= h($adm['mode'] . ($adm['timing'] ? ' · ' . $adm['timing'] : '')) ?></span></div>
    <div class="db-stat"><small>Fee Balance</small><b><?= $recs ? h(fmt_rs($recs[0]['balance_due'])) : '&mdash;' ?></b><span><?= $recs ? 'Paid so far ' . h(fmt_rs($paidTotal)) : 'No payment recorded' ?></span></div>
    <div class="db-stat"><small>Certificates</small><b><?= count($certs) ?></b><span><?= $certs ? 'Ready to download' : 'None issued yet' ?></span></div>
    <div class="db-stat"><small>ID Card</small><b><?= $idc ? 'Issued' : 'Pending' ?></b><span><?= $idc ? h(adm_date($idc['issued_at'])) : 'Issued by the institute' ?></span></div>
</div>

<nav class="db-tabs" role="tablist">
    <?php foreach ($tabs as $k => $label): ?><button type="button" role="tab" data-tab="<?= h($k) ?>"><?= h($label) ?></button><?php endforeach; ?>
</nav>

<!-- ============ OVERVIEW ============ -->
<div class="db-pane" id="tab-overview">
    <p class="hint" style="margin:0 0 4px">Keep your enrollment number safe. It is used on your fee receipts, ID card and certificates.</p>
    <div class="db-cols">
        <div class="db-box">
            <h3>Admission Details</h3>
            <?php rows(['Course' => $adm['course'], 'Mode' => $adm['mode'], 'Batch Timing' => $adm['timing'], 'Enrollment No' => $adm['enrollment_no'], 'Approved On' => adm_date($adm['approved_at'])]); ?>
        </div>
        <div class="db-box">
            <h3>Personal Details</h3>
            <?php rows(['Name' => $adm['full_name'], "Father's Name" => $adm['father_name'], "Mother's Name" => $adm['mother_name'], 'Date of Birth' => adm_date($adm['dob']), 'Gender' => $adm['gender']]); ?>
        </div>
        <div class="db-box">
            <h3>Contact</h3>
            <?php rows(['Email' => $stu['email'], 'Mobile' => $stu['phone'], 'Guardian Mobile' => $adm['guardian_phone'], 'Address' => $addrFull]); ?>
        </div>
        <div class="db-box">
            <h3>Education</h3>
            <?php rows(['Qualification' => $adm['qualification'], 'College / School' => $adm['college'], 'Passing Year' => $adm['passing_year']]); ?>
        </div>
    </div>
    <p class="noprint db-actions">
        <button type="button" class="adm-btn" data-go="profile">Edit My Profile</button>
        <button type="button" class="adm-btn ghost" onclick="window.print()">Print Admission Details</button>
    </p>
</div>

<!-- ============ MY PROFILE (edit) ============ -->
<div class="db-pane" id="tab-profile">
    <?php if ($pErrors): ?><div class="adm-err"><?php foreach ($pErrors as $e) echo '<div>' . h($e) . '</div>'; ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" novalidate class="db-box">
        <input type="hidden" name="csrf" value="<?= h(student_csrf()) ?>">
        <input type="hidden" name="action" value="profile">
        <h3>Update My Details</h3>
        <p class="hint" style="margin:0 0 6px">You can change your photo, address, guardian and education details here.</p>

        <div class="db-photo-edit">
            <div class="db-photo sm"><?php if ($photoUrl): ?><img src="<?= h($photoUrl) ?>" alt="Photo" id="photoPrev"><?php else: ?><span id="photoPrevTxt"><?= h(strtoupper(mb_substr($adm['full_name'], 0, 1))) ?></span><img alt="" id="photoPrev" style="display:none"><?php endif; ?></div>
            <div><label>Change Photo <small>(JPG/PNG/WEBP, max 2 MB)</small></label>
                <input type="file" name="photo" id="photoIn" accept="image/jpeg,image/png,image/webp"></div>
        </div>

        <div class="row">
            <div><label>Mother's Name</label><input type="text" name="mother_name" value="<?= h($pf['mother_name']) ?>" maxlength="100"></div>
            <div><label>Guardian Mobile</label><input type="tel" name="guardian_phone" value="<?= h($pf['guardian_phone']) ?>" maxlength="15" placeholder="10-digit number"></div>
        </div>
        <label>Full Address *</label>
        <input type="text" name="address" value="<?= h($pf['address']) ?>" maxlength="300" placeholder="House no., street, area" required>
        <div class="row3">
            <div><label>City *</label><input type="text" name="city" value="<?= h($pf['city']) ?>" maxlength="80" required></div>
            <div><label>State *</label><input type="text" name="state" value="<?= h($pf['state']) ?>" maxlength="80" required></div>
            <div><label>Pincode *</label><input type="text" name="pincode" value="<?= h($pf['pincode']) ?>" maxlength="6" inputmode="numeric" required></div>
        </div>
        <div class="row3">
            <div><label>Qualification *</label><?php sel('qualification', $QUAL, $pf['qualification']); ?></div>
            <div><label>College / School</label><input type="text" name="college" value="<?= h($pf['college']) ?>" maxlength="150"></div>
            <div><label>Passing Year</label><input type="text" name="passing_year" value="<?= h($pf['passing_year']) ?>" maxlength="4" inputmode="numeric" placeholder="e.g. 2025"></div>
        </div>
        <button type="submit" class="adm-btn" style="width:auto;padding:12px 32px">Save Changes</button>
    </form>

    <div class="db-box" style="margin-top:14px">
        <h3>Locked Details</h3>
        <p class="hint" style="margin:0 0 6px">These are verified by the institute. To change any of them, please contact the institute office.</p>
        <?php rows(['Name' => $adm['full_name'], "Father's Name" => $adm['father_name'], 'Date of Birth' => adm_date($adm['dob']), 'Gender' => $adm['gender'], 'Course' => $adm['course'], 'Email' => $stu['email'], 'Mobile' => $stu['phone']]); ?>
    </div>
</div>

<!-- ============ ID CARD ============ -->
<div class="db-pane" id="tab-idcard">
    <div class="db-box">
        <h3>My ID Card</h3>
        <?php if ($idc): ?>
            <p class="hint" style="margin:0 0 8px">Issued on <?= h(adm_date($idc['issued_at'])) ?>. Use <b>Download</b> and choose "Save as PDF" (card size 54 &times; 86 mm).</p>
            <div class="db-idwrap"><iframe src="../idcard.php?embed=1" title="My ID card" loading="lazy"></iframe></div>
            <p class="db-actions">
                <a class="adm-btn" href="../idcard.php" target="_blank">View Full Size</a>
                <a class="adm-btn ghost" href="../idcard.php?download=1" target="_blank">&#11015; Download ID Card</a>
            </p>
        <?php else: ?>
            <p class="hint">Your ID card has not been issued yet. It will appear here (with View and Download options) as soon as the institute generates it.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ============ CERTIFICATES ============ -->
<div class="db-pane" id="tab-certs">
    <div class="db-box">
        <h3>My Certificates</h3>
        <?php if ($certs): foreach ($certs as $c): ?>
            <div class="cert-row">
                <div><b><?= h($c['cert_type']) ?></b> &middot; <?= h($c['program']) ?><br><small><?= h($c['certificate_no']) ?> &middot; Issued <?= h(adm_date($c['issued_on'])) ?></small></div>
                <a class="logout" href="<?= h(cert_view_url($c['verification_id'])) ?>" target="_blank">View / Download</a>
            </div>
        <?php endforeach; else: ?>
            <p class="hint">No certificates issued yet.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ============ FEE RECEIPTS ============ -->
<div class="db-pane" id="tab-fees">
    <div class="db-box">
        <h3>My Fee Receipts</h3>
        <?php if ($recs): ?>
            <p class="hint" style="margin:0 0 4px">Balance due: <b><?= h(fmt_rs($recs[0]['balance_due'])) ?></b> (as per your latest receipt)</p>
            <?php foreach ($recs as $rc): ?>
            <div class="cert-row">
                <div><b><?= h($rc['receipt_no']) ?></b> &middot; <?= h(fmt_rs($rc['amount_paid'])) ?> paid<br><small><?= h(adm_date($rc['payment_date'])) ?> &middot; <?= h($rc['payment_mode']) ?></small></div>
                <a class="logout" href="../receipt.php?r=<?= h(rawurlencode($rc['receipt_no'])) ?>" target="_blank">View / Download</a>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="hint">No fee receipts yet. Receipts appear here after the institute records your payment.</p>
        <?php endif; ?>
    </div>
</div>

<script>
(function(){
  var tabs=[].slice.call(document.querySelectorAll('.db-tabs button')), panes={};
  tabs.forEach(function(b){ panes[b.dataset.tab]=document.getElementById('tab-'+b.dataset.tab); });
  document.documentElement.classList.add('js');
  function show(t){
    if(!panes[t]) t='overview';
    tabs.forEach(function(b){ var on=b.dataset.tab===t; b.classList.toggle('on',on); b.setAttribute('aria-selected',on); });
    Object.keys(panes).forEach(function(k){ panes[k].classList.toggle('on',k===t); });
  }
  tabs.forEach(function(b){ b.onclick=function(){ history.replaceState(null,'','#'+b.dataset.tab); show(b.dataset.tab); }; });
  [].slice.call(document.querySelectorAll('[data-go]')).forEach(function(a){
    a.onclick=function(e){ e.preventDefault(); history.replaceState(null,'','#'+a.dataset.go); show(a.dataset.go); window.scrollTo({top:0,behavior:'smooth'}); };
  });
  show(<?= json_encode($openTab) ?> || location.hash.slice(1) || 'overview');
  var pi=document.getElementById('photoIn');
  if(pi) pi.onchange=function(){
    var f=pi.files&&pi.files[0]; if(!f) return;
    var img=document.getElementById('photoPrev'), tx=document.getElementById('photoPrevTxt');
    img.src=URL.createObjectURL(f); img.style.display=''; if(tx) tx.style.display='none';
  };
})();
</script>
<?php elseif ($adm && $adm['status'] === 'Pending'): /* ================= PENDING ================= */ ?>
    <div class="status-box pending">
        <span class="badge wait">Under Review</span>
        <p>Your admission form was submitted on <b><?= h(adm_date($adm['submitted_at'])) ?></b>. Our team will verify your details. Once approved, you will get your <b>Enrollment Number</b> here. Login again with your email / mobile and password to check.</p>
    </div>
    <h2>Submitted Details</h2>
    <?php rows(['Name' => $adm['full_name']] + details($adm, $stu)); ?>

<?php else: /* ================= FORM (new or rejected) ================= */ ?>
    <?php if ($adm && $adm['status'] === 'Rejected'): ?>
        <div class="adm-err"><b>Your application needs changes.</b><br><?= h($adm['reject_reason'] ?: 'Please review your details and submit again.') ?></div>
    <?php else: ?>
        <p class="sub" style="margin-top:0">Please fill in your details carefully. Fields marked * are required.</p>
    <?php endif; ?>
    <?php if ($errors): ?><div class="adm-err"><?php foreach ($errors as $e) echo '<div>' . h($e) . '</div>'; ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="csrf" value="<?= h(student_csrf()) ?>">

        <h3 class="sec">Course Details</h3>
        <div class="row3">
            <div><label>Course *</label><?php sel('course', $courses, $f['course'], 'Select course'); ?></div>
            <div><label>Mode *</label><?php sel('mode', $MODES, $f['mode']); ?></div>
            <div><label>Batch Timing</label>
                <select name="timing"><option value="">No preference</option>
                <?php foreach ($TIMINGS as $t) echo '<option' . ($f['timing'] === $t ? ' selected' : '') . '>' . h($t) . '</option>'; ?></select></div>
        </div>

        <h3 class="sec">Personal Details</h3>
        <div class="row">
            <div><label>Full Name *</label><input name="full_name" value="<?= h($f['full_name']) ?>" maxlength="100" required></div>
            <div><label>Father's Name *</label><input name="father_name" value="<?= h($f['father_name']) ?>" maxlength="100" required></div>
            <div><label>Mother's Name</label><input name="mother_name" value="<?= h($f['mother_name']) ?>" maxlength="100"></div>
            <div><label>Date of Birth *</label><input type="date" name="dob" value="<?= h($f['dob']) ?>" max="<?= date('Y-m-d') ?>" required></div>
            <div><label>Gender *</label><?php sel('gender', $GENDERS, $f['gender']); ?></div>
            <div><label>Guardian Mobile</label><input type="tel" name="guardian_phone" value="<?= h($f['guardian_phone']) ?>" maxlength="15" placeholder="10-digit number"></div>
        </div>

        <h3 class="sec">Address</h3>
        <label>Full Address *</label>
        <input name="address" value="<?= h($f['address']) ?>" maxlength="300" placeholder="House no., street, area" required>
        <div class="row3">
            <div><label>City *</label><input name="city" value="<?= h($f['city']) ?>" maxlength="80" required></div>
            <div><label>State *</label><input name="state" value="<?= h($f['state']) ?>" maxlength="80" required></div>
            <div><label>Pincode *</label><input name="pincode" value="<?= h($f['pincode']) ?>" maxlength="6" inputmode="numeric" required></div>
        </div>

        <h3 class="sec">Education</h3>
        <div class="row3">
            <div><label>Qualification *</label><?php sel('qualification', $QUAL, $f['qualification']); ?></div>
            <div><label>College / School</label><input name="college" value="<?= h($f['college']) ?>" maxlength="150"></div>
            <div><label>Passing Year</label><input name="passing_year" value="<?= h($f['passing_year']) ?>" maxlength="4" inputmode="numeric" placeholder="e.g. 2025"></div>
        </div>

        <h3 class="sec">Other</h3>
        <div class="row">
            <div><label>How did you hear about us?</label>
                <select name="source"><option value="">Select</option>
                <?php foreach ($SOURCES as $s) echo '<option' . ($f['source'] === $s ? ' selected' : '') . '>' . h($s) . '</option>'; ?></select></div>
            <div><label>Passport-size Photo * <small>(JPG/PNG/WEBP, max 2 MB)</small></label>
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                <?php if ($adm && $adm['photo']): ?><small class="hint">A photo is already uploaded. Choose a file only to replace it.</small><?php endif; ?></div>
        </div>

        <label class="check"><input type="checkbox" name="declare" value="1" <?= !empty($_POST['declare']) ? 'checked' : '' ?>>
            <span>I declare that the information given above is true. I understand my admission is confirmed only after verification by NCA IT Solution.</span></label>

        <button type="submit" class="adm-btn"><?= $adm ? 'Resubmit Admission Form' : 'Submit Admission Form' ?> →</button>
    </form>
<?php endif; ?>
<?php student_page_end();
