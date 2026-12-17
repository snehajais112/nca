<?php
// HR > Letters: the printable A4 page.
//   letter_print.php?id=N               preview (toolbar)            - needs hr.documents.view
//   letter_print.php?id=N&embed=1       preview without toolbar (used inside letter_view.php)
//   letter_print.php?id=N&print=1       opens the print dialog       - needs hr.documents.download, not for drafts
//   letter_print.php?id=N&dl=1          same, with "Save as PDF" tip - needs hr.documents.download, not for drafts
//   letter_print.php?tpl=N              template preview with sample data - needs hr.templates.manage
// The content comes from the database and is only delivered to a logged-in admin with the right permission - there is no public file or URL.
require_once __DIR__ . '/_hr_ui.php';

function lp_headers() {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, private');
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
}

$tplId = (int)($_GET['tpl'] ?? 0);
if ($tplId > 0) {
    hr_guard('hr.templates.manage');
    $tpl = hrl_template($conn, $tplId);
    if (!$tpl) { http_response_code(404); exit('Template not found'); }
    [$doc, $d] = hrl_sample_doc($tpl['doc_type'], $tpl);
    lp_headers();
    echo hrl_page($doc, $d, !empty($_GET['embed']) ? 'embed' : 'view', 'letter_templates.php');
    exit;
}

hr_guard('hr.documents.view');
$id = (int)($_GET['id'] ?? 0);
$doc = hrl_doc($conn, $id);
if (!$doc) { http_response_code(404); exit('Document not found'); }

$print = !empty($_GET['print']); $dl = !empty($_GET['dl']); $embed = !empty($_GET['embed']);
$canDl = hr_can('hr.documents.download') && $doc['status'] !== 'Draft';
if (($print || $dl) && !$canDl) {
    http_response_code(403);
    exit($doc['status'] === 'Draft' ? 'A draft cannot be printed. Generate the letter first.' : 'You do not have permission to download or print letters.');
}
if ($print || $dl) hrl_log_doc($conn, $dl ? 'Document Downloaded' : 'Document Printed', $doc);

$doc['_can_download'] = $canDl && !$embed;
lp_headers();
echo hrl_page($doc, $doc['data'], $dl ? 'dl' : ($print ? 'print' : ($embed ? 'embed' : 'view')), 'letter_view.php?id=' . $id);
