<?php
// Shared SEO helpers. Values come from Admin > Settings > SEO & Google (stored with the other institute settings).
function seo_og_image($base) {
    foreach (['og_image', 'logo'] as $k) { $u = inst_img($k); if ($u !== '') return rtrim($base, '/') . '/' . $u; }
    return '';
}
// Extra <head> tags: keywords, Search Console / Bing verification, Google Analytics.
function seo_extra_head() {
    $o = '';
    $kw = trim(inst('seo_keywords'));
    if ($kw !== '') $o .= '<meta name="keywords" content="' . htmlspecialchars($kw, ENT_QUOTES, 'UTF-8') . '">' . "\n";
    $g = trim(inst('gsc_verify'));  if (preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $g)) $o .= '<meta name="google-site-verification" content="' . $g . '">' . "\n";
    $b = trim(inst('bing_verify')); if (preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $b)) $o .= '<meta name="msvalidate.01" content="' . $b . '">' . "\n";
    $ga = strtoupper(trim(inst('ga_id')));
    if (preg_match('/^(G|GTM|AW)-[A-Z0-9]{4,}$/', $ga)) {
        if (strpos($ga, 'GTM-') === 0) $o .= "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','$ga');</script>\n";
        else $o .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga . '"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag("js",new Date());gtag("config","' . $ga . '");</script>' . "\n";
    }
    return $o;
}
// Adds logo, image, social profiles and service area to the Organization schema node.
function seo_enrich_org(&$org, $base) {
    $img = seo_og_image($base);
    if ($img !== '') { $org['logo'] = $img; $org['image'] = $img; }
    $same = array_values(array_filter(array_map('inst', ['facebook', 'instagram', 'linkedin', 'youtube', 'twitter'])));
    if ($same) $org['sameAs'] = $same;
    $org['areaServed'] = ['Noida', 'Delhi NCR', 'Greater Noida', 'Ghaziabad'];
}
