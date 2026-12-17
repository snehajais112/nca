<?php
// HR > Letter Templates: HR edits the wording of offer / joining / appointment / other letters without touching PHP,
// plus the document-number prefix/formats and a few letter defaults (stored in the existing institute_settings table).
// Templates are plain text: placeholders are looked up in a fixed list, everything is HTML-escaped, nothing is ever executed.
require_once __DIR__ . '/_hr_ui.php';
hr_guard('hr.templates.manage');

$types = hrl_types();
$errors = [];
$edit = null; $form = null;

function lt_tpl_log($conn, $action, $t) {
    hr_log($conn, $action, (int)($t['id'] ?? 0), (hrl_types()[$t['doc_type']]['label'] ?? $t['doc_type']) . ' | ' . $t['name'] . ' | v' . (int)($t['version'] ?? 1), null);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $act = $_POST['action'] ?? '';

    if ($act === 'save') {
        $tid = (int)($_POST['id'] ?? 0);
        $old = $tid ? hrl_template($conn, $tid) : null;
        if ($tid && !$old) { hr_flash('err', 'Template not found.'); hr_redirect('letter_templates.php'); }
        $ty = $old ? $old['doc_type'] : hr_in('doc_type', 12);
        $form = ['id' => $tid, 'doc_type' => $ty, 'name' => hr_in('name', 100), 'title' => hr_in('title', 100), 'subject' => hr_in('subject', 200),
                 'body' => str_replace("\r", '', mb_substr(trim((string)($_POST['body'] ?? '')), 0, 20000)),
                 'responsibilities' => str_replace("\r", '', mb_substr(trim((string)($_POST['responsibilities'] ?? '')), 0, 4000)),
                 'terms' => str_replace("\r", '', mb_substr(trim((string)($_POST['terms'] ?? '')), 0, 8000)),
                 'is_active' => isset($_POST['is_active']) ? 1 : 0, 'is_default' => isset($_POST['is_default']) ? 1 : 0, 'version' => $old['version'] ?? 1];
        if (!isset($types[$ty])) $errors[] = 'Select a letter type.';
        if ($form['name'] === '') $errors[] = 'Template name is required.';
        if ($form['title'] === '') $errors[] = 'Letter title is required.';
        if ($form['body'] === '') $errors[] = 'Letter body is required.';
        if ($m = hrl_template_text_check($form['body'], 'Letter body', true)) $errors[] = $m;
        if ($m = hrl_template_text_check($form['subject'], 'Subject', false)) $errors[] = $m;
        if ($m = hrl_template_text_check($form['responsibilities'], 'Responsibilities', false)) $errors[] = $m;
        if ($m = hrl_template_text_check($form['terms'], 'Terms', false)) $errors[] = $m;
        if (preg_match('/<\?|<script/i', $form['name'] . $form['title'])) $errors[] = 'Name / title may not contain code.';
        foreach (hrl_parse_terms($form['terms']) as [$t1, $b1]) if ($b1 === '') { $errors[] = 'Every term needs some text after "::".'; break; }
        if ($old && (int)$old['is_default'] === 1 && !$form['is_active']) $errors[] = 'The default template cannot be deactivated. Make another template the default first.';
        if (!$form['is_active'] && $form['is_default']) $form['is_default'] = 0;
        if (!$errors) {
            if ($old) {
                $changed = false; foreach (['title', 'subject', 'body', 'responsibilities', 'terms'] as $k) if ((string)$old[$k] !== (string)$form[$k]) $changed = true;
                $ver = (int)$old['version'] + ($changed ? 1 : 0);
                $r = hr_exec($conn, "UPDATE hrm_doc_templates SET name = ?, title = ?, subject = ?, body = ?, responsibilities = ?, terms = ?, version = ?, is_active = ?, updated_by = ? WHERE id = ?",
                             'ssssssiisi', [$form['name'], $form['title'], $form['subject'], $form['body'], $form['responsibilities'], $form['terms'], $ver, $form['is_active'], hr_actor(), $tid]);
                if ($r === false) $errors[] = (int)$GLOBALS['hr_errno'] === 1062 ? 'A template with this name already exists for this letter type.' : 'Could not save the template.';
                else { $form['version'] = $ver; lt_tpl_log($conn, 'Template Updated', array_merge($form, ['id' => $tid])); $newId = $tid; }
            } else {
                $r = hr_exec($conn, "INSERT INTO hrm_doc_templates (doc_type, name, title, subject, body, responsibilities, terms, version, is_default, is_active, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, ?, ?, ?)",
                             'sssssssiss', [$ty, $form['name'], $form['title'], $form['subject'], $form['body'], $form['responsibilities'], $form['terms'], $form['is_active'], hr_actor(), hr_actor()]);
                if ($r === false) $errors[] = (int)$GLOBALS['hr_errno'] === 1062 ? 'A template with this name already exists for this letter type.' : 'Could not save the template.';
                else { $newId = (int)$GLOBALS['hr_insert_id']; lt_tpl_log($conn, 'Template Created', array_merge($form, ['id' => $newId])); }
            }
            if (!$errors) {
                if ($form['is_default'] && $form['is_active']) {                       // exactly one default per type
                    $conn->begin_transaction();
                    $ok = hr_exec($conn, "UPDATE hrm_doc_templates SET is_default = 0 WHERE doc_type = ?", 's', [$ty]) !== false
                       && hr_exec($conn, "UPDATE hrm_doc_templates SET is_default = 1 WHERE id = ?", 'i', [$newId]) !== false;
                    if ($ok) { $conn->commit(); lt_tpl_log($conn, 'Template Set Default', array_merge($form, ['id' => $newId])); } else $conn->rollback();
                }
                hr_flash('ok', 'Template saved' . ($old ? ' (version ' . $form['version'] . '). Letters already generated keep their original wording.' : '.'));
                hr_redirect('letter_templates.php');
            }
        }
        $edit = $form;
    } elseif ($act === 'default' || $act === 'toggle') {
        $tid = (int)($_POST['id'] ?? 0); $t = hrl_template($conn, $tid);
        if (!$t) hr_flash('err', 'Template not found.');
        elseif ($act === 'default') {
            if (!(int)$t['is_active']) hr_flash('err', 'Activate the template before making it the default.');
            else {
                $conn->begin_transaction();
                $ok = hr_exec($conn, "UPDATE hrm_doc_templates SET is_default = 0 WHERE doc_type = ?", 's', [$t['doc_type']]) !== false
                   && hr_exec($conn, "UPDATE hrm_doc_templates SET is_default = 1 WHERE id = ?", 'i', [$tid]) !== false;
                if ($ok) { $conn->commit(); lt_tpl_log($conn, 'Template Set Default', $t); hr_flash('ok', 'Default template updated.'); } else { $conn->rollback(); hr_flash('err', 'Could not change the default.'); }
            }
        } else {
            if ((int)$t['is_default'] && (int)$t['is_active']) hr_flash('err', 'The default template cannot be deactivated. Make another template the default first.');
            else { $n = (int)!$t['is_active']; hr_exec($conn, "UPDATE hrm_doc_templates SET is_active = ?, updated_by = ? WHERE id = ?", 'isi', [$n, hr_actor(), $tid]); lt_tpl_log($conn, $n ? 'Template Activated' : 'Template Deactivated', $t); hr_flash('ok', $n ? 'Template activated.' : 'Template deactivated.'); }
        }
        hr_redirect('letter_templates.php');
    } elseif ($act === 'numbering') {
        $in = ['hr_doc_prefix' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', hr_in('hr_doc_prefix', 12))), 'hr_work_hours' => hr_in('hr_work_hours', 80), 'hr_work_days' => hr_in('hr_work_days', 60)];
        foreach ($types as $k => $t) { $in['hr_numfmt_' . $k] = hr_in('hr_numfmt_' . $k, 60); if ($in['hr_numfmt_' . $k] !== '' && ($m = hrl_format_check($in['hr_numfmt_' . $k]))) $errors[] = $t['label'] . ': ' . $m; }
        if (!$errors) {
            inst_ensure_table(); $ok = true;
            foreach ($in as $k => $v) { $st = $conn->prepare("INSERT INTO institute_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)"); $st->bind_param('ss', $k, $v); $ok = $st->execute() && $ok; }
            if ($ok) { hr_log($conn, 'Numbering Settings Updated', null, 'Prefix ' . ($in['hr_doc_prefix'] ?: '(auto)') . '; existing document numbers are unchanged', null); hr_flash('ok', 'Numbering settings saved. Existing document numbers are not changed and the running counters continue.'); hr_redirect('letter_templates.php'); }
            $errors[] = 'Could not save the settings.';
        }
    }
}

// edit / new via GET
if ($edit === null && isset($_GET['id'])) { $edit = hrl_template($conn, (int)$_GET['id']); if (!$edit) { hr_flash('err', 'Template not found.'); hr_redirect('letter_templates.php'); } }
if ($edit === null && isset($_GET['new']) && isset($types[$_GET['new']])) {
    $edit = ['id' => 0, 'doc_type' => $_GET['new'], 'name' => '', 'title' => $types[$_GET['new']]['title'], 'subject' => '', 'body' => "Dear {{employee_name}},\n\n", 'responsibilities' => '', 'terms' => '', 'is_active' => 1, 'is_default' => 0, 'version' => 1];
}

hr_head('Letter Templates', 'letter_templates.php');
?>
<div class="pagehead"><h1>Letter Templates</h1><div class="acts"><?php if ($edit): ?><a class="btn alt" href="letter_templates.php">&larr; All templates</a><?php endif; ?></div></div>
<?= hr_errors_html($errors) ?>

<?php if ($edit): $isNew = !(int)$edit['id']; $ty = $edit['doc_type']; $blk = in_array($ty, ['offer', 'appointment', 'int_offer'], true); ?>
<div class="panel"><h2><?= $isNew ? 'New' : 'Edit' ?> template &mdash; <?= e($types[$ty]['label']) ?><?= !$isNew ? ' (version ' . (int)$edit['version'] . ')' : '' ?></h2>
<form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="doc_type" value="<?= e($ty) ?>">
<div class="g2">
    <div><label class="req" for="t_name">Template name</label><input id="t_name" name="name" maxlength="100" required value="<?= e($edit['name']) ?>"></div>
    <div><label class="req" for="t_title">Letter title (printed heading)</label><input id="t_title" name="title" maxlength="100" required value="<?= e($edit['title']) ?>"></div>
    <div class="full"><label for="t_subject">Default subject</label><input id="t_subject" name="subject" maxlength="200" value="<?= e($edit['subject']) ?>"><div class="hint">Placeholders allowed, e.g. Offer of Employment for the Position of {{designation}}</div></div>
    <div class="full"><label class="req" for="t_body">Letter body</label><textarea id="t_body" class="xtall mono" name="body" required maxlength="20000"><?= e($edit['body']) ?></textarea>
        <div class="hint">Blank line = new paragraph &middot; <b>**bold**</b> &middot; <code>## Heading</code> &middot; <code>- bullet</code>. Put <code>{{employment_table}}</code><?= $ty !== 'joining' && $ty !== 'other' ? ', <code>{{responsibilities}}</code>, <code>{{terms}}</code>' : '' ?> on a line of their own where the block should appear. The To-block, subject, signature and acceptance boxes are added automatically.</div></div>
    <?php if ($blk): ?><div class="full"><label for="t_resp">Default roles &amp; responsibilities (one per line)</label><textarea id="t_resp" class="tall" name="responsibilities" maxlength="4000"><?= e($edit['responsibilities']) ?></textarea></div><?php endif; ?>
    <?php if ($ty !== 'other'): ?><div class="full"><label for="t_terms">Default terms &amp; conditions (one per line: <code>Title :: text</code>)</label><textarea id="t_terms" class="xtall" name="terms" maxlength="8000"><?= e($edit['terms']) ?></textarea></div><?php endif; ?>
    <div><label class="chk"><input type="checkbox" name="is_active" value="1"<?= $edit['is_active'] ? ' checked' : '' ?>> Active (available when creating letters)</label></div>
    <div><label class="chk"><input type="checkbox" name="is_default" value="1"<?= $edit['is_default'] ? ' checked' : '' ?>> Make this the default for <?= e($types[$ty]['plural']) ?></label></div>
</div>
<p style="margin-top:14px"><button class="btn" type="submit">Save template</button> <a class="btn alt" href="letter_templates.php">Cancel</a>
    <?php if (!$isNew): ?><a class="btn alt" target="_blank" rel="noopener" href="letter_print.php?tpl=<?= (int)$edit['id'] ?>">Preview saved version with sample data</a><?php endif; ?></p>
<p class="hint">Saving changes the wording of <b>new</b> letters only. Letters already generated keep the wording they were generated with.</p>
</form></div>

<div class="panel"><h2>Available placeholders</h2><p class="sub">Only these can be used. Anything else is rejected, and nothing in a template is ever executed.</p>
<div class="tplvars"><?php foreach (hrl_placeholders() as $k => $dsc): ?><div><code>{{<?= e($k) ?>}}</code> &mdash; <?= e($dsc) ?></div><?php endforeach; ?></div>
<p class="sub" style="margin-top:10px">Block placeholders (own line, body only):</p><div class="tplvars"><?php foreach (hrl_blocks() as $k => $dsc): ?><div><code>{{<?= e($k) ?>}}</code> &mdash; <?= e($dsc) ?></div><?php endforeach; ?></div></div>

<?php else: ?>
<?php foreach ($types as $k => $t): $list = hrl_templates_for($conn, $k, false); ?>
<div class="panel"><div class="pagehead" style="margin-bottom:8px"><h2><?= e($t['plural']) ?></h2><div class="acts"><a class="btn sm" href="letter_templates.php?new=<?= e($k) ?>"><?= hr_icon('plus', 14) ?> New template</a></div></div>
<?php if (!$list): ?><div class="empty">No templates yet.</div><?php else: ?>
<div class="card"><table class="rt"><thead><tr><th>Name</th><th>Version</th><th>Default</th><th>Status</th><th>Last updated</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr>
    <td data-label="Name"><b><?= e($r['name']) ?></b></td><td data-label="Version">v<?= (int)$r['version'] ?></td><td data-label="Default"><?= $r['is_default'] ? '<span class="pill ok">Default</span>' : '-' ?></td>
    <td data-label="Status"><?= $r['is_active'] ? '<span class="pill ok">Active</span>' : '<span class="pill mute">Inactive</span>' ?></td>
    <td data-label="Last updated" class="nowrap"><?= e(date('d-m-Y', strtotime($r['updated_at'] ?: $r['created_at']))) ?> <small class="muted"><?= e($r['updated_by'] ?: $r['created_by']) ?></small></td>
    <td class="act"><div class="rowacts"><a class="btn alt sm" href="letter_templates.php?id=<?= (int)$r['id'] ?>">Edit</a> <a class="btn alt sm" target="_blank" rel="noopener" href="letter_print.php?tpl=<?= (int)$r['id'] ?>">Preview</a>
        <?= hr_kebab([ (!$r['is_default'] && $r['is_active']) ? hr_post_btn('letter_templates.php', ['action' => 'default', 'id' => $r['id']], 'Make default') : '',
                       !($r['is_default'] && $r['is_active']) ? hr_post_btn('letter_templates.php', ['action' => 'toggle', 'id' => $r['id']], $r['is_active'] ? 'Deactivate' : 'Activate', '', $r['is_active'] ? 'Deactivate this template?' : '') : '' ], 'More') ?></div></td>
</tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endforeach; ?>

<div class="panel"><h2>Document numbering &amp; letter defaults</h2>
<p class="sub">Numbers are generated automatically, one running counter per letter type and year. A number is never reused (even for cancelled letters) and issued numbers never change when you change a format. Tokens: <code>{PREFIX}</code> <code>{YYYY}</code> <code>{YY}</code> <code>{SEQ}</code> (4-digit running number, required). Company name, address, logo, GSTIN, signature and stamp come from <a href="settings.php"><u>Settings</u></a>.</p>
<form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="numbering"><div class="g2">
    <div><label for="n_prefix">Company prefix</label><input id="n_prefix" name="hr_doc_prefix" maxlength="12" value="<?= e(inst('hr_doc_prefix')) ?>" placeholder="<?= e(hrl_prefix()) ?>"><div class="hint">Blank = automatic (<?= e(hrl_prefix()) ?>, from the institute name).</div></div><div></div>
    <?php foreach ($types as $k => $t): ?><div><label for="n_<?= e($k) ?>"><?= e($t['label']) ?> number format</label><input id="n_<?= e($k) ?>" name="hr_numfmt_<?= e($k) ?>" maxlength="60" value="<?= e(inst('hr_numfmt_' . $k)) ?>" placeholder="<?= e(hrl_default_format($k)) ?>"><div class="hint">Next looks like: <b><?= e(hrl_format_example($k)) ?></b> (counter continues from the last issued number)</div></div><?php endforeach; ?>
    <div><label for="n_wh">Default working hours</label><input id="n_wh" name="hr_work_hours" maxlength="80" value="<?= e(inst('hr_work_hours')) ?>" placeholder="10:00 AM to 6:00 PM"></div>
    <div><label for="n_wd">Default weekly working days</label><input id="n_wd" name="hr_work_days" maxlength="60" value="<?= e(inst('hr_work_days')) ?>" placeholder="6 days"></div>
</div><p style="margin-top:12px"><button class="btn" type="submit">Save settings</button></p></form></div>
<?php endif; ?>
<?php hr_foot();
