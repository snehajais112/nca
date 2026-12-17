<?php
// Public certificate verification portal: verify.php  (or verify.php?code=NCA-CERT-2026-0001 / NCA-VR-8F2C1A9D)
define('DB_SOFT_FAIL', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/certificate.php';
require_once __DIR__ . '/config/settings.php';
if (!function_exists('h')) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$raw = trim((string)($_GET['code'] ?? ($_GET['id'] ?? '')));
$searched = ($raw !== '');
$code = cert_normalize_code($raw);
$cert = null;
$state = 'idle';   // idle | found | revoked | notfound | invalid | limited | error

if ($searched) {
    if (empty($conn))                   $state = 'error';
    elseif (strlen($code) < 6)          $state = 'invalid';
    elseif (cert_rate_limited($conn))   $state = 'limited';
    else {
        $cert = cert_find($conn, $code);
        if (!$cert)                              $state = 'notfound';
        elseif ($cert['status'] !== 'Active')    $state = 'revoked';
        else                                     $state = 'found';
    }
    header('X-Robots-Tag: noindex, nofollow');
}

$base   = app_base_url();
$canon  = $base . '/verify.php';
$title  = 'Certificate Verification - Verify NCA IT Solution Certificate Online';
$desc   = 'Official certificate verification portal of NCA IT Solution, Noida. Enter your Certificate Number or Verification ID (or scan the QR code) to instantly confirm the authenticity of an internship or course certificate.';
$assetV = function ($f) { return @filemtime(__DIR__ . '/' . $f) ?: 1; };

$faq = [
    ['Where can I find the Certificate Number or Verification ID?', 'Both are printed on your NCA IT Solution certificate. The Certificate Number looks like NCA-CERT-2026-0001 and the Verification ID looks like NCA-VR-8F2C1A9D. You can also scan the QR code on the certificate.'],
    ['How do I verify an NCA IT Solution certificate?', 'Type the Certificate Number or Verification ID in the box above and press Verify. If the certificate is genuine, you will see the student name, program, duration and issue date.'],
    ['What if my certificate is not found?', 'Check for typing mistakes first. If the details are correct and the certificate still cannot be found, contact ' . inst('institute_name') . ' on ' . inst('phone') . ' or ' . inst('email') . '.'],
];
$ld = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'WebPage', '@id' => $canon . '#webpage', 'url' => $canon, 'name' => $title, 'description' => $desc,
         'isPartOf' => ['@type' => 'WebSite', 'name' => SITE_NAME, 'url' => $base . '/'],
         'inLanguage' => 'en-IN'],
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $base . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Certificate Verification', 'item' => $canon],
        ]],
        ['@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) {
            return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]];
        }, $faq)],
    ],
];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($title) ?></title>
    <meta name="description" content="<?= h($desc) ?>">
    <?php require_once __DIR__ . '/config/seo.php'; echo seo_extra_head(); ?>
    <?php if ($searched): ?><meta name="robots" content="noindex, nofollow"><?php else: ?><meta name="robots" content="index, follow, max-image-preview:large"><?php endif; ?>
    <link rel="canonical" href="<?= h($canon) ?>">
    <meta name="theme-color" content="#57091c">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= h(SITE_NAME) ?>">
    <meta property="og:title" content="<?= h($title) ?>">
    <meta property="og:description" content="<?= h($desc) ?>">
    <meta property="og:url" content="<?= h($canon) ?>">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= h($title) ?>">
    <meta name="twitter:description" content="<?= h($desc) ?>">
    <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="certificate/verify.css?v=<?= $assetV('certificate/verify.css') ?>">
<?= inst_favicon_tag() ?>
</head>
<body class="vf-body">

<header class="vf-top">
    <a href="index.php" class="vf-top-brand" aria-label="NCA IT Solution home"><?php [$bA, $bB] = inst_brand(); $lg = inst_img('logo'); ?><?php if ($lg): ?><img src="<?= h($lg) ?>" alt="" style="height:30px;width:auto;margin-right:6px;vertical-align:middle"><?php else: ?><strong><?= h($bA) ?></strong><?php endif; ?><span><?= h($bB) ?></span></a>
    <nav class="vf-top-nav" aria-label="Main">
        <a href="index.php">Home</a>
        <a href="index.php#courses" class="hide-sm">Courses</a>
        <a href="index.php#internship" class="hide-sm">Internship</a>
        <a href="verify.php" class="active">Verify Certificate</a>
        <a href="index.php#contact" class="hide-sm">Contact</a>
    </nav>
</header>

