<?php
// Admin: create fee receipts (auto-filled from the admission / enrollment number), list, cancel.
require_once __DIR__ . '/_ui.php';

$MODES   = receipt_modes();
$BATCHES = ['Morning', 'Afternoon', 'Evening', 'Weekend'];

function q1($conn, $sql, $types = '', $params = []) {
    $st = $conn->prepare($sql);
    if (!$st) return null;
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $r = $st->get_result();
    return $r ? $r->fetch_assoc() : null;
}
function money($k) {
    $v = str_replace(',', '', trim((string)($_POST[$k] ?? '')));
    return is_numeric($v) ? round(max(0, (float)$v), 2) : 0.0;
}

// ---------- AJAX: enrollment number -> student details ----------
if (isset($_GET['lookup'])) {
    header('Content-Type: application/json; charset=utf-8');
    $no = trim((string)$_GET['lookup']);
    $out = ['found' => false];
    $a = $no === '' ? null : q1($conn, "SELECT a.full_name, a.father_name, a.course, a.timing, s.phone, s.email
        FROM admissions a JOIN students s ON s.id = a.student_id
        WHERE a.enrollment_no = ? AND a.status = 'Approved'", 's', [$no]);
    if ($a) {
        $paid = q1($conn, "SELECT COALESCE(SUM(amount_paid),0) p FROM fee_receipts WHERE enrollment_no = ? AND status = 'Active'", 's', [$no]);
        $last = q1($conn, "SELECT course_fee, registration_fee, material_fee, other_charges, discount, cgst_pct, sgst_pct
            FROM fee_receipts WHERE enrollment_no = ? AND status = 'Active' ORDER BY id DESC LIMIT 1", 's', [$no]);
        $price = q1($conn, "SELECT price FROM courses WHERE title = ? LIMIT 1", 's', [$a['course']]);
        $out = [
            'found' => true, 'name' => $a['full_name'], 'father' => $a['father_name'], 'mobile' => $a['phone'],
            'email' => $a['email'], 'course' => $a['course'], 'batch' => (string)$a['timing'],
            'previously_paid' => (float)($paid['p'] ?? 0),
            'last' => $last ?: null,
            'course_price' => $price && $price['price'] ? (float)$price['price'] : null,
        ];
    }
    echo json_encode($out);
    exit;
}

// ---------- POST ----------
$errors = [];
$f = [
    'enrollment_no' => '', 'student_name' => '', 'father_name' => '', 'mobile' => '', 'email' => '', 'course' => '', 'batch' => '',
    'payment_date' => date('Y-m-d'), 'payment_mode' => 'Cash', 'transaction_id' => '',
    'course_fee' => '', 'registration_fee' => '', 'material_fee' => '', 'other_charges' => '', 'discount' => '',
    'cgst_pct' => '9', 'sgst_pct' => '9', 'previously_paid' => '', 'amount_paid' => '',
];
if (isset($_GET['enroll'])) $f['enrollment_no'] = mb_substr(trim((string)$_GET['enroll']), 0, 40);
$showForm = isset($_GET['new']) || isset($_GET['enroll']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $conn->prepare("UPDATE fee_receipts SET status='Cancelled' WHERE id = ? AND status = 'Active'");
        $st->bind_param('i', $id);
        $st->execute();
        $_SESSION['flash'] = ['ok', 'Receipt cancelled. It is hidden from the student and no longer counted as paid.'];
        header('Location: receipts.php'); exit;
    }

    if ($action === 'create') {
        foreach ($f as $k => $_) $f[$k] = trim((string)($_POST[$k] ?? ''));
        $L = function ($s) { return mb_strlen($s); };

        $cf = money('course_fee'); $rf = money('registration_fee'); $mf = money('material_fee'); $of = money('other_charges');
        $disc = money('discount'); $cg = min(100, money('cgst_pct')); $sg = min(100, money('sgst_pct'));
        $prev = money('previously_paid'); $paid = money('amount_paid');
        $c = receipt_calc($cf, $rf, $mf, $of, $disc, $cg, $sg, $prev, $paid);

        if ($f['enrollment_no'] === '' || $L($f['enrollment_no']) > 40) $errors[] = 'Enrollment number is required.';
        if ($L($f['student_name']) < 2 || $L($f['student_name']) > 120) $errors[] = 'Student name is required.';
        if ($L($f['father_name']) > 120) $errors[] = "Father's name is too long.";
        if ($f['mobile'] !== '' && !preg_match('/^[0-9+\-\s]{7,20}$/', $f['mobile'])) $errors[] = 'Mobile number looks invalid.';
        if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Student email looks invalid.';
        if ($L($f['course']) < 2 || $L($f['course']) > 150) $errors[] = 'Course is required.';
        if ($f['batch'] !== '' && $L($f['batch']) > 40) $errors[] = 'Batch is too long.';
        $d = DateTime::createFromFormat('Y-m-d', $f['payment_date']);
        if (!$d || $d->format('Y-m-d') !== $f['payment_date']) $errors[] = 'Please choose a valid payment date.';
        if (!in_array($f['payment_mode'], $MODES, true)) $errors[] = 'Please choose a payment mode.';
        if ($L($f['transaction_id']) > 80) $errors[] = 'Transaction ID is too long.';
        if ($cf <= 0) $errors[] = 'Course fee is required.';
        if ($disc > $c['gross']) $errors[] = 'Discount cannot be more than the total fee.';
        if ($cg + $sg >= 100) $errors[] = 'CGST + SGST must be less than 100%.';
        if ($paid <= 0) $errors[] = 'Amount paid now must be more than 0.';
        if ($c['balance'] < 0) $errors[] = 'Amount paid (' . fmt_rs($prev) . ' before + ' . fmt_rs($paid) . ' now) is more than the grand total ' . fmt_rs($c['grand']) . '.';

        if (!$errors) {
            $sql = "INSERT INTO fee_receipts (receipt_no, enrollment_no, student_name, father_name, mobile, email, course, batch, payment_date, payment_mode, transaction_id,
                course_fee, registration_fee, material_fee, other_charges, discount, cgst_pct, sgst_pct, subtotal, cgst_amt, sgst_amt, grand_total, previously_paid, amount_paid, balance_due, gst_mode)
                VALUES (?,?,?,?,?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?,?,?,?,?,?,?, 1)";
            $st = $conn->prepare($sql);
            $no = null;
            $nz = function ($s) { return $s === '' ? null : $s; };
            for ($i = 0; $st && $i < 6; $i++) {
                $try = receipt_next_no($conn, date('Y'));
                $father = $nz($f['father_name']); $mob = $nz($f['mobile']); $em = $nz($f['email']); $bt = $nz($f['batch']); $tx = $nz($f['transaction_id']);
                $st->bind_param('sssssssssss' . 'dddddddddddddd', $try, $f['enrollment_no'], $f['student_name'], $father, $mob, $em, $f['course'], $bt,
                    $f['payment_date'], $f['payment_mode'], $tx,
                    $cf, $rf, $mf, $of, $disc, $cg, $sg, $c['subtotal'], $c['cgst_amt'], $c['sgst_amt'], $c['grand'], $prev, $paid, $c['balance']);
                if ($st->execute()) { $no = $try; break; }
                if ($st->errno !== 1062) break;   // duplicate number (race) -> try next
            }
            if ($no) { header('Location: ../receipt.php?r=' . rawurlencode($no) . '&created=1'); exit; }
            $errors[] = 'Could not save the receipt. Please try again.';
        }
        $showForm = true;
    }
}

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

