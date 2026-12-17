<?php
// HR > Intern profile (route: /hr/interns/:id). Tabs: overview, timeline, documents, letters, idcard, evaluation, certificate.
// POST actions: set_status (lifecycle), extend, evaluate. Letters / ID card / documents are the EXISTING HR systems, opened for the intern's linked employee record.
require_once __DIR__ . '/_hr_p1_ui.php';
require_once __DIR__ . '/../config/hr_idcard.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
hr_guard('intern.view');
$in = hr_intern_get($conn, $id);
if (!$in) { hr_flash('err', 'Intern not found.'); hr_redirect('interns.php'); }
$canEdit = hr_can('intern.edit'); $seeStipend = hr_can('payroll.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = (string)($_POST['action'] ?? ''); $tab = 'overview';
    if (!$canEdit) { p1_denied(); hr_redirect('intern_view.php?id=' . $id); }
    if ($action === 'set_status') {
        $err = hr_intern_change_status($conn, $id, hr_in('to', 16), ['date' => hr_in('date', 10), 'reason' => hr_in('reason', 300), 'remarks' => hr_in('remarks', 500)]);
        hr_flash($err ? 'err' : 'ok', $err ?: 'Intern status updated.');
    } elseif ($action === 'extend') {
        $err = hr_intern_extend($conn, $id, hr_in('new_end', 10), hr_in('reason', 300), hr_in('remarks', 500));
        hr_flash($err ? 'err' : 'ok', $err ?: 'Internship extended.'); $tab = $err ? 'overview' : 'timeline';
    } elseif ($action === 'evaluate') {
        $err = hr_intern_add_evaluation($conn, $id, $_POST);
        hr_flash($err ? 'err' : 'ok', $err ?: 'Evaluation saved.'); $tab = 'evaluation';
    } else hr_flash('err', 'Action not allowed.');
    hr_redirect('intern_view.php?id=' . $id . '&tab=' . $tab);
}

$tabs = ['overview' => 'Overview', 'timeline' => 'Timeline', 'documents' => 'Documents', 'letters' => 'Letters', 'idcard' => 'ID Card', 'evaluation' => 'Evaluation', 'certificate' => 'Certificate'];
$tab = $_GET['tab'] ?? 'overview'; if (!isset($tabs[$tab])) $tab = 'overview';
$empId = (int)$in['employee_id'];
$next = hr_intern_next($in['status']);
$left = in_array($in['status'], ['Active', 'Extended'], true) ? hr_intern_days_left($in['end_date']) : null;
$canLetters = hr_can('hr.documents.view'); $canNewLetter = hr_can('hr.documents.create');

hr_head('Intern ' . $in['intern_code'], 'interns.php', 'Intern ' . $in['intern_code']);
?>
<link rel="stylesheet" href="assets/hr-p1.css?v=1"><script src="assets/hr-p1.js?v=1" defer></script>
<div class="pagehead noprint"><h1>Intern Profile</h1><div class="acts"><a class="btn alt" href="interns.php">&larr; All Interns</a>
    <?php if ($canEdit && !in_array($in['status'], ['Completed', 'Terminated'], true)): ?><a class="btn" href="intern_form.php?id=<?= $id ?>">Edit</a><?php endif; ?>
    <button class="btn alt" type="button" onclick="window.print()">Print</button></div></div>

<div class="panel"><div class="phead">
    <?php if ($in['photo']): ?><img class="pphoto" src="hr_file.php?t=ipphoto&amp;id=<?= $id ?>" alt="<?= e($in['full_name']) ?>"><?php else: ?><div class="pphoto"><?= e(hr_initials($in['full_name'])) ?></div><?php endif; ?>
    <div><h1><?= e($in['full_name']) ?> <?= hr_pill($in['status']) ?></h1>
        <div class="meta"><span><b>Intern ID:</b> <?= e($in['intern_code']) ?></span><span><b>Role:</b> <?= e($in['internship_role']) ?></span><span><b>Department:</b> <?= e($in['dept_name'] ?: '-') ?></span>
            <span><b>Period:</b> <?= e(hr_fmt_date($in['start_date'])) ?> &ndash; <?= e(hr_fmt_date($in['end_date'])) ?></span></div></div>
