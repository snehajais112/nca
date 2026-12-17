<?php
// Admin: Institute Settings. Values saved here appear on receipts, the website header/footer, verify page, certificate page.
require_once __DIR__ . '/_ui.php';

inst_ensure_table();
$defaults = inst_defaults();
$cur = inst_all(true);

$TEXT = [   // key => [label, max length]
    'institute_name' => ['Institute Name', 120], 'tagline' => ['Tagline', 120], 'director_name' => ['Director Name', 100], 'signatory_designation' => ['Signatory Designation', 80],
    'phone' => ['Phone Number', 20], 'alt_phone' => ['Alternate Phone', 20], 'email' => ['Email', 150],
    'website' => ['Website URL', 200], 'address' => ['Full Address', 300],
    'gst' => ['GST Number', 15], 'pan' => ['PAN Number', 10],
    'bank_holder' => ['Account Holder Name', 100], 'bank_name' => ['Bank Name', 100], 'bank_account' => ['Account Number', 20],
    'bank_ifsc' => ['IFSC Code', 11], 'bank_branch' => ['Branch', 100], 'upi_id' => ['UPI ID', 80],
    'facebook' => ['Facebook', 200], 'instagram' => ['Instagram', 200], 'linkedin' => ['LinkedIn', 200],
    'youtube' => ['YouTube', 200], 'twitter' => ['X (Twitter)', 200], 'whatsapp' => ['WhatsApp Number', 20],
    'seo_title' => ['SEO Title', 70], 'seo_description' => ['SEO Description', 170], 'seo_keywords' => ['Keywords', 250],
    'ga_id' => ['Google Analytics ID', 20], 'gsc_verify' => ['Search Console code', 100], 'bing_verify' => ['Bing code', 100],
];
$IMAGES = [  // key => [label, allow svg]
    'logo' => ['Institute Logo', true], 'favicon' => ['Favicon', true], 'signature' => ['Authorized Signature', false], 'stamp' => ['Institute Stamp', false], 'og_image' => ['Social Share Image', false],
];

function save_setting($conn, $k, $v) {
    $st = $conn->prepare("INSERT INTO institute_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)");
    $st->bind_param('ss', $k, $v);
    return $st->execute();
}
function del_file($name) {
    $n = basename((string)$name);
    if ($n !== '' && is_file(INST_UPLOAD_DIR . $n)) @unlink(INST_UPLOAD_DIR . $n);
}
// returns [filename|null, error|null]
function store_image($file, $allowSvg) {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, 'Upload failed. Please try again.'];
    if ($file['size'] > 2 * 1024 * 1024) return [null, 'Image must be smaller than 2 MB.'];
    $ext = null;
    $info = @getimagesize($file['tmp_name']);
    if ($info) {
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null;
    } elseif ($allowSvg && strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) === 'svg') {
        $svg = (string)file_get_contents($file['tmp_name']);
        if (stripos($svg, '<svg') === false) return [null, 'That SVG file is not valid.'];
        if (preg_match('/<script|<foreignObject|\son[a-z]+\s*=|javascript:|<iframe|<embed|<object/i', $svg)) return [null, 'This SVG contains scripts and cannot be used.'];
        $ext = 'svg';
    }
    if (!$ext) return [null, $allowSvg ? 'Use a JPG, PNG, WEBP or SVG image.' : 'Use a JPG, PNG or WEBP image (transparent PNG is best).'];
    if (!is_dir(INST_UPLOAD_DIR) && !@mkdir(INST_UPLOAD_DIR, 0755, true)) return [null, 'Could not create the upload folder.'];
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], INST_UPLOAD_DIR . $name)) return [null, 'Could not save the image.'];
    return [$name, null];
}