<main>
<section class="vf-hero">
    <div class="vf-brand"><span class="vf-logo" aria-hidden="true"><?= h(strtoupper(mb_substr(inst('institute_name'), 0, 3))) ?></span><span><?= h(inst('institute_name')) ?></span></div>
    <span class="vf-badge">OFFICIAL VERIFICATION PORTAL</span>
    <h1>Certificate Verification</h1>
    <p class="vf-sub">Enter the Certificate Number or Verification ID printed on your NCA IT Solution certificate to instantly confirm its authenticity.</p>

    <form class="vf-form" method="get" action="verify.php#result" role="search" id="vfForm">
        <span class="vf-ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></span>
        <label class="sr-only" for="vfCode">Certificate Number or Verification ID</label>
        <input id="vfCode" name="code" type="text" value="<?= h($raw) ?>" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. NCA-CERT-2026-0001 or NCA-VR-8F2C1A9D" required>
        <button type="submit">Verify</button>
    </form>

    <div id="result" class="vf-result-wrap" role="status" aria-live="polite">
    <?php if ($state === 'found'): ?>
        <article class="vf-result ok">
            <div class="vf-res-head">
                <span class="vf-res-ic" aria-hidden="true">&#10003;</span>
                <div><h2>Certificate Verified</h2><p>This certificate is genuine and was issued by NCA IT Solution.</p></div>
            </div>
            <dl class="vf-grid">
                <div><dt>Student Name</dt><dd><?= h($cert['student_name']) ?></dd></div>
                <div><dt>Certificate Type</dt><dd><?= h($cert['cert_type']) ?></dd></div>
                <div class="wide"><dt>Program / Role</dt><dd><?= h($cert['program']) ?></dd></div>
                <div><dt>Duration</dt><dd><?= h(cert_date($cert['start_date'])) ?> &ndash; <?= h(cert_date($cert['end_date'])) ?></dd></div>
                <div><dt>Issue Date</dt><dd><?= h(cert_date($cert['issued_on'])) ?></dd></div>
                <div><dt>Certificate Number</dt><dd><?= h($cert['certificate_no']) ?></dd></div>
                <div><dt>Enrollment ID</dt><dd><?= h($cert['enrollment_id']) ?></dd></div>
                <div><dt>Verification ID</dt><dd><?= h($cert['verification_id']) ?></dd></div>
                <div><dt>Status</dt><dd><span class="vf-pill ok">Valid</span></dd></div>
            </dl>
            <div class="vf-res-act">
                <a class="vf-cta" href="certificate.php?v=<?= h(rawurlencode($cert['verification_id'])) ?>">View &amp; Download Certificate</a>
            </div>
        </article>
    <?php elseif ($state === 'revoked'): ?>
        <article class="vf-result warn">
            <div class="vf-res-head">
                <span class="vf-res-ic" aria-hidden="true">!</span>
                <div><h2>Certificate Revoked</h2><p>Certificate <b><?= h($cert['certificate_no']) ?></b> exists but is <b>no longer valid</b>. Please contact NCA IT Solution for details.</p></div>
            </div>
        </article>
    <?php elseif ($state === 'notfound'): ?>
        <article class="vf-result bad">
            <div class="vf-res-head">
                <span class="vf-res-ic" aria-hidden="true">&times;</span>
                <div><h2>No certificate found</h2><p>We could not find a certificate for <b><?= h($code) ?></b>. Please check the number and try again, or contact us on <a href="tel:+918287584509">+91 8287584509</a>.</p></div>
            </div>
        </article>
    <?php elseif ($state === 'invalid'): ?>
        <article class="vf-result bad"><div class="vf-res-head"><span class="vf-res-ic" aria-hidden="true">&times;</span><div><h2>Invalid input</h2><p>Please enter the full Certificate Number (e.g. NCA-CERT-2026-0001) or Verification ID (e.g. NCA-VR-8F2C1A9D).</p></div></div></article>
    <?php elseif ($state === 'limited'): ?>
        <article class="vf-result warn"><div class="vf-res-head"><span class="vf-res-ic" aria-hidden="true">!</span><div><h2>Too many attempts</h2><p>Please wait a few minutes and try again.</p></div></div></article>
    <?php elseif ($state === 'error'): ?>
        <article class="vf-result warn"><div class="vf-res-head"><span class="vf-res-ic" aria-hidden="true">!</span><div><h2>Service unavailable</h2><p>Verification is temporarily unavailable. Please try again shortly.</p></div></div></article>
    <?php endif; ?>
    </div>
</section>

<section class="vf-section" aria-labelledby="howTitle">
    <h2 id="howTitle">How certificate verification works</h2>
    <ol class="vf-steps">
        <li><b>Find the ID</b><span>Look for the Certificate Number or Verification ID on the certificate, or scan its QR code.</span></li>
        <li><b>Enter &amp; verify</b><span>Type it into the box above and press Verify.</span></li>
        <li><b>See the result</b><span>Instantly view the student name, program, duration and validity status.</span></li>
    </ol>
</section>

<section class="vf-section" aria-labelledby="faqTitle">
    <h2 id="faqTitle">Frequently asked questions</h2>
    <div class="vf-faq">
        <?php foreach ($faq as $f): ?>
        <details><summary><?= h($f[0]) ?></summary><p><?= h($f[1]) ?></p></details>
        <?php endforeach; ?>
    </div>
</section>
</main>

<footer class="vf-foot">
    <p>&copy; <?= date('Y') ?> <?= h(inst('institute_name')) ?> &middot; <?= h(inst('address')) ?> &middot; <a href="mailto:<?= h(inst('email')) ?>"><?= h(inst('email')) ?></a></p>
</footer>

<script>
(function () {
    var f = document.getElementById('vfForm'), i = document.getElementById('vfCode');
    if (!f || !i) return;
    f.addEventListener('submit', function () {
        i.value = i.value.replace(/\s+/g, '').toUpperCase();
        var b = f.querySelector('button'); if (b) { b.disabled = true; b.textContent = 'Checking…'; }
    });
    <?php if ($searched): ?>var r = document.getElementById('result'); if (r && r.scrollIntoView) r.scrollIntoView({ block: 'nearest' });<?php endif; ?>
})();
</script>
</body>
</html>