</div></div>
<?php if ($left !== null && $left <= 7): ?><div class="flash <?= $left < 0 ? 'err' : '' ?>"><?= $left < 0 ? 'The internship end date passed ' . abs($left) . ' day(s) ago &mdash; complete or extend it.' : ($left === 0 ? 'The internship ends today.' : 'The internship ends in ' . $left . ' day(s).') ?></div><?php endif; ?>

<div class="ptabs noprint"><?php foreach ($tabs as $k => $lbl): ?><a href="intern_view.php?id=<?= $id ?>&amp;tab=<?= $k ?>"<?= $k === $tab ? ' class="on" aria-current="page"' : '' ?>><?= e($lbl) ?></a><?php endforeach; ?></div>
<div class="panel"><h2><?= e($tabs[$tab]) ?></h2>

<?php if ($tab === 'overview'): ?>
    <div class="dl">
        <?php row_dl_i('Intern ID', $in['intern_code']); row_dl_i('Full Name', $in['full_name']); row_dl_i('Email', $in['email']); row_dl_i('Phone', $in['phone']); row_dl_i('College / Institution', $in['college']);
        row_dl_i('Department', $in['dept_name']); row_dl_i('Internship Role', $in['internship_role']);
        row_dl_i('Mentor', $in['mentor_name'] ? $in['mentor_name'] . ' (' . $in['mentor_code'] . ')' : '');
        row_dl_i('Start Date', hr_fmt_date($in['start_date'])); row_dl_i('End Date', hr_fmt_date($in['end_date']));
        row_dl_i('Original End Date', $in['original_end_date'] && $in['original_end_date'] !== $in['end_date'] ? hr_fmt_date($in['original_end_date']) : '');
        row_dl_i('Duration', hr_intern_duration($in['start_date'], $in['end_date']));
        if ($seeStipend) row_dl_i('Stipend', (float)$in['stipend'] > 0 ? 'Rs. ' . number_format((float)$in['stipend'], 2) . ' / month' : 'Unpaid');
        row_dl_i('Work Mode', $in['work_mode']); row_dl_i('Joining Date', hr_fmt_date($in['joining_date'])); row_dl_i('Completion Date', hr_fmt_date($in['completion_date']));
        row_dl_i('Employee record', $empId ? $in['emp_code'] : '', $empId ? '<a href="employee_profile.php?id=' . $empId . '"><u>' . e($in['emp_code']) . '</u></a>' : null);
        row_dl_i('Remarks', $in['remarks']); ?>
    </div>

    <?php if ($canEdit && ($next || in_array($in['status'], ['Active', 'Extended'], true))): ?>
    <div class="probacts noprint" style="margin-top:16px">
    <?php if ($next): ?>
    <div class="panel"><h2>Change status</h2>
        <form method="post" class="pf" data-confirm="Change this intern's status?"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="set_status">
            <div><label class="req" for="to">Move to</label><select id="to" name="to" required><option value="">- Select -</option><?php foreach ($next as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select></div>
            <div style="margin-top:8px"><label for="date">Date</label><input id="date" type="date" name="date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>"><div class="hint">Offer acceptance date (Joining Pending), joining date (Active) or completion date (Completed).</div></div>
            <div style="margin-top:8px"><label for="reason">Reason</label><input id="reason" name="reason" maxlength="300"><div class="hint">Required when terminating.</div></div>
            <p class="hint" style="margin-top:8px">Selected creates the linked employee record. Offer Issued needs the internship offer letter issued. Joining Pending needs the offer accepted. Active marks the intern as joined. Completed / Terminated close the employee record and cancel the ID card.</p>
            <button class="btn" type="submit" style="margin-top:8px">Update status</button></form></div>
    <?php endif; ?>
    <?php if (in_array($in['status'], ['Active', 'Extended'], true)): ?>
    <div class="panel"><h2>Extend internship</h2>
        <form method="post" class="pf" data-confirm="Extend this internship? The old end date is kept in the history."><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="extend">
            <div><label class="req" for="new_end">New end date</label><input id="new_end" type="date" name="new_end" min="<?= e(date('Y-m-d', strtotime($in['end_date'] . ' +1 day'))) ?>" required><div class="hint">Current end date: <?= e(hr_fmt_date($in['end_date'])) ?></div></div>
            <div style="margin-top:8px"><label class="req" for="x_reason">Reason</label><input id="x_reason" name="reason" maxlength="300" required minlength="5"></div>
            <div style="margin-top:8px"><label for="x_rem">Remarks</label><input id="x_rem" name="remarks" maxlength="500"></div>
            <button class="btn" type="submit" style="margin-top:8px">Extend</button></form></div>
    <?php endif; ?>
    </div>
    <?php endif; ?>

<?php elseif ($tab === 'timeline'):
    $hist = hr_rows($conn, "SELECT * FROM hrm_internship_history WHERE intern_id = ? ORDER BY id DESC", 'i', [$id]); ?>
    <?php if (!$hist): ?><div class="empty">No history yet.</div><?php else: ?>
    <ul class="timeline"><?php foreach ($hist as $h): ?><li><b><?= e($h['event']) ?></b><?= $h['from_status'] || $h['to_status'] ? ' &mdash; ' . e(($h['from_status'] ?: '') . ($h['from_status'] ? ' &rarr; ' : '') . ($h['to_status'] ?: '')) : '' ?>
        <span class="muted">&middot; <?= e(date('d M Y, h:i A', strtotime($h['created_at']))) ?> &middot; <?= e($h['actor']) ?></span>
        <?php if ($h['old_end_date'] || $h['new_end_date']): ?><br><small>End date: <?= e(hr_fmt_date($h['old_end_date'])) ?> &rarr; <?= e(hr_fmt_date($h['new_end_date'])) ?></small><?php endif; ?>
        <?= $h['reason'] ? '<br><small>Reason: ' . e($h['reason']) . '</small>' : '' ?><?= $h['remarks'] ? '<br><small>' . e($h['remarks']) . '</small>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>

<?php elseif ($tab === 'documents'): ?>
    <?php if (!$empId): ?><div class="empty">Documents become available once the intern is <b>Selected</b> (the linked employee record is created then).</div>
    <?php elseif (!hr_can('documents.manage')): ?><p class="muted">You do not have permission to view employee documents.</p>
    <?php else: $drows = hr_rows($conn, "SELECT * FROM hrm_employee_documents WHERE employee_id = ? ORDER BY uploaded_at DESC", 'i', [$empId]); ?>
        <p class="noprint"><a class="btn sm" href="employee_documents.php?emp=<?= $empId ?>">Upload / manage documents</a></p>
        <?php if (!$drows): ?><div class="empty">No documents uploaded.</div><?php else: ?>
        <div class="card"><table class="rt"><thead><tr><th>Type</th><th>Title</th><th>File</th><th>Uploaded</th><th class="noprint">Open</th></tr></thead><tbody>
        <?php foreach ($drows as $r): ?><tr><td data-label="Type"><?= e($r['doc_type']) ?></td><td data-label="Title"><?= e($r['title'] ?: '-') ?></td><td data-label="File"><?= e($r['original_name']) ?></td><td data-label="Uploaded"><?= e(hr_fmt_date($r['uploaded_at'])) ?></td>
            <td class="act noprint"><a class="btn alt sm" href="hr_file.php?t=doc&amp;id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">View</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php endif; ?>

<?php elseif ($tab === 'letters'): ?>
    <?php if (!$canLetters): ?><p class="muted">You do not have permission to view HR letters.</p>
    <?php elseif (!$empId): ?><div class="empty">Letters become available once the intern is <b>Selected</b>.</div>
    <?php else: $ldocs = hr_rows($conn, "SELECT id, doc_type, document_number, issue_date, status FROM hrm_documents WHERE employee_id = ? ORDER BY issue_date DESC, id DESC", 'i', [$empId]);
        $by = []; foreach ($ldocs as $x) $by[$x['doc_type']][] = $x; $lt = hrl_types();
        foreach (['int_offer', 'int_joining', 'other'] as $tk): $list = $by[$tk] ?? []; ?>
        <div class="doccard"><h3><?= e($lt[$tk]['label']) ?></h3>
        <?php if (!$list): ?><div class="docrow"><span class="mu">Not created yet.</span><?php if ($canNewLetter): ?><a class="btn sm noprint" href="letter_form.php?type=<?= e($tk) ?>&amp;emp=<?= $empId ?>">Create <?= e($lt[$tk]['label']) ?></a><?php endif; ?></div>
        <?php else: foreach ($list as $x): ?><div class="docrow<?= $x['status'] === 'Cancelled' ? ' cx' : '' ?>"><div><span class="no"><?= $x['document_number'] ? e($x['document_number']) : 'Draft (no number yet)' ?></span> <?= hr_pill($x['status']) ?><br><span class="mu">Dated: <?= e(date('d-m-Y', strtotime($x['issue_date']))) ?></span></div>
            <div class="noprint"><a class="btn alt sm" href="letter_view.php?id=<?= (int)$x['id'] ?>">View</a><?php if (hr_can('hr.documents.download') && $x['status'] !== 'Draft'): ?> <a class="btn alt sm" href="letter_print.php?id=<?= (int)$x['id'] ?>&amp;dl=1" target="_blank" rel="noopener">Download PDF</a><?php endif; ?></div></div><?php endforeach; endif; ?></div>
        <?php endforeach; ?>
        <p class="hint">Internship letters use the existing letter engine (numbering, templates, generate / issue / cancel). Templates: Letters &amp; Documents &rarr; Templates.</p>
    <?php endif; ?>

<?php elseif ($tab === 'idcard'): ?>
    <?php if (!hr_can('hr.idcard.view')): ?><p class="muted">You do not have permission to view ID cards.</p>
    <?php elseif (!$empId): ?><div class="empty">The ID card becomes available once the intern is <b>Selected</b>.</div>
    <?php else: hr_idcard_boot($conn); $card = hr_row($conn, "SELECT card_no, issue_date, valid_till, status FROM hrm_id_cards WHERE employee_id = ?", 'i', [$empId]); ?>
        <div class="dl"><?php row_dl_i('Card status', $card ? $card['status'] : 'Not issued', $card ? hr_pill($card['status']) : null); if ($card) { row_dl_i('Card number', $card['card_no']); row_dl_i('Issued', hr_fmt_date($card['issue_date'])); row_dl_i('Valid till', hr_fmt_date($card['valid_till'])); } ?></div>
        <p class="noprint" style="margin-top:12px"><a class="btn" href="hr_idcards.php?q=<?= rawurlencode((string)$in['emp_code']) ?>"><?= $card && $card['status'] === 'Active' ? 'View / download ID card' : 'Generate ID card' ?></a></p>
        <p class="hint">The ID card uses the existing employee ID-card system (photo, name and designation come from the linked record; the designation is "Intern").</p>
    <?php endif; ?>

<?php elseif ($tab === 'evaluation'):
    $evs = hr_rows($conn, "SELECT * FROM hrm_internship_evaluations WHERE intern_id = ? ORDER BY evaluated_on DESC, id DESC", 'i', [$id]);
    $stars = function ($n) { return '<span class="rating" title="' . (int)$n . ' / 5">' . str_repeat('&#9733;', (int)$n) . str_repeat('&#9734;', 5 - (int)$n) . '</span>'; }; ?>
    <?php if (!$evs): ?><div class="empty">No evaluations yet.</div><?php else: ?>
    <div class="card"><table class="rt"><thead><tr><th>Date</th><th>Technical</th><th>Communication</th><th>Punctuality</th><th>Teamwork</th><th>Recommendation</th><th>By</th></tr></thead><tbody>
    <?php foreach ($evs as $v): ?><tr><td data-label="Date"><?= e(hr_fmt_date($v['evaluated_on'])) ?></td><td data-label="Technical"><?= $stars($v['technical']) ?></td><td data-label="Communication"><?= $stars($v['communication']) ?></td><td data-label="Punctuality"><?= $stars($v['punctuality']) ?></td><td data-label="Teamwork"><?= $stars($v['teamwork']) ?></td>
        <td data-label="Recommendation"><b><?= e($v['recommendation']) ?></b><?= $v['comments'] ? '<br><small>' . e($v['comments']) . '</small>' : '' ?></td><td data-label="By"><?= e($v['evaluator']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php if ($canEdit && in_array($in['status'], ['Active', 'Extended', 'Completed'], true)): ?>
    <div class="sec noprint">Add evaluation</div>
    <form method="post" class="pf noprint"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="evaluate">
        <div class="g4"><?php foreach (['technical' => 'Technical skills', 'communication' => 'Communication', 'punctuality' => 'Punctuality', 'teamwork' => 'Teamwork'] as $k => $l): ?>
            <div><label class="req" for="ev_<?= $k ?>"><?= e($l) ?> (1-5)</label><select id="ev_<?= $k ?>" name="<?= $k ?>" required><option value="">-</option><?php for ($n = 1; $n <= 5; $n++): ?><option><?= $n ?></option><?php endfor; ?></select></div><?php endforeach; ?></div>
        <div class="g3" style="margin-top:10px"><div><label class="req" for="ev_on">Evaluation date</label><input id="ev_on" type="date" name="evaluated_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
            <div><label class="req" for="ev_rec">Recommendation</label><select id="ev_rec" name="recommendation" required><option value="">- Select -</option><option>Recommend certificate</option><option>Extend internship</option><option>Not recommended</option></select></div>
            <div class="full"><label for="ev_c">Comments</label><textarea id="ev_c" name="comments" rows="2" maxlength="1000"></textarea></div></div>
        <button class="btn" type="submit" style="margin-top:10px">Save evaluation</button></form>
    <?php endif; ?>

<?php elseif ($tab === 'certificate'):
    $cert = hr_intern_certificate($conn, $in); ?>
    <?php if ($cert): ?><div class="dl"><?php row_dl_i('Certificate No.', $cert['certificate_no']); row_dl_i('Status', $cert['status'], hr_pill($cert['status'] === 'Active' ? 'Active' : 'Cancelled')); row_dl_i('Issued on', hr_fmt_date($cert['issued_on'])); ?></div>
        <p class="noprint" style="margin-top:12px"><a class="btn" href="../certificate.php?v=<?= e(rawurlencode($cert['verification_id'])) ?>" target="_blank" rel="noopener">View / download certificate</a>
        <a class="btn alt" href="../verify.php?code=<?= e(rawurlencode($cert['certificate_no'])) ?>" target="_blank" rel="noopener">Open verification page</a></p>
    <?php elseif ($in['status'] === 'Completed'): ?><p>The internship is completed and no certificate has been issued yet.</p>
        <p class="noprint"><a class="btn" href="certificates.php?intern=<?= $id ?>">Issue internship certificate</a></p>
        <p class="hint">Opens the existing Certificates module with this intern's details filled in (type Internship, Enrollment ID = <?= e($in['intern_code']) ?>). The public verification page works as for every other certificate.</p>
    <?php else: ?><div class="empty">A certificate can be issued after the internship is <b>Completed</b>.</div><?php endif; ?>
<?php endif; ?>
</div>
<?php
function row_dl_i($label, $value, $raw = null) {
    $v = $raw !== null ? $raw : (($value === null || $value === '' || $value === '-') ? '<span class="muted">-</span>' : e($value));
    echo '<div><small>' . e($label) . '</small><span>' . $v . '</span></div>';
}
hr_foot();
