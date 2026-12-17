<?php
// Site-wide settings (SEO canonical, QR links, sitemap). CHANGE SITE_URL to your live domain.
if (!defined('SITE_URL'))  define('SITE_URL', 'https://www.ncaitnoida.com');
if (!defined('SITE_NAME')) define('SITE_NAME', 'NCA IT Solution');

// Base URL of this app. On localhost it is auto-detected so links/QR work while testing;
// on the live domain SITE_URL is used.
function app_base_url() {
    static $base = null;
    if ($base !== null) return $base;
    $host  = $_SERVER['HTTP_HOST'] ?? '';
    $local = ($host === '' || preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', $host));
    if (!$local && SITE_URL !== '') {
        $base = rtrim(SITE_URL, '/');
        return $base;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $root  = str_replace('\\', '/', dirname(__DIR__));
    $doc   = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $rel   = ($doc !== '' && strpos($root, $doc) === 0) ? substr($root, strlen($doc)) : '';
    $base  = ($https ? 'https://' : 'http://') . ($host !== '' ? $host : 'localhost') . $rel;
    return $base;
}
