<?php
// Fee receipt view / print / download-as-PDF:  receipt.php?r=NCA-FR-2026-0003
// Visible to: the admin, or the student who owns the receipt (matched through the enrollment number).
require_once __DIR__ . '/config/student_auth.php';   // starts the session, connects DB
require_once __DIR__ . '/config/settings.php';

header('X-Robots-Tag: noindex, nofollow');

$isAdmin = !empty($_SESSION['admin_ok']);
$stu = $isAdmin ? null : student_current();
if (!$isAdmin && !$stu) { header('Location: admission/login.php'); exit; }

$no = trim((string)($_GET['r'] ?? ''));
$r = null;
if (!empty($conn) && $no !== '') {
    $st = $conn->prepare("SELECT * FROM fee_receipts WHERE receipt_no = ? LIMIT 1");
    $st->bind_param('s', $no);
    $st->execute();
    $r = $st->get_result()->fetch_assoc() ?: null;
}
if ($r && !$isAdmin) {
    // student may only open their own, active receipts
    $own = $conn->prepare("SELECT 1 FROM admissions WHERE student_id = ? AND status = 'Approved' AND enrollment_no = ?");
    $own->bind_param('is', $stu['id'], $r['enrollment_no']);
    $own->execute();
    if (!$own->get_result()->fetch_row() || $r['status'] !== 'Active') $r = null;
}
if (!$r) {
    http_response_code(404);
    ?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Receipt not found</title>
    <style>body{font-family:Poppins,Arial,sans-serif;background:#f3f4f6;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}
    div{background:#fff;padding:32px;border-radius:12px;text-align:center;max-width:380px}a{color:#57091c}</style></head>
    <body><div><h2>Receipt not found</h2><p style="color:#666;margin:10px 0 16px">This receipt does not exist, or it does not belong to your account.</p>
    <a href="<?= $isAdmin ? 'admin/receipts.php' : 'admission/form.php' ?>">&larr; Go back</a></div></body></html><?php
    exit;
}

$S = inst_all();
$logo = inst_img('logo');
$sign = inst_img('signature');
$stamp = inst_img('stamp');
$cancelled = $r['status'] !== 'Active';
$showBank = in_array($r['payment_mode'], ['UPI', 'Bank Transfer'], true)
    && ($S['bank_account'] !== '' || $S['upi_id'] !== '' || $S['bank_holder'] !== '');

$contact = [];
if ($S['phone'] !== '') $contact[] = 'Phone: ' . $S['phone'] . ($S['alt_phone'] !== '' ? ', ' . $S['alt_phone'] : '');
if ($S['email'] !== '') $contact[] = 'Email: ' . $S['email'];
if ($S['website'] !== '') $contact[] = 'Web: ' . $S['website'];

$backUrl = $isAdmin ? 'admin/receipts.php' : 'admission/form.php';
$fmtDate = date('j F Y', strtotime($r['payment_date']));
$field = function ($label, $val) {
    return '<div class="f"><span>' . h($label) . '</span><b>' . ($val !== null && $val !== '' ? h($val) : '-') . '</b></div>';
};
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($r['receipt_no']) ?></title>
<?= inst_favicon_tag() ?>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Helvetica,Arial,sans-serif;background:#f6f1f2;color:#1f2937;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{max-width:210mm;margin:14px auto 0;padding:0 8px;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap}
.bar a,.bar button{font:inherit;font-size:13px;font-weight:600;padding:9px 18px;border-radius:8px;border:1px solid #57091c;background:#fff;color:#57091c;cursor:pointer;text-decoration:none}
.bar button{background:#57091c;color:#ffd27d}
.ok{max-width:210mm;margin:10px auto 0;padding:10px 14px;background:#fff7e0;color:#57091c;border:1px solid #ffd27d;border-radius:8px;font-size:13px}
.page{width:210mm;min-height:297mm;margin:14px auto;background:#fff;padding:14mm 14mm 12mm;position:relative;box-shadow:0 4px 18px rgba(0,0,0,.15);display:flex;flex-direction:column}
.head{display:flex;gap:14px;align-items:flex-start;padding-bottom:10px;border-bottom:3px solid #d4a24c}
.head img{width:66px;height:66px;object-fit:contain;flex:none}
.mark{width:66px;height:66px;border-radius:10px;background:#57091c;color:#ffd27d;font-weight:800;font-size:22px;display:flex;align-items:center;justify-content:center;flex:none}
.head h1{font-size:25px;color:#57091c;line-height:1.15}
.head .tag{font-size:13px;color:#7a5a62;margin-top:3px}
.head .small{font-size:10.5px;color:#7a6a6e;margin-top:3px;line-height:1.45}
h2.t{text-align:center;font-size:19px;letter-spacing:.3px;margin:14px 0 12px;color:#57091c}
.meta{display:flex;justify-content:space-between;font-size:13px;margin-bottom:12px}
.box{border:1px solid #e6d3d7;background:#faf4f5;border-radius:10px;padding:12px 16px;display:grid;grid-template-columns:1fr 1fr;gap:10px 24px}
.f span{display:block;font-size:11px;color:#8a6f76}.f b{display:block;font-size:14px;color:#111827;margin-top:1px;word-break:break-word}
.rows{margin-top:14px}
.row{display:flex;justify-content:space-between;padding:7px 16px;font-size:13.5px;color:#374151}
.row.line{border-top:1px solid #ecdde0;margin-top:6px;padding-top:11px;font-weight:700;color:#111827}
.grand{display:flex;justify-content:space-between;background:#57091c;color:#ffd27d;border-radius:8px;padding:11px 16px;font-size:16px;font-weight:700;margin-top:10px}
.words{font-size:12px;font-style:italic;color:#8a6f76;margin:10px 16px 8px}
.gstnote{margin:10px 16px 0;padding:8px 12px;border:1px dashed #d4a24c;background:#fffaf0;border-radius:8px;font-size:11.5px;color:#57091c}
.gstnote .gh{font-weight:700;margin-bottom:3px}.gstnote div:not(.gh){display:flex;justify-content:space-between;padding:1px 0}
.row.strong{font-weight:700;color:#111827}
.bank{margin:16px 0 0;border:1px solid #e6d3d7;border-radius:10px;padding:10px 16px;font-size:12px;color:#374151}
.bank h4{font-size:12px;color:#57091c;margin-bottom:6px}
.bank div{display:flex;gap:8px;padding:2px 0}.bank span{color:#8a6f76;min-width:110px}
.foot{margin-top:auto;display:flex;justify-content:space-between;align-items:flex-end;padding-top:40px}
.foot .cg{font-size:11px;color:#a08a90;font-weight:700}
.sig{width:230px;text-align:center;position:relative}
.sig .imgs{height:70px;display:flex;align-items:flex-end;justify-content:center;gap:6px}
.sig .imgs img{max-height:64px;max-width:110px;object-fit:contain}
.sig .ln{border-top:2px solid #d4a24c;padding-top:6px;font-size:13px;font-weight:700;color:#1f2937}
.sig .dn{font-size:11px;color:#8a6f76;font-weight:400}
.wm{position:absolute;top:42%;left:50%;transform:translate(-50%,-50%) rotate(-25deg);font-size:90px;font-weight:800;color:rgba(185,28,28,.14);border:8px solid rgba(185,28,28,.14);padding:0 24px;border-radius:14px;pointer-events:none}
@page{size:A4;margin:0}
@media print{body{background:#fff}.bar,.ok{display:none!important}.page{margin:0;box-shadow:none;width:210mm;min-height:297mm}}
@media(max-width:800px){.page{width:auto;min-height:0;margin:10px 8px;padding:16px}.box{grid-template-columns:1fr}.head h1{font-size:19px}.sig{width:170px}}
</style>
</head>
<body>
<div class="bar">
    <a href="<?= h($backUrl) ?>">&larr; Back</a>
    <button type="button" onclick="window.print()">&#11015; Download PDF</button>
</div>
<?php if (!empty($_GET['created'])): ?><div class="ok">Receipt <b><?= h($r['receipt_no']) ?></b> saved. The student can now see it in their dashboard. Use <b>Download PDF</b> and choose &ldquo;Save as PDF&rdquo; as the printer.</div><?php endif; ?>

<div class="page">
    <?php if ($cancelled): ?><div class="wm">CANCELLED</div><?php endif; ?>

    <div class="head">
        <?php if ($logo): ?><img src="<?= h($logo) ?>" alt="Logo"><?php else: ?><div class="mark"><?= h(strtoupper(mb_substr($S['institute_name'], 0, 3))) ?></div><?php endif; ?>
        <div>
            <h1><?= h($S['institute_name']) ?></h1>
            <?php if ($S['tagline'] !== ''): ?><div class="tag"><?= h($S['tagline']) ?></div><?php endif; ?>
            <div class="small">
                <?php if ($S['address'] !== ''): ?><?= h($S['address']) ?><br><?php endif; ?>
                <?= h(implode('   |   ', $contact)) ?>
                <?php if ($S['gst'] !== '' || $S['pan'] !== ''): ?><br><?= $S['gst'] !== '' ? 'GSTIN: ' . h($S['gst']) : '' ?><?= ($S['gst'] !== '' && $S['pan'] !== '') ? '   |   ' : '' ?><?= $S['pan'] !== '' ? 'PAN: ' . h($S['pan']) : '' ?><?php endif; ?>
            </div>
        </div>
    </div>

    <h2 class="t">FEE RECEIPT</h2>
    <div class="meta"><div><b>Receipt No:</b> <?= h($r['receipt_no']) ?></div><div><b>Date:</b> <?= h($fmtDate) ?></div></div>

    <div class="box">
        <?= $field('Student Name', $r['student_name']) ?>
        <?= $field("Father's Name", $r['father_name']) ?>
        <?= $field('Course', $r['course']) ?>
        <?= $field('Batch', $r['batch']) ?>
        <?= $field('Admission Number', $r['enrollment_no']) ?>
        <?= $field('Mobile Number', $r['mobile']) ?>
        <?= $field('Payment Mode', $r['payment_mode']) ?>
        <?= $field('Transaction ID', $r['transaction_id']) ?>
    </div>

    <?php $incl = (int)($r['gst_mode'] ?? 0) === 1; ?>
    <div class="rows">
        <div class="row"><span>Course Fee</span><span><?= h(fmt_rs($r['course_fee'])) ?></span></div>
        <?php if ($r['registration_fee'] > 0): ?><div class="row"><span>Registration Fee</span><span><?= h(fmt_rs($r['registration_fee'])) ?></span></div><?php endif; ?>
        <?php if ($r['material_fee'] > 0): ?><div class="row"><span>Study Material Fee</span><span><?= h(fmt_rs($r['material_fee'])) ?></span></div><?php endif; ?>
        <?php if ($r['other_charges'] > 0): ?><div class="row"><span>Other Charges</span><span><?= h(fmt_rs($r['other_charges'])) ?></span></div><?php endif; ?>
        <div class="row"><span>Discount</span><span>- <?= h(fmt_rs($r['discount'])) ?></span></div>
        <div class="row line"><span><?= $incl ? 'Total Fee (inclusive of GST)' : 'Subtotal' ?></span><span><?= h(fmt_rs($r['subtotal'])) ?></span></div>
        <?php if (!$incl): ?>
            <?php if ($r['cgst_amt'] > 0): ?><div class="row"><span>CGST (<?= h(rtrim(rtrim(number_format($r['cgst_pct'], 2), '0'), '.')) ?>%)</span><span><?= h(fmt_rs($r['cgst_amt'])) ?></span></div><?php endif; ?>
            <?php if ($r['sgst_amt'] > 0): ?><div class="row"><span>SGST (<?= h(rtrim(rtrim(number_format($r['sgst_pct'], 2), '0'), '.')) ?>%)</span><span><?= h(fmt_rs($r['sgst_amt'])) ?></span></div><?php endif; ?>
        <?php endif; ?>
    </div>
    <div class="grand"><span>Grand Total</span><span><?= h(fmt_rs($r['grand_total'])) ?></span></div>
    <?php if ($incl && ($r['cgst_amt'] > 0 || $r['sgst_amt'] > 0)): $taxable = $r['subtotal'] - $r['cgst_amt'] - $r['sgst_amt']; ?>
    <div class="gstnote">
        <div class="gh">GST included in the above amount &mdash; no extra charge</div>
        <div><span>Taxable Value</span><span><?= h(fmt_rs($taxable)) ?></span></div>
        <?php if ($r['cgst_amt'] > 0): ?><div><span>CGST @ <?= h(rtrim(rtrim(number_format($r['cgst_pct'], 2), '0'), '.')) ?>%</span><span><?= h(fmt_rs($r['cgst_amt'])) ?></span></div><?php endif; ?>
        <?php if ($r['sgst_amt'] > 0): ?><div><span>SGST @ <?= h(rtrim(rtrim(number_format($r['sgst_pct'], 2), '0'), '.')) ?>%</span><span><?= h(fmt_rs($r['sgst_amt'])) ?></span></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="words">Amount in Words: <?= h(inr_words($r['grand_total'])) ?></div>

    <div class="rows" style="margin-top:0">
        <div class="row"><span>Previously Paid</span><span><?= h(fmt_rs($r['previously_paid'])) ?></span></div>
        <div class="row"><span>Amount Paid (this receipt)</span><span><?= h(fmt_rs($r['amount_paid'])) ?></span></div>
        <div class="row strong"><span>Balance Due</span><span><?= h(fmt_rs($r['balance_due'])) ?></span></div>
    </div>

    <?php if ($showBank): ?>
    <div class="bank"><h4>Bank / UPI Details</h4>
        <?php foreach ([['Account Holder', $S['bank_holder']], ['Bank', $S['bank_name']], ['Account No.', $S['bank_account']], ['IFSC', $S['bank_ifsc']], ['Branch', $S['bank_branch']], ['UPI ID', $S['upi_id']]] as $b)
            if ($b[1] !== '') echo '<div><span>' . h($b[0]) . '</span><b>' . h($b[1]) . '</b></div>'; ?>
    </div>
    <?php endif; ?>

    <div class="foot">
        <div class="cg">This is a computer-generated receipt.</div>
        <div class="sig">
            <div class="imgs"><?php if ($stamp): ?><img src="<?= h($stamp) ?>" alt="Stamp"><?php endif; ?><?php if ($sign): ?><img src="<?= h($sign) ?>" alt="Signature"><?php endif; ?></div>
            <div class="ln">Authorized Signatory<?php if ($S['director_name'] !== ''): ?><div class="dn"><?= h($S['director_name']) ?></div><?php endif; ?></div>
        </div>
    </div>
</div>
</body>
</html>
