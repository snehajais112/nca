<?php
// HR > Letters: one document - preview, status workflow (Draft > Generated > Issued, or Cancelled), download / print, audit trail.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.documents.view');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$doc = hrl_doc($conn, $id);
if (!$doc) { hr_flash('err', 'Document not found.'); hr_redirect('letters.php'); }
$T = hrl_types()[$doc['doc_type']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $act = $_POST['action'] ?? '';
    $go = 'letter_view.php?id=' . $id;
    if ($act === 'generate' && hr_can('hr.documents.create')) {
        [$ok, $m] = hrl_generate($conn, $id);
        hr_flash($ok ? 'ok' : 'err', $ok ? "Letter generated. Document number: $m. Review it, then issue it." : $m);
    } elseif ($act === 'issue' && hr_can('hr.documents.issue')) {
        [$ok, $m] = hrl_issue($conn, $id);
        hr_flash($ok ? 'ok' : 'err', $ok ? "Letter $m is now issued." : $m);
    } elseif ($act === 'cancel' && hr_can('hr.documents.cancel')) {
        [$ok, $m] = hrl_cancel($conn, $id, (string)($_POST['reason'] ?? ''));
        hr_flash($ok ? 'ok' : 'err', $ok ? "Letter $m was cancelled. It stays in the history." : $m);
    } elseif ($act === 'delete_draft' && hr_can('hr.documents.edit')) {
        [$ok, $m] = hrl_delete_draft($conn, $id);
        if ($ok) { hr_flash('ok', 'Draft deleted.'); hr_redirect('letters.php?type=' . $doc['doc_type']); }
        hr_flash('err', $m);
    } else hr_flash('err', 'Action not allowed.');
    hr_redirect($go);
}

$st = $doc['status']; $d = $doc['data'];
$canDl = hr_can('hr.documents.download');
$missing = $st === 'Draft' ? hrl_missing($doc['doc_type'], $d, hrl_vars($d, $doc, hrl_company())) : [];
$tpl = $doc['template_id'] ? hrl_template($conn, $doc['template_id']) : null;
$steps = ['Draft', 'Preview', 'Generate', 'Issue', 'Download / Print'];
$cur = ['Draft' => 1, 'Generated' => 3, 'Issued' => 4, 'Cancelled' => -1][$st];
$ph = implode(',', array_fill(0, count(hrl_doc_actions()), '?'));
$logs = hr_rows($conn, "SELECT actor, action, details, created_at FROM hrm_activity_logs WHERE entity_id = ? AND employee_id = ? AND action IN ($ph) ORDER BY id DESC LIMIT 50",
                'ii' . str_repeat('s', count(hrl_doc_actions())), array_merge([$id, (int)$doc['employee_id']], hrl_doc_actions()));
function lv_row($l, $v, $raw = false) { echo '<div><small>' . e($l) . '</small><span>' . (($v === null || $v === '') ? '<span class="muted">-</span>' : ($raw ? $v : e($v))) . '</span></div>'; }
function lv_dt($t) { return $t ? date('d-m-Y h:i A', strtotime($t)) : ''; }

hr_head($T['label'], 'letters.php?type=' . $doc['doc_type'], $T['label'] . ' ' . $doc['document_number']);
?>
<div class="pagehead"><h1><?= e($T['label']) ?> <?= hr_pill($st) ?></h1>
    <div class="acts noprint"><a class="btn alt" href="letters.php?type=<?= e($doc['doc_type']) ?>">&larr; All <?= e($T['plural']) ?></a>
        <a class="btn alt" href="employee_profile.php?id=<?= (int)$doc['employee_id'] ?>&amp;tab=letters">Employee profile</a></div></div>