$errors = [];
$form = $cur;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'reset') {
        foreach (array_keys($IMAGES) as $k) del_file($cur[$k]);
        $conn->query("DELETE FROM institute_settings WHERE skey NOT LIKE 'hr\\_%' AND skey <> 'admin_pass_hash'");
        $_SESSION['flash'] = ['ok', 'All settings were reset to the defaults.'];
        header('Location: settings.php'); exit;
    }

    if ($action === 'save') {
        foreach ($TEXT as $k => [$label, $max]) $form[$k] = trim((string)($_POST[$k] ?? ''));
        foreach (['gst', 'pan', 'bank_ifsc'] as $k) $form[$k] = strtoupper(preg_replace('/\s+/', '', $form[$k]));
        $form['upi_id'] = preg_replace('/\s+/', '', $form['upi_id']);
        $form['bank_account'] = preg_replace('/\s+/', '', $form['bank_account']);

        foreach ($TEXT as $k => [$label, $max]) if (mb_strlen($form[$k]) > $max) $errors[] = "$label is too long (max $max characters).";
        if ($form['institute_name'] === '') $errors[] = 'Institute name is required.';
        if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        foreach (['phone' => 'Phone number', 'alt_phone' => 'Alternate phone', 'whatsapp' => 'WhatsApp number'] as $k => $l)
            if ($form[$k] !== '' && !preg_match('/^\+?[0-9][0-9\s\-]{6,18}$/', $form[$k])) $errors[] = "$l looks invalid.";
        if ($form['website'] !== '' && !preg_match('#^https?://#i', $form['website'])) $form['website'] = 'https://' . $form['website'];
        foreach (['website', 'facebook', 'instagram', 'linkedin', 'youtube', 'twitter'] as $k) {
            if ($form[$k] === '') continue;
            if (!preg_match('#^https?://#i', $form[$k]) && $k !== 'website') $form[$k] = 'https://' . $form[$k];
            if (!filter_var($form[$k], FILTER_VALIDATE_URL)) $errors[] = $TEXT[$k][0] . ' link is not a valid URL.';
        }
        $form['ga_id'] = strtoupper(preg_replace('/\s+/', '', $form['ga_id']));
        if ($form['ga_id'] !== '' && !preg_match('/^(G|GTM|AW)-[A-Z0-9]{4,}$/', $form['ga_id'])) $errors[] = 'Google Analytics ID must look like G-XXXXXXXXXX.';
        foreach (['gsc_verify', 'bing_verify'] as $k) { $form[$k] = trim($form[$k]); if ($form[$k] !== '' && !preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $form[$k])) $errors[] = $TEXT[$k][0] . ' must be only the code (letters, numbers, - and _), not the whole tag.'; }
        if ($form['gst'] !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $form['gst'])) $errors[] = 'GST number must be 15 characters, e.g. 24AAAGM0289C1ZP.';
        if ($form['pan'] !== '' && !preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $form['pan'])) $errors[] = 'PAN must look like ABCDE1234F.';
        if ($form['bank_account'] !== '' && !preg_match('/^\d{6,20}$/', $form['bank_account'])) $errors[] = 'Account number must be 6 to 20 digits.';
        if ($form['bank_ifsc'] !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $form['bank_ifsc'])) $errors[] = 'IFSC must look like SBIN0001234.';
        if ($form['upi_id'] !== '' && !preg_match('/^[\w.\-]{2,}@[A-Za-z]{2,}$/', $form['upi_id'])) $errors[] = 'UPI ID must look like name@bank.';

        // images: new upload / remove
        $newFiles = []; $toDelete = [];
        foreach ($IMAGES as $k => [$label, $svg]) {
            [$name, $err] = store_image($_FILES[$k] ?? null, $svg);
            if ($err) { $errors[] = "$label: $err"; continue; }
            if ($name) { $newFiles[$k] = $name; if ($cur[$k] !== '') $toDelete[] = $cur[$k]; }
            elseif (!empty($_POST['remove_' . $k]) && $cur[$k] !== '') { $newFiles[$k] = ''; $toDelete[] = $cur[$k]; }
        }

        if ($errors) {
            foreach ($newFiles as $k => $n) if ($n !== '') del_file($n);   // do not keep half-saved uploads
        } else {
            foreach ($TEXT as $k => $_) save_setting($conn, $k, $form[$k]);
            foreach ($newFiles as $k => $n) save_setting($conn, $k, $n);
            foreach ($toDelete as $n) del_file($n);
            $_SESSION['flash'] = ['ok', 'Settings saved. The website, receipts and certificate pages now use these details.'];
            header('Location: settings.php'); exit;
        }
    }
}

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
function fld($k, $label, $form, $ph = '', $type = 'text', $extra = '') {
    echo '<div' . ($extra ? ' class="' . $extra . '"' : '') . '><label>' . e($label) . '</label><input type="' . $type . '" name="' . $k . '" id="i_' . $k . '" value="' . e($form[$k]) . '" placeholder="' . e($ph) . '" data-k="' . $k . '"></div>';
}
function imgbox($k, $label, $hint, $cur) {
    $u = inst_img($k, '../');
    ?>
    <div class="imgbox">
        <label><?= e($label) ?></label>
        <div class="thumb" id="th_<?= $k ?>"><?= $u ? '<img src="' . e($u) . '" alt="">' : '<span>No image</span>' ?></div>
        <input type="file" name="<?= $k ?>" id="file_<?= $k ?>" accept="image/png,image/jpeg,image/webp<?= in_array($k, ['logo', 'favicon']) ? ',image/svg+xml' : '' ?>" data-k="<?= $k ?>" style="padding:6px">
        <?php if ($u): ?><label style="font-weight:400;margin-top:6px;color:#b91c1c"><input type="checkbox" name="remove_<?= $k ?>" value="1" style="width:auto"> Remove current</label><?php endif; ?>
        <div class="hint"><?= e($hint) ?></div>
    </div>
    <?php
}

