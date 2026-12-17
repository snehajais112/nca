<?php
// Small rendering helpers shared by the Phase 1 pages (joining forms, interns, probation). Builds on _hr_ui.php.
require_once __DIR__ . '/_hr_ui.php';

// One field that is an input/select in edit mode and a label/value pair in view mode.
// $o: type, req, max, attr, cls, hint, ro, sel (options array), mask (int keep-digits => show masked in view mode), raw (HTML for view mode)
function p1_field($edit, $name, $label, $val, $o = []) {
    $val = (string)$val;
    if (!$edit) {
        $show = isset($o['raw']) ? $o['raw'] : (($val === '') ? '<span class="muted">-</span>' : e(isset($o['mask']) ? hr_mask($val, (int)$o['mask']) : $val));
        echo '<div' . (!empty($o['cls']) ? ' class="' . e($o['cls']) . '"' : '') . '><small>' . e($label) . '</small><span>' . $show . '</span></div>';
        return;
    }
    $id = 'f_' . $name; $req = !empty($o['req']);
    echo '<div' . (!empty($o['cls']) ? ' class="' . e($o['cls']) . '"' : '') . '><label' . ($req ? ' class="req"' : '') . ' for="' . e($id) . '">' . e($label) . '</label>';
    if (isset($o['sel'])) {
        echo '<select id="' . e($id) . '" name="' . e($name) . '"' . ($req ? ' required' : '') . (!empty($o['ro']) ? ' disabled' : '') . '>';
        if (empty($o['noblank'])) echo '<option value="">- Select -</option>';
        foreach ($o['sel'] as $k => $t) {
            $ov = is_array($t) ? (string)$t[0] : (string)(isset($o['assoc']) ? $k : $t);
            $ol = is_array($t) ? $t[1] : $t; $da = is_array($t) && isset($t[2]) ? ' data-dept="' . e($t[2]) . '"' : '';
            echo '<option value="' . e($ov) . '"' . $da . ($ov === $val ? ' selected' : '') . '>' . e($ol) . '</option>';
        }
        echo '</select>';
    } elseif (($o['type'] ?? '') === 'textarea') {
        echo '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="' . (int)($o['rows'] ?? 3) . '" maxlength="' . (int)($o['max'] ?? 500) . '"' . ($req ? ' required' : '') . ' ' . ($o['attr'] ?? '') . '>' . e($val) . '</textarea>';
    } else {
        echo '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($o['type'] ?? 'text') . '" value="' . e($val) . '" maxlength="' . (int)($o['max'] ?? 150) . '"' . ($req ? ' required' : '') . (!empty($o['ro']) ? ' readonly' : '') . ' ' . ($o['attr'] ?? '') . '>';
    }
    if (!empty($o['hint'])) echo '<div class="hint">' . e($o['hint']) . '</div>';
    echo '</div>';
}
// Sortable table header for a Phase 1 list page. Uses the globals $sort, $dir, $qsBase of the page and $GLOBALS['p1_self'].
function p1_th($key, $label, $cls = '') {
    global $sort, $dir, $qsBase;
    $next = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $sort === $key ? ($dir === 'asc' ? ' &#9650;' : ' &#9660;') : '';
    $u = $GLOBALS['p1_self'] . '?' . http_build_query(array_diff_key($qsBase, ['sort' => 1, 'dir' => 1]) + ['sort' => $key, 'dir' => $next]);
    return '<th' . ($cls ? ' class="' . $cls . '"' : '') . '><a class="th-sort" href="' . e($u) . '">' . e($label) . $arrow . '</a></th>';
}
function p1_person($photoUrl, $name) {
    return '<div class="who">' . ($photoUrl ? '<img class="avatar" src="' . e($photoUrl) . '" alt="" loading="lazy">' : '<span class="avatar">' . e(hr_initials($name)) . '</span>') . '<b>' . e($name) . '</b></div>';
}
function p1_denied($msg = 'You do not have permission to do this.') { hr_flash('err', $msg); }