// datalist of course names
$courseNames = [];
if ($r = $conn->query("SELECT title FROM courses WHERE is_active = 1 ORDER BY sort_order, id")) while ($row = $r->fetch_assoc()) $courseNames[] = $row['title'];

admin_head('Fee Receipts', 'receipts.php');
?>
<?php if ($flash): ?><div class="flash <?= $flash[0] === 'ok' ? '' : 'err' ?>"><?= e($flash[1]) ?></div><?php endif; ?>

<?php if ($showForm): ?>
    <p style="margin-bottom:12px"><a class="btn alt" href="receipts.php">&larr; All receipts</a></p>
    <?php if ($errors): ?><div class="flash err"><b>Please fix:</b><ul><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div><?php endif; ?>

    <form method="post" id="rf" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="create">

        <div class="panel">
            <h2>New Fee Receipt &mdash; Student Details</h2>
            <div class="g2">
                <div class="full">
                    <label>Enrollment Number *</label>
                    <input name="enrollment_no" id="enr" value="<?= e($f['enrollment_no']) ?>" placeholder="e.g. NCA/2026/PY/0002" required maxlength="40">
                    <div class="hint" id="lookupMsg">Type the enrollment number from the student's approved admission &mdash; the fields below fill in automatically.</div>
                </div>
                <div><label>Student Name *</label><input name="student_name" id="f_name" value="<?= e($f['student_name']) ?>" maxlength="120" required></div>
                <div><label>Father's Name</label><input name="father_name" id="f_father" value="<?= e($f['father_name']) ?>" maxlength="120"></div>
                <div><label>Mobile Number</label><input name="mobile" id="f_mobile" value="<?= e($f['mobile']) ?>" maxlength="20"></div>
                <div><label>Student Email</label><input name="email" id="f_email" type="email" value="<?= e($f['email']) ?>" maxlength="150"></div>
                <div><label>Course *</label><input name="course" id="f_course" list="courseList" value="<?= e($f['course']) ?>" maxlength="150" required>
                    <datalist id="courseList"><?php foreach ($courseNames as $cn) echo '<option value="' . e($cn) . '">'; ?></datalist></div>
                <div><label>Batch</label>
                    <select name="batch" id="f_batch"><option value="">&mdash;</option>
                    <?php foreach ($BATCHES as $b) echo '<option' . ($f['batch'] === $b ? ' selected' : '') . '>' . e($b) . '</option>'; ?></select></div>
            </div>
            <p class="hint" style="margin-top:10px">These fields fill in automatically once a matching admission number is found above. You can still edit them manually for a legacy record that isn't linked to a student.</p>
        </div>

        <div class="panel">
            <h2>Payment Details</h2>
            <div class="g3">
                <div><label>Payment Date *</label><input type="date" name="payment_date" value="<?= e($f['payment_date']) ?>" required></div>
                <div><label>Payment Mode *</label>
                    <select name="payment_mode"><?php foreach ($MODES as $m) echo '<option' . ($f['payment_mode'] === $m ? ' selected' : '') . '>' . e($m) . '</option>'; ?></select></div>
                <div><label>Transaction / Cheque ID</label><input name="transaction_id" value="<?= e($f['transaction_id']) ?>" maxlength="80" placeholder="Leave blank for cash"></div>
            </div>
        </div>

        <div class="panel">
            <h2>Fee Breakdown</h2>
            <div class="g4">
                <div><label>Course Fee (Rs.) * <span style="font-weight:400;color:#888">GST included</span></label><input class="calc" inputmode="decimal" name="course_fee" id="course_fee" value="<?= e($f['course_fee']) ?>"></div>
                <div><label>Registration Fee (Rs.)</label><input class="calc" inputmode="decimal" name="registration_fee" id="registration_fee" value="<?= e($f['registration_fee']) ?>"></div>
                <div><label>Study Material Fee (Rs.)</label><input class="calc" inputmode="decimal" name="material_fee" id="material_fee" value="<?= e($f['material_fee']) ?>"></div>
                <div><label>Other Charges (Rs.)</label><input class="calc" inputmode="decimal" name="other_charges" id="other_charges" value="<?= e($f['other_charges']) ?>"></div>
                <div><label>Discount (Rs.)</label><input class="calc" inputmode="decimal" name="discount" id="discount" value="<?= e($f['discount']) ?>"></div>
                <div><label>CGST (%)</label><input class="calc" inputmode="decimal" name="cgst_pct" id="cgst_pct" value="<?= e($f['cgst_pct']) ?>"></div>
                <div><label>SGST (%)</label><input class="calc" inputmode="decimal" name="sgst_pct" id="sgst_pct" value="<?= e($f['sgst_pct']) ?>"></div>
            </div>
            <p class="hint" style="margin-top:10px"><b>GST is included in the fee.</b> If Course Fee is 14,999 with CGST 9% + SGST 9%, the student pays exactly 14,999 &mdash; the receipt shows the CGST and SGST already inside it. Set both to 0 for a receipt without GST.</p>
        </div>

        <div class="panel">
            <h2>Payment Status</h2>
            <div class="g2">
                <div>
                    <label>Previously Paid (Rs.)</label><input class="calc" inputmode="decimal" name="previously_paid" id="previously_paid" value="<?= e($f['previously_paid']) ?>">
                    <div class="hint">Filled from the student's earlier active receipts. Edit only for payments taken outside this system.</div>
                    <div style="height:10px"></div>
                    <label>Amount Paid Now (Rs.) *</label><input class="calc" inputmode="decimal" name="amount_paid" id="amount_paid" value="<?= e($f['amount_paid']) ?>" required>
                </div>
                <div class="sumbox">
                    <div class="big" style="border:0;margin:0;padding:4px 0"><span>Grand Total (GST included)</span><b id="s_grand">Rs. 0</b></div>
                    <div style="font-size:12px;color:#777"><span>Taxable value</span><span id="s_sub">Rs. 0</span></div>
                    <div id="s_cgst_row" style="font-size:12px;color:#777;display:none"><span>CGST included</span><span id="s_cgst">Rs. 0</span></div>
                    <div id="s_sgst_row" style="font-size:12px;color:#777;display:none"><span>SGST included</span><span id="s_sgst">Rs. 0</span></div>
                    <div><span>Balance Due</span><b id="s_bal">Rs. 0</b></div>
                </div>
            </div>
        </div>

        <button class="btn" type="submit" style="padding:12px 28px;font-size:13px">Save &amp; Generate Receipt</button>
    </form>