<div class="panel noprint">
    <?php if ($st === 'Cancelled'): ?><div class="flash err">This letter was cancelled on <?= e(lv_dt($doc['cancelled_at'])) ?> by <?= e($doc['cancelled_by']) ?>. Reason: <?= e($doc['cancellation_reason']) ?>. The document number <?= e($doc['document_number']) ?> stays reserved and is never reused.</div>
    <?php else: ?><ol class="wflow"><?php foreach ($steps as $i => $s): ?><li class="<?= $i < $cur ? 'done' : ($i === $cur ? 'cur' : '') ?>"><?= e($s) ?></li><?php endforeach; ?></ol><?php endif; ?>

    <?php if ($missing): ?><div class="flash err">Before generating, fill in: <b><?= e(implode(', ', $missing)) ?></b>. <?php if (hr_can('hr.documents.edit')): ?><a href="letter_form.php?id=<?= $id ?>"><u>Edit the draft</u></a><?php endif; ?></div><?php endif; ?>

    <div class="acts" style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if ($st === 'Draft'): ?>
        <?php if (hr_can('hr.documents.edit')): ?><a class="btn alt" href="letter_form.php?id=<?= $id ?>">Edit draft</a><?php endif; ?>
        <?php if (hr_can('hr.documents.create')): ?><?= hr_post_btn('letter_view.php', ['id' => $id, 'action' => 'generate'], 'Generate letter', 'btn', 'Generate this letter? A permanent document number is assigned and the wording is frozen. You can no longer edit it afterwards.') ?><?php endif; ?>
        <?php if (hr_can('hr.documents.edit')): ?><?= hr_post_btn('letter_view.php', ['id' => $id, 'action' => 'delete_draft'], 'Delete draft', 'btn danger', 'Delete this draft permanently?') ?><?php endif; ?>
    <?php elseif ($st === 'Generated' && hr_can('hr.documents.issue')): ?>
        <?= hr_post_btn('letter_view.php', ['id' => $id, 'action' => 'issue'], 'Issue letter', 'btn green', 'Issue this letter? It becomes the official document.') ?>
    <?php endif; ?>
    <?php if ($canDl && $st !== 'Draft'): ?>
        <a class="btn" href="letter_print.php?id=<?= $id ?>&amp;dl=1" target="_blank" rel="noopener">Download PDF</a>
        <a class="btn alt" href="letter_print.php?id=<?= $id ?>&amp;print=1" target="_blank" rel="noopener">Print</a>
    <?php endif; ?>
    <a class="btn alt" href="letter_print.php?id=<?= $id ?>" target="_blank" rel="noopener">Open full preview</a>
    </div>
    <?php if ($st === 'Generated'): ?><p class="hint">Generated but not yet issued. Issue it to make it official.</p><?php endif; ?>
</div>

<div class="panel"><h2>Preview</h2>
    <iframe class="lfrm" title="Letter preview" src="letter_print.php?id=<?= $id ?>&amp;embed=1" loading="lazy"></iframe></div>

<div class="panel"><h2>Details</h2><div class="dl">
    <?php lv_row('Document Number', $doc['document_number'] ?: 'Not assigned yet (assigned on generation)'); lv_row('Document Type', $T['label']);
    lv_row('Employee', '<a href="employee_profile.php?id=' . (int)$doc['employee_id'] . '"><u>' . e($doc['full_name']) . '</u></a> (' . e($doc['emp_code']) . ')', true);
    lv_row('Issue Date', date('d-m-Y', strtotime($doc['issue_date']))); lv_row('Status', hr_pill($st), true); lv_row('Subject', $doc['title']);
    lv_row('Template', $tpl ? $tpl['name'] . ' (v' . (int)$doc['template_version'] . ' when drafted)' : 'Template no longer available');
    lv_row('Created', $doc['created_by'] . ', ' . lv_dt($doc['created_at']));
    if ($doc['generated_at']) lv_row('Generated', $doc['generated_by'] . ', ' . lv_dt($doc['generated_at']));
    if ($doc['issued_at']) lv_row('Issued', $doc['issued_by'] . ', ' . lv_dt($doc['issued_at']));
    if ($doc['cancelled_at']) { lv_row('Cancelled', $doc['cancelled_by'] . ', ' . lv_dt($doc['cancelled_at'])); lv_row('Cancellation reason', $doc['cancellation_reason']); } ?>
</div></div>

<?php if (in_array($st, ['Generated', 'Issued'], true) && hr_can('hr.documents.cancel')): ?>
<div class="panel noprint" id="cancel"><h2>Cancel this letter</h2>
    <p class="sub">Cancelling keeps the letter and its number in the history (marked CANCELLED). To correct a letter, cancel it and create a new one.</p>
    <form method="post" class="rowform" data-confirm="Cancel this letter? This cannot be undone."><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel">
        <div style="flex:3"><label class="req" for="reason">Reason</label><input id="reason" name="reason" maxlength="300" required minlength="5"></div>
        <div style="flex:0 0 auto"><button class="btn danger" type="submit">Cancel letter</button></div></form></div>
<?php endif; ?>

<div class="panel noprint"><h2>History</h2>
<?php if (!$logs): ?><p class="muted">No activity recorded.</p><?php else: ?>
    <ul class="timeline"><?php foreach ($logs as $l): ?><li><b><?= e($l['action']) ?></b> <span class="muted">&middot; <?= e(date('d M Y, h:i A', strtotime($l['created_at']))) ?> &middot; <?= e($l['actor']) ?></span><?php if ($l['details']): ?><br><small><?= e($l['details']) ?></small><?php endif; ?></li><?php endforeach; ?></ul>
<?php endif; ?></div>
<?php hr_foot();
