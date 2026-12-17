<?php
// Public certificate view + download: certificate.php?v=NCA-VR-XXXXXXXX
// (students reach this from the verification page or the QR code printed on the certificate)
session_start();
define('DB_SOFT_FAIL', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/certificate.php';
require_once __DIR__ . '/config/settings.php';
if (!function_exists('h')) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

header('X-Robots-Tag: noindex, nofollow');

$isAdmin = !empty($_SESSION['admin_ok']);
$vid  = cert_normalize_code($_GET['v'] ?? '');
$cert = null;
$blocked = false;
if (!empty($conn) && strpos($vid, VERIFY_PREFIX) === 0) {
    if (!$isAdmin && cert_rate_limited($conn)) {
        $blocked = true;
    } else {
        $cert = cert_find_by_vid($conn, $vid);
    }
}

$state = 'ok';
if ($blocked)                                          $state = 'limited';
elseif (!$cert)                                        $state = 'missing';
elseif ($cert['status'] !== 'Active' && !$isAdmin)     $state = 'revoked';

$data = null;
if ($cert && $state === 'ok') {
    $types = cert_types();
    $t = $types[$cert['cert_type']] ?? $types['Internship'];
    $data = [
        'name'      => $cert['student_name'],
        'typeLine'  => $t['line'],
        'verbText'  => $t['text'],
        'program'   => $cert['program'],
        'startDate' => cert_date($cert['start_date']),
        'endDate'   => cert_date($cert['end_date']),
        'issueDate' => cert_date($cert['issued_on']),
        'layout'    => cert_layout($cert['cert_type']),
        'duration'  => cert_duration($cert['start_date'], $cert['end_date']),
        'certNo'    => $cert['certificate_no'],
        'enrollId'  => $cert['enrollment_id'],
        'verifyId'  => $cert['verification_id'],
        'verifyUrl' => cert_verify_url($cert['verification_id']),
    ];
}
if ($state !== 'ok' && $state !== 'limited') http_response_code($state === 'missing' ? 404 : 410);
if ($state === 'limited') http_response_code(429);

$land = $data && $data['layout'] === 'landscape';
$assetV = function ($f) { return @filemtime(__DIR__ . '/' . $f) ?: 1; };
$title = $data ? ('Certificate of ' . $cert['student_name'] . ' - NCA IT Solution') : 'Certificate - NCA IT Solution';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="certificate/certificate.css?v=<?= $assetV('certificate/certificate.css') ?>">
<?php if ($land): ?>
    <link href="https://fonts.googleapis.com/css2?family=Great+Vibes&display=swap" rel="stylesheet">
    <style>@media screen{.ct-sheet{max-width:940px;aspect-ratio:1536/1024}.ct-note{max-width:940px}.ct-main{max-width:980px}}
    @media print{@page{size:297mm 198mm;margin:0}.ct-sheet{width:297mm;height:198mm;max-width:none}}</style>
<?php endif; ?>
<?= inst_favicon_tag() ?>
</head>
<body>

<header class="ct-top no-print">
    <a href="index.php" class="ct-brand"><?php [$bA, $bB] = inst_brand(); $lg = inst_img('logo'); ?><?php if ($lg): ?><img src="<?= h($lg) ?>" alt="" style="height:30px;width:auto;margin-right:6px;vertical-align:middle"><?php else: ?><strong><?= h($bA) ?></strong><?php endif; ?><span><?= h($bB) ?></span></a>
    <nav>
        <a href="verify.php">Verify another</a>
        <a href="index.php">Home</a>
    </nav>
</header>

<main class="ct-main">
<?php if ($state === 'ok'): ?>

    <?php if ($cert['status'] !== 'Active'): ?>
        <div class="ct-alert warn no-print">Admin preview: this certificate is <b>revoked</b> and is not valid.</div>
    <?php endif; ?>

    <div class="ct-head no-print">
        <div>
            <span class="ct-ok">&#10003; Verified certificate</span>
            <h1><?= h($cert['student_name']) ?></h1>
            <p><?= h($cert['program']) ?> &middot; <?= h($cert['certificate_no']) ?></p>
        </div>
        <div class="ct-actions">
            <button type="button" class="ct-btn primary" id="btnPdf">&#8681; Download PDF</button>
            <button type="button" class="ct-btn" id="btnImg">Download Image</button>
            <button type="button" class="ct-btn" id="btnPrint">Print</button>
            <button type="button" class="ct-btn" id="btnCopy">Copy verify link</button>
        </div>
    </div>

    <div class="ct-status no-print" id="certStatus" role="status" hidden></div>

    <div class="ct-sheet">
        <div class="ct-loading no-print" id="certLoading">Preparing your certificate&hellip;</div>
        <canvas id="certCanvas" data-bg="<?= $land ? 'certificate/assets/certificate-course-bg.jpg?v=' . $assetV('certificate/assets/certificate-course-bg.jpg') : 'certificate/assets/certificate-bg.png?v=' . $assetV('certificate/assets/certificate-bg.png') ?>"
                role="img" aria-label="Certificate of <?= h($cert['cert_type']) ?> awarded to <?= h($cert['student_name']) ?>"></canvas>
        <noscript><p class="ct-noscript">Please enable JavaScript to view and download the certificate.</p></noscript>
    </div>

    <p class="ct-note no-print">Anyone can confirm this certificate is genuine by scanning the QR code or entering
        <b><?= h($cert['verification_id']) ?></b> on <a href="verify.php">our verification page</a>.</p>

    <script>window.CERT_DATA = <?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="certificate/assets/qr.js?v=<?= $assetV('certificate/assets/qr.js') ?>"></script>
    <script src="certificate/assets/pdf-lib.min.js?v=<?= $assetV('certificate/assets/pdf-lib.min.js') ?>"></script>
    <script src="certificate/certificate.js?v=<?= $assetV('certificate/certificate.js') ?>"></script>

<?php elseif ($state === 'revoked'): ?>
    <div class="ct-msg">
        <div class="ic bad">!</div>
        <h1>Certificate revoked</h1>
        <p>This certificate (<?= h($cert['certificate_no']) ?>) is no longer valid. Please contact NCA IT Solution for details.</p>
        <a class="ct-btn primary" href="verify.php?code=<?= h(rawurlencode($cert['certificate_no'])) ?>">Check verification status</a>
    </div>
<?php elseif ($state === 'limited'): ?>
    <div class="ct-msg">
        <div class="ic bad">!</div>
        <h1>Too many requests</h1>
        <p>Please wait a few minutes and try again.</p>
        <a class="ct-btn primary" href="verify.php">Go to verification page</a>
    </div>
<?php else: ?>
    <div class="ct-msg">
        <div class="ic bad">?</div>
        <h1>Certificate not found</h1>
        <p>We could not find a certificate for this link. Check the Certificate Number or Verification ID printed on your certificate.</p>
        <a class="ct-btn primary" href="verify.php">Verify a certificate</a>
    </div>
<?php endif; ?>
</main>

</body>
</html>