<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var num = function (id) { var v = parseFloat(String($(id).value).replace(/,/g, '')); return isFinite(v) && v > 0 ? v : 0; };
    var r2 = function (n) { return Math.round(n * 100) / 100; };
    var money = function (n) { return 'Rs. ' + n.toLocaleString('en-IN', {minimumFractionDigits: 0, maximumFractionDigits: 2}); };

    function calc() {   // same maths as receipt_calc() in config/settings.php (GST included in the fee)
        var gross = num('course_fee') + num('registration_fee') + num('material_fee') + num('other_charges');
        var total = Math.max(0, r2(gross - num('discount')));
        var cp = Math.min(100, num('cgst_pct')), sp = Math.min(100, num('sgst_pct')), rate = cp + sp;
        var taxable = rate > 0 ? r2(total * 100 / (100 + rate)) : total;
        var cg = r2(taxable * cp / 100), sg = rate > 0 ? r2(total - taxable - cg) : 0;
        var bal = r2(total - num('previously_paid') - num('amount_paid'));
        $('s_sub').textContent = money(taxable);
        $('s_cgst_row').style.display = cg ? 'flex' : 'none'; $('s_cgst').textContent = money(cg);
        $('s_sgst_row').style.display = sg ? 'flex' : 'none'; $('s_sgst').textContent = money(sg);
        $('s_grand').textContent = money(total);
        $('s_bal').textContent = money(bal);
        $('s_bal').style.color = bal < 0 ? '#b91c1c' : '';
    }
    document.querySelectorAll('.calc').forEach(function (el) { el.addEventListener('input', calc); });
    calc();

    var timer, msg = $('lookupMsg'), enr = $('enr');
    function fill(id, v) { if (v !== null && v !== undefined && v !== '') $(id).value = v; }
    function look() {
        var v = enr.value.trim();
        if (v.length < 6) return;
        fetch('receipts.php?lookup=' + encodeURIComponent(v), {credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.found) { msg.style.color = '#b45309'; msg.textContent = 'No approved admission found for this number. You can still type the details manually (legacy record).'; return; }
                msg.style.color = '#14612b'; msg.textContent = 'Found: ' + d.name + ' \u00b7 ' + d.course + (d.previously_paid ? ' \u00b7 already paid ' + money(d.previously_paid) : '');
                $('f_name').value = d.name || ''; $('f_father').value = d.father || ''; $('f_mobile').value = d.mobile || '';
                $('f_email').value = d.email || ''; $('f_course').value = d.course || ''; $('f_batch').value = d.batch || '';
                $('previously_paid').value = d.previously_paid || '';
                var l = d.last;
                if (l) {
                    ['course_fee', 'registration_fee', 'material_fee', 'other_charges', 'discount', 'cgst_pct', 'sgst_pct'].forEach(function (k) {
                        if (!$(k).value && parseFloat(l[k]) > 0) $(k).value = parseFloat(l[k]);   // GST % keeps its 9 default
                    });
                } else if (d.course_price && !$('course_fee').value) { $('course_fee').value = d.course_price; }
                calc();
            }).catch(function () {});
    }
    enr.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(look, 400); });
    enr.addEventListener('blur', look);
    if (enr.value.trim()) look();   // opened with ?enroll=... from the admissions page
})();
</script>

