<?php
// Course details page: course.php?id=X
define('DB_SOFT_FAIL', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/site.php';
require_once __DIR__ . '/config/settings.php';

if (!function_exists('h')) { function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }
function inr($n) { $s = (string)(int)$n; $l = substr($s, -3); $r = substr($s, 0, -3); if ($r !== '') $l = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $r) . ',' . $l; return '₹' . $l; }
function lines($v) { return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$v)))); }

if (empty($conn)) { header('Location: index.php#courses'); exit; }

$id = (int)($_GET['id'] ?? 0);
$st = $conn->prepare("SELECT * FROM courses WHERE id = ? AND is_active = 1");
$st->bind_param('i', $id);
$st->execute();
$c = $st->get_result()->fetch_assoc();
if (!$c) { header('Location: index.php#courses'); exit; }

// enquiry popup ke liye saare active courses
$courses = [];
$res = $conn->query("SELECT title FROM courses WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
if ($res) while ($row = $res->fetch_assoc()) $courses[] = $row;

$img = trim($c['image'] ?? '');
if ($img !== '' && !preg_match('#^https?://#i', $img)) $img = ltrim($img, '/');
$price  = (int)($c['price'] ?? 0);
$orig   = (int)($c['original_price'] ?? 0);
$off    = ($orig > $price && $price > 0) ? (int)round(($orig - $price) / $orig * 100) : 0;
$rating = (float)($c['rating'] ?? 0);
$sections = [
    'Syllabus / What you\'ll learn'         => lines($c['syllabus'] ?? ''),
    'Benefits you get'                      => lines($c['benefits'] ?? ''),
    'What you\'ll be able to do (Upskilling)' => lines($c['outcomes'] ?? ''),
];
// ---------- page sections (all editable from Admin > Courses) ----------
$short = trim(preg_replace('/\s+course$/i', '', $c['title']));
$faqs = [];
foreach (lines($c['faqs'] ?? '') as $ln) { $p = explode('|', $ln, 2); if (count($p) === 2 && trim($p[0]) !== '' && trim($p[1]) !== '') $faqs[] = [trim($p[0]), trim($p[1])]; }
$secs = [];
if (trim((string)($c['about'] ?? '')) !== '') $secs[] = ['overview', $short . ' Course Overview', 'Overview'];
if (lines($c['syllabus'] ?? '')) $secs[] = ['syllabus', $short . ' Syllabus', 'Syllabus'];
if (lines($c['benefits'] ?? '') || lines($c['outcomes'] ?? '')) $secs[] = ['why', 'Why Learn ' . $short . '?', 'Why Learn'];
if (lines($c['projects'] ?? '')) $secs[] = ['projects', $short . ' Projects', 'Projects'];
if (lines($c['careers'] ?? '')) $secs[] = ['careers', $short . ' Career Opportunities', 'Careers'];
if (!empty($c['duration']) || trim((string)($c['duration_details'] ?? '')) !== '') $secs[] = ['duration', $short . ' Course Duration', 'Duration'];
if ($price > 0 || trim((string)($c['fees_details'] ?? '')) !== '') $secs[] = ['fees', $short . ' Course Fees', 'Fees'];
if ($faqs) $secs[] = ['faq', 'Frequently Asked Questions', 'FAQs'];
$has = function ($id) use ($secs) { foreach ($secs as $s) if ($s[0] === $id) return $s[1]; return false; };
// ---------- SEO ----------
$seoBase  = app_base_url();
require_once __DIR__ . '/config/seo.php';
$seoUrl   = $seoBase . '/course.php?id=' . (int)$c['id'];
$plain    = trim(preg_replace('/\s+/', ' ', strip_tags((string)($c['about'] ?? ''))));
if ($plain === '') $plain = 'Join the ' . $c['title'] . ' course at NCA IT Solution, Noida. Practical, job-oriented training with live projects and career support.';
$seoDesc  = mb_strlen($plain, 'UTF-8') > 155 ? rtrim(mb_substr($plain, 0, 152, 'UTF-8')) . '...' : $plain;
$seoTitle = $c['title'] . ' Course in Noida - Fees, Syllabus & Duration | NCA IT Solution';
$seoImg   = ($img !== '') ? (preg_match('#^https?://#i', $img) ? $img : $seoBase . '/' . $img) : '';
if ($seoImg === '') $seoImg = seo_og_image($seoBase);
$seoLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        array_filter([
            '@type' => 'Course',
            'name' => $c['title'],
            'description' => $seoDesc,
            'url' => $seoUrl,
            'image' => $seoImg ?: null,
            'educationalLevel' => $c['level'] ?: null,
            'timeRequired' => null,
            'provider' => ['@type' => 'EducationalOrganization', 'name' => SITE_NAME, 'url' => $seoBase . '/'],
            'offers' => $price > 0 ? ['@type' => 'Offer', 'price' => (string)$price, 'priceCurrency' => 'INR', 'availability' => 'https://schema.org/InStock', 'url' => $seoUrl] : null,
            'aggregateRating' => ($rating > 0 && (int)($c['reviews'] ?? 0) > 0) ? ['@type' => 'AggregateRating', 'ratingValue' => number_format($rating, 1, '.', ''), 'reviewCount' => (int)$c['reviews']] : null,
        ], function ($v) { return $v !== null; }),
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $seoBase . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Courses', 'item' => $seoBase . '/#courses'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $c['title'], 'item' => $seoUrl],
        ]],
    ],
];
if ($faqs) $seoLd['@graph'][] = ['@type' => 'FAQPage', 'mainEntity' => array_map(function ($f) { return ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]]; }, $faqs)];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($seoTitle) ?></title>
    <meta name="description" content="<?= h($seoDesc) ?>">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="<?= h($seoUrl) ?>">
    <meta name="theme-color" content="#57091c">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= h(SITE_NAME) ?>">
    <meta property="og:title" content="<?= h($seoTitle) ?>">
    <meta property="og:description" content="<?= h($seoDesc) ?>">
    <meta property="og:url" content="<?= h($seoUrl) ?>">
    <?php if ($seoImg !== ''): ?><meta property="og:image" content="<?= h($seoImg) ?>">
    <?php endif; ?><meta name="twitter:card" content="<?= $seoImg !== '' ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= h($seoTitle) ?>">
    <meta name="twitter:description" content="<?= h($seoDesc) ?>">
    <?= seo_extra_head() ?>
    <script type="application/ld+json"><?= json_encode($seoLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="enquiry/enquiry.css?v=<?= filemtime(__DIR__ . '/enquiry/enquiry.css') ?>">
    <link rel="stylesheet" href="course.css?v=<?= filemtime(__DIR__ . '/course.css') ?>">
<?= inst_favicon_tag() ?>
</head>
<body class="cd-body">

<header class="cd-top">
    <a href="index.php" class="cd-logo"><?php [$bA, $bB] = inst_brand(); $lg = inst_img('logo'); ?><?php if ($lg): ?><img src="<?= h($lg) ?>" alt="<?= h(inst('institute_name')) ?> logo" style="height:30px;width:auto;margin-right:6px;vertical-align:middle"><?php else: ?><strong><?= h($bA) ?></strong><?php endif; ?><span><?= h($bB) ?></span></a>
    <a href="index.php#courses" class="cd-back">← Back to all courses</a>
</header>

<main class="cd-wrap">
    <div class="cd-main">
        <?php if (!empty($c['level'])): ?><span class="cd-level"><?= h($c['level']) ?></span><?php endif; ?>
        <h1><?= h($c['title']) ?></h1>

        <div class="cd-stats">
            <?php if ($rating > 0): ?><span><b class="star">★</b> <b><?= h(number_format($rating, 1)) ?></b><?php if (!empty($c['reviews'])): ?> (<?= (int)$c['reviews'] ?> ratings)<?php endif; ?></span><?php endif; ?>
            <?php if (!empty($c['students'])): ?><span>👨‍🎓 <?= h($c['students']) ?> Students</span><?php endif; ?>
            <?php if (!empty($c['duration'])): ?><span>⏳ <?= h($c['duration']) ?></span><?php endif; ?>
            <?php if (!empty($c['lectures'])): ?><span>🎬 <?= (int)$c['lectures'] ?> Lectures</span><?php endif; ?>
        </div>

        <?php if (count($secs) > 1): ?><nav class="cd-tabs" aria-label="Course sections"><?php foreach ($secs as $s): ?><a href="#<?= h($s[0]) ?>"><?= h($s[2]) ?></a><?php endforeach; ?></nav><?php endif; ?>

        <?php if ($t = $has('overview')): ?><section class="cd-sec" id="overview"><h2><?= h($t) ?></h2><p><?= nl2br(h($c['about'])) ?></p></section><?php endif; ?>

        <?php if ($t = $has('syllabus')): ?><section class="cd-sec" id="syllabus"><h2><?= h($t) ?></h2>
            <ul class="cd-list"><?php foreach (lines($c['syllabus']) as $it): if ($it[0] === '#'): ?></ul><h3 class="cd-mod"><?= h(ltrim($it, "# ")) ?></h3><ul class="cd-list"><?php else: ?><li><?= h($it) ?></li><?php endif; endforeach; ?></ul></section><?php endif; ?>

        <?php if ($t = $has('why')): ?><section class="cd-sec" id="why"><h2><?= h($t) ?></h2>
            <?php if (lines($c['benefits'] ?? '')): ?><ul class="cd-list"><?php foreach (lines($c['benefits']) as $it): ?><li><?= h($it) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (lines($c['outcomes'] ?? '')): ?><h3 class="cd-mod">What you'll be able to do</h3><ul class="cd-list"><?php foreach (lines($c['outcomes']) as $it): ?><li><?= h($it) ?></li><?php endforeach; ?></ul><?php endif; ?></section><?php endif; ?>

        <?php if ($t = $has('projects')): ?><section class="cd-sec" id="projects"><h2><?= h($t) ?></h2><div class="cd-cards"><?php foreach (lines($c['projects']) as $i => $it): ?><div class="cd-card"><b>Project <?= $i + 1 ?></b><span><?= h($it) ?></span></div><?php endforeach; ?></div></section><?php endif; ?>

        <?php if ($t = $has('careers')): ?><section class="cd-sec" id="careers"><h2><?= h($t) ?></h2><div class="cd-chips"><?php foreach (lines($c['careers']) as $it): ?><span><?= h($it) ?></span><?php endforeach; ?></div></section><?php endif; ?>

        <?php if ($t = $has('duration')): ?><section class="cd-sec" id="duration"><h2><?= h($t) ?></h2>
            <div class="cd-facts"><?php if (!empty($c['duration'])): ?><div><small>Duration</small><b><?= h($c['duration']) ?></b></div><?php endif; ?><?php if (!empty($c['lectures'])): ?><div><small>Lectures</small><b><?= (int)$c['lectures'] ?></b></div><?php endif; ?><?php if (!empty($c['level'])): ?><div><small>Level</small><b><?= h($c['level']) ?></b></div><?php endif; ?></div>
            <?php if (trim((string)($c['duration_details'] ?? '')) !== ''): ?><p><?= nl2br(h($c['duration_details'])) ?></p><?php endif; ?></section><?php endif; ?>

        <?php if ($t = $has('fees')): ?><section class="cd-sec" id="fees"><h2><?= h($t) ?></h2>
            <?php if ($price > 0): ?><div class="cd-fee"><?php if ($off): ?><del><?= h(inr($orig)) ?></del><?php endif; ?><strong><?= h(inr($price)) ?></strong><?php if ($off): ?><em><?= $off ?>% OFF</em><?php endif; ?></div><?php endif; ?>
            <?php if (trim((string)($c['fees_details'] ?? '')) !== ''): ?><p><?= nl2br(h($c['fees_details'])) ?></p><?php endif; ?>
            <p><a href="#" class="cd-enroll cd-inline" data-enquire data-course="<?= h($c['title']) ?>" data-source="Course Page - Fees">Enquire about fees</a></p></section><?php endif; ?>

        <?php if ($t = $has('faq')): ?><section class="cd-sec" id="faq"><h2><?= h($t) ?></h2><?php foreach ($faqs as $f): ?><details class="cd-faq"><summary><?= h($f[0]) ?></summary><p><?= nl2br(h($f[1])) ?></p></details><?php endforeach; ?></section><?php endif; ?>
    </div>

    <aside class="cd-side">
        <?php if ($img !== ''): ?><img src="<?= h($img) ?>" alt="<?= h($c['title']) ?>"><?php endif; ?>
        <div class="cd-side-body">
            <?php if ($price > 0): ?>
            <div class="course-price">
                <?php if ($off): ?><del><?= h(inr($orig)) ?></del><?php endif; ?>
                <strong><?= h(inr($price)) ?></strong>
                <?php if ($off): ?><em><?= $off ?>% OFF</em><?php endif; ?>
            </div>
            <?php endif; ?>
            <a href="#" class="cd-enroll" data-enquire data-course="<?= h($c['title']) ?>" data-source="Course Page - Enroll Now">Enroll Now</a>
        </div>
    </aside>
</main>

<?php include __DIR__ . '/config/enquiry_modal.php'; ?>
<script src="enquiry/enquiry.js?v=<?= filemtime(__DIR__ . '/enquiry/enquiry.js') ?>"></script>
</body>
</html>