admin_head('Institute Settings', 'settings.php');
?>
<style>
.imgbox .thumb{height:96px;border:1px dashed #d9c9cc;border-radius:8px;display:flex;align-items:center;justify-content:center;background:#faf4f5;margin-bottom:6px;overflow:hidden}
.imgbox .thumb img{max-width:100%;max-height:90px;object-fit:contain}.imgbox .thumb span{color:#aaa;font-size:12px}
.layout{display:grid;grid-template-columns:1fr 340px;gap:18px;align-items:start}
.prev{position:sticky;top:14px;background:#fff;border-radius:12px;padding:16px;box-shadow:0 2px 6px rgba(0,0,0,.05)}
.prev h3{font-size:13px;color:#57091c;margin-bottom:10px}
.pv{border:1px solid #e6d3d7;border-radius:10px;padding:14px;font-size:11px;color:#7a6a6e;line-height:1.5}
.pv .hd{display:flex;gap:10px;align-items:flex-start;border-bottom:2px solid #d4a24c;padding-bottom:8px;margin-bottom:8px}
.pv .hd img{width:44px;height:44px;object-fit:contain}
.pv .mk{width:44px;height:44px;background:#57091c;color:#ffd27d;border-radius:8px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px}
.pv h4{color:#57091c;font-size:15px;line-height:1.2}
.pv .sg{display:flex;justify-content:space-between;align-items:flex-end;margin-top:12px;height:64px}
.pv .sg img{max-height:54px;max-width:90px;object-fit:contain}
.pv .lbl{font-size:10px;color:#a08a90;text-align:center}
@media(max-width:1100px){.layout{grid-template-columns:1fr}.prev{position:static}}
.layout>form{min-width:0}
</style>

<?php if ($flash): ?><div class="flash <?= $flash[0] === 'ok' ? '' : 'err' ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="flash err"><b>Nothing was saved. Please fix:</b><ul><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div><?php endif; ?>

<h1 style="font-size:20px;color:#57091c;margin-bottom:4px">Institute Settings</h1>
<p style="color:#777;font-size:12px;margin-bottom:16px">These details automatically appear on fee receipts, certificate pages, the verification page, website header &amp; footer and contact details.</p>

<div class="layout">
<form method="post" enctype="multipart/form-data" id="sf">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save">

    <div class="panel"><h2>Contact Information</h2>
        <div class="g2">
            <?php fld('institute_name', 'Institute Name *', $form); ?>
            <?php fld('director_name', 'Director Name', $form); ?>
            <?php fld('signatory_designation', 'Signatory Designation (HR letters)', $form, 'e.g. Director'); ?>
            <?php fld('tagline', 'Tagline (shown under the name)', $form, 'e.g. Web Development & App Development Training', 'text', 'full'); ?>
            <?php fld('phone', 'Phone Number', $form, '+91 98XXXXXXXX'); ?>
            <?php fld('alt_phone', 'Alternate Phone', $form); ?>
            <?php fld('email', 'Email', $form, 'info@example.com', 'email'); ?>
            <?php fld('website', 'Website URL', $form, 'https://www.example.com'); ?>
            <div class="full"><label>Full Address</label><textarea name="address" id="i_address" data-k="address" rows="2"><?= e($form['address']) ?></textarea></div>
        </div>
    </div>

    <div class="panel"><h2>Tax Information</h2>
        <div class="g2">
            <?php fld('gst', 'GST Number', $form, '24AAAGM0289C1ZP'); ?>
            <?php fld('pan', 'PAN Number', $form, 'ABCDE1234F'); ?>
        </div>
    </div>

    <div class="panel"><h2>Bank Details</h2>
        <p class="sub">Shown on Fee Receipts only, for students paying by bank transfer or UPI.</p>
        <div class="g3">
            <?php fld('bank_holder', 'Account Holder Name', $form); ?>
            <?php fld('bank_name', 'Bank Name', $form); ?>
            <?php fld('bank_account', 'Account Number', $form); ?>
            <?php fld('bank_ifsc', 'IFSC Code', $form, 'SBIN0001234'); ?>
            <?php fld('bank_branch', 'Branch', $form); ?>
            <?php fld('upi_id', 'UPI ID', $form, 'name@bank'); ?>
        </div>
    </div>

    <div class="panel"><h2>Branding</h2>
        <div class="g2">
            <?php imgbox('logo', 'Institute Logo', 'Square logo, JPG/PNG/WEBP/SVG, max 2MB', $cur['logo']); ?>
            <?php imgbox('favicon', 'Favicon', 'Small icon for browser tab, max 2MB', $cur['favicon']); ?>
        </div>
    </div>

    <div class="panel"><h2>Social Media</h2>
        <p class="sub">Only the links you fill in are shown in the website footer.</p>
        <div class="g2">
            <?php fld('facebook', 'Facebook', $form, 'https://facebook.com/yourpage'); ?>
            <?php fld('instagram', 'Instagram', $form, 'https://instagram.com/yourpage'); ?>
            <?php fld('linkedin', 'LinkedIn', $form, 'https://linkedin.com/company/yourpage'); ?>
            <?php fld('youtube', 'YouTube', $form, 'https://youtube.com/@yourchannel'); ?>
            <?php fld('twitter', 'X (Twitter)', $form, 'https://x.com/yourhandle'); ?>
            <?php fld('whatsapp', 'WhatsApp Number', $form, '+91 98XXXXXXXX'); ?>
        </div>
    </div>

    <div class="panel"><h2>SEO &amp; Google</h2>
        <p class="sub">Controls how the home page appears on Google and when shared on WhatsApp, Facebook and LinkedIn. Leave blank to use the built-in defaults.</p>
        <div class="g2">
            <?php fld('seo_title', 'Home page title (up to 60 characters)', $form, 'NCA IT Solution | IT Training & Internship in Noida', 'text', 'full'); ?>
            <div class="full"><label>Home page description (up to 160 characters)</label><textarea name="seo_description" rows="2" maxlength="170"><?= e($form['seo_description']) ?></textarea><div class="hint">Write what students get: courses, location, certificate, placement help.</div></div>
            <?php fld('seo_keywords', 'Keywords (comma separated)', $form, 'IT training in Noida, Python course, web development course', 'text', 'full'); ?>
            <?php imgbox('og_image', 'Social Share Image', 'Shown when the link is shared. 1200x630 JPG/PNG recommended, max 2MB', $cur['og_image']); ?>
            <div></div>
            <?php fld('ga_id', 'Google Analytics ID', $form, 'G-XXXXXXXXXX'); ?>
            <?php fld('gsc_verify', 'Google Search Console code', $form, 'content value of the verification tag'); ?>
            <?php fld('bing_verify', 'Bing Webmaster code', $form, 'optional'); ?>
        </div>
    </div>

    <div class="panel"><h2>Signature &amp; Stamp</h2>
        <div class="g2">
            <?php imgbox('signature', 'Authorized Signature', 'Transparent PNG recommended, max 2MB', $cur['signature']); ?>
            <?php imgbox('stamp', 'Institute Stamp', 'Round/square stamp image, max 2MB', $cur['stamp']); ?>
        </div>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn" type="submit" style="padding:12px 28px;font-size:13px">Save Changes</button>
        <button class="btn alt" type="submit" form="resetForm" style="padding:12px 24px;font-size:13px" onclick="return confirm('Reset ALL institute settings and remove uploaded images?');">Reset</button>
    </div>
</form>
<form method="post" id="resetForm"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="reset"></form>

<aside class="prev">
    <h3>Preview (as on receipts)</h3>
    <div class="pv">
        <div class="hd">
            <div id="pv_logo"><?php $lu = inst_img('logo', '../'); echo $lu ? '<img src="' . e($lu) . '" alt="">' : '<div class="mk" id="pv_mk">' . e(strtoupper(mb_substr($form['institute_name'], 0, 3))) . '</div>'; ?></div>
            <div><h4 id="pv_name"><?= e($form['institute_name']) ?></h4>
                <div id="pv_tag"><?= e($form['tagline']) ?></div></div>
        </div>
        <div id="pv_addr"><?= e($form['address']) ?></div>
        <div id="pv_contact"></div>
        <div id="pv_tax"></div>
        <div class="sg">
            <div><div id="pv_stamp"><?php $u = inst_img('stamp', '../'); if ($u) echo '<img src="' . e($u) . '" alt="">'; ?></div><div class="lbl">Stamp</div></div>
            <div><div id="pv_sign"><?php $u = inst_img('signature', '../'); if ($u) echo '<img src="' . e($u) . '" alt="">'; ?></div><div class="lbl">Signature</div></div>
        </div>
    </div>
</aside>
</div>

<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    function v(k) { var el = $('i_' + k); return el ? el.value.trim() : ''; }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function render() {
        $('pv_name').textContent = v('institute_name');
        $('pv_tag').textContent = v('tagline');
        $('pv_addr').textContent = v('address');
        var mk = $('pv_mk'); if (mk) mk.textContent = v('institute_name').substr(0, 3).toUpperCase();
        var c = [];
        if (v('phone')) c.push('Phone: ' + v('phone') + (v('alt_phone') ? ', ' + v('alt_phone') : ''));
        if (v('email')) c.push('Email: ' + v('email'));
        if (v('website')) c.push('Web: ' + v('website'));
        $('pv_contact').innerHTML = c.map(esc).join('<br>');
        var t = [];
        if (v('gst')) t.push('GSTIN: ' + v('gst').toUpperCase());
        if (v('pan')) t.push('PAN: ' + v('pan').toUpperCase());
        $('pv_tax').textContent = t.join('   |   ');
    }
    document.querySelectorAll('#sf input[data-k], #sf textarea[data-k]').forEach(function (el) { el.addEventListener('input', render); });
    render();

    var targets = {logo: 'pv_logo', signature: 'pv_sign', stamp: 'pv_stamp'};
    ['logo', 'favicon', 'signature', 'stamp'].forEach(function (k) {
        var f = $('file_' + k);
        f.addEventListener('change', function () {
            var file = f.files[0]; if (!file) return;
            if (file.size > 2 * 1024 * 1024) { alert('Image must be smaller than 2 MB.'); f.value = ''; return; }
            var url = URL.createObjectURL(file);
            $('th_' + k).innerHTML = '<img src="' + url + '" alt="">';
            if (targets[k]) $(targets[k]).innerHTML = '<img src="' + url + '" alt="">';
        });
    });
})();
</script>
<?php admin_foot();