<?php else:
    $q = trim($_GET['q'] ?? ''); $fm = $_GET['mode'] ?? '';
    $where = []; $types = ''; $params = [];
    if ($q !== '') {
        $where[] = "(receipt_no LIKE ? OR enrollment_no LIKE ? OR student_name LIKE ? OR mobile LIKE ?)";
        $like = '%' . $q . '%'; array_push($params, $like, $like, $like, $like); $types .= 'ssss';
    }
    if (in_array($fm, $MODES, true)) { $where[] = "payment_mode = ?"; $params[] = $fm; $types .= 's'; }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stat = q1($conn, "SELECT COUNT(*) n, COALESCE(SUM(amount_paid),0) tot,
        COALESCE(SUM(CASE WHEN YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE()) THEN amount_paid END),0) mon
        FROM fee_receipts WHERE status='Active'");
    $perPage = 20; $page = max(1, (int)($_GET['page'] ?? 1));
    $cnt = q1($conn, "SELECT COUNT(*) c FROM fee_receipts $whereSql", $types, $params);
    $pages = max(1, (int)ceil(($cnt['c'] ?? 0) / $perPage)); $page = min($page, $pages); $off = ($page - 1) * $perPage;
    $st = $conn->prepare("SELECT * FROM fee_receipts $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $off");
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute(); $list = $st->get_result();
    $qs = $_GET; unset($qs['page']);
