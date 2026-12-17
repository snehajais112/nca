<?php
// Dynamic XML sitemap (served as /sitemap.xml via .htaccess)
define('DB_SOFT_FAIL', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/site.php';

header('Content-Type: application/xml; charset=utf-8');
$base = app_base_url();
$urls = [
    [$base . '/', date('Y-m-d'), 'weekly', '1.0'],
    [$base . '/verify.php', null, 'monthly', '0.7'],
];
if (!empty($conn)) {
    $res = $conn->query("SELECT id, created_at FROM courses WHERE is_active = 1 AND (COALESCE(about,'')<>'' OR COALESCE(syllabus,'')<>'' OR COALESCE(benefits,'')<>'' OR COALESCE(outcomes,'')<>'' OR COALESCE(projects,'')<>'' OR COALESCE(careers,'')<>'' OR COALESCE(faqs,'')<>'') ORDER BY sort_order ASC, id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $urls[] = [$base . '/course.php?id=' . (int)$r['id'], date('Y-m-d', strtotime($r['created_at'])), 'monthly', '0.8'];
        }
    }
}
echo '<' . '?xml version="1.0" encoding="UTF-8"?' . ">\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n    <loc>" . htmlspecialchars($u[0], ENT_XML1, 'UTF-8') . "</loc>\n";
    if ($u[1]) echo "    <lastmod>" . $u[1] . "</lastmod>\n";
    echo "    <changefreq>" . $u[2] . "</changefreq>\n    <priority>" . $u[3] . "</priority>\n  </url>\n";
}
echo "</urlset>\n";