?>
    <div class="stats">
        <div class="stat"><small>Active Receipts</small><div><?= (int)$stat['n'] ?></div></div>
        <div class="stat"><small>Total Collected</small><div><?= e(fmt_rs($stat['tot'])) ?></div></div>
        <div class="stat"><small>Collected This Month</small><div><?= e(fmt_rs($stat['mon'])) ?></div></div>
    </div>

    <form class="filters" method="get">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search receipt no, enrollment no, name, mobile...">
        <select name="mode"><option value="">All modes</option><?php foreach ($MODES as $m) echo '<option' . ($fm === $m ? ' selected' : '') . '>' . e($m) . '</option>'; ?></select>
        <button class="btn" type="submit">Filter</button>
        <a class="btn alt" href="receipts.php">Reset</a>
        <a class="btn green" href="receipts.php?new=1">+ New Fee Receipt</a>
    </form>

    <div class="card">
    <?php if ($list && $list->num_rows): ?>
        <table>
            <tr><th>Receipt No.</th><th>Date</th><th>Student</th><th>Course</th><th>Mode</th><th>Paid</th><th>Balance</th><th>Status</th><th></th></tr>
            <?php while ($r = $list->fetch_assoc()): $ok = $r['status'] === 'Active'; ?>
            <tr>
                <td><b><?= e($r['receipt_no']) ?></b></td>
                <td><?= e(date('d M Y', strtotime($r['payment_date']))) ?></td>
                <td><b><?= e($r['student_name']) ?></b><br><small style="color:#777"><?= e($r['enrollment_no']) ?></small></td>
                <td><?= e($r['course']) ?></td>
                <td><?= e($r['payment_mode']) ?></td>
                <td><?= e(fmt_rs($r['amount_paid'])) ?></td>
                <td><?= e(fmt_rs($r['balance_due'])) ?></td>
                <td><span class="pill" style="background:<?= $ok ? '#16a34a' : '#6b7280' ?>"><?= e($r['status']) ?></span></td>
                <td style="white-space:nowrap">
                    <a class="btn sm" href="../receipt.php?r=<?= e(rawurlencode($r['receipt_no'])) ?>" target="_blank">View / Print</a>
                    <?php if ($ok): ?>
                    <form method="post" style="display:inline" onsubmit="return confirm('Cancel this receipt? The student will no longer see it.');">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button class="btn sm danger" type="submit">Cancel</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php else: ?><div class="empty">No receipts yet. Click &ldquo;New Fee Receipt&rdquo; to create the first one.</div><?php endif; ?>
    </div>
    <?php if ($pages > 1): ?><p style="text-align:center;margin-top:14px">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a class="btn <?= $i === $page ? '' : 'alt' ?> sm" href="receipts.php?<?= e(http_build_query($qs + ['page' => $i])) ?>"><?= $i ?></a>
        <?php endfor; ?></p><?php endif; ?>
<?php endif; ?>
<?php admin_foot();
