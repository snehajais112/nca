<?php
// Shared ID-card renderer: used by admin/idcard.php (admin) and idcard.php (student).
function idcard_themes() {
    return [
        'teal'   => ['Teal & Orange',  '#12a596', '#ff9a1f'],
        'blue'   => ['Blue & Orange',  '#1f5fbf', '#ff9a1f'],
        'maroon' => ['Maroon & Gold',  '#7a1230', '#f0b44c'],
        'green'  => ['Green & Yellow', '#1e8e4e', '#f5b800'],
    ];
}
function idcard_e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// valid-till label: explicit "YYYY-MM" wins, else approval date + 1 year
function idcard_valid_label($c, $valid = '') {
    $t = preg_match('/^\d{4}-\d{2}$/', (string)$valid) ? strtotime($valid . '-01') : strtotime('+1 year', strtotime($c['approved_at'] ?: 'now'));
    return date('M Y', $t);
}

// CSS for the cards (needs the two theme colours)
function idcard_css($C1, $C2) {
    ob_start(); ?>
:root{--c1:<?= $C1 ?>;--c2:<?= $C2 ?>;--dk:#2a2f36}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,Arial,Helvetica,sans-serif;background:#e9ecee;color:#2b1016;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{position:sticky;top:0;z-index:50;background:#57091c;color:#fff;padding:10px clamp(12px,3vw,32px);display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.bar a,.bar button{background:#ffd27d;color:#57091c;border:0;border-radius:18px;padding:8px 16px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;white-space:nowrap}
.bar a.alt{background:transparent;color:#ffd27d;border:1px solid #ffd27d}
.bar form{display:flex;gap:6px;align-items:center;flex-wrap:wrap;font-size:12px;color:#fff;margin-left:auto}
.bar input,.bar select{padding:6px 8px;border-radius:6px;border:0;font:inherit;font-size:12px}
.stage{padding:24px clamp(10px,3vw,32px) 50px;display:flex;flex-direction:column;gap:26px;align-items:center}
.pair{display:flex;gap:26px;flex-wrap:wrap;justify-content:center;align-items:flex-start}
.lbl{display:block;text-align:center;font-size:11px;color:#7d8790;margin-top:8px;letter-spacing:.4px;text-transform:uppercase}
.zoom{zoom:1.9}
.empty{background:#fff;padding:34px;border-radius:12px;text-align:center;color:#777;max-width:420px}

/* ===== CARD: CR80 portrait 54mm x 86mm (204 x 325 px) ===== */
.card{position:relative;width:54mm;height:86mm;background:#fff;border-radius:3.2mm;overflow:hidden;box-shadow:0 6px 22px rgba(0,0,0,.22);font-size:9px;line-height:1.25;break-inside:avoid;page-break-inside:avoid}
.card svg{position:absolute;display:block}
.svg-top{left:0;top:0;width:204px;height:96px}
.svg-bot{left:0;bottom:0;width:204px;height:62px}
.back .svg-bot{height:44px}
.p1{fill:var(--c1)}.p2{fill:var(--c2)}
.ring{position:absolute;border-radius:50%;border:1px solid rgba(0,0,0,.09)}
.dot{position:absolute;border-radius:50%}
/* front */
.badge{position:absolute;top:14px;left:50%;width:42px;height:42px;margin-left:-21px;border-radius:50%;background:#fff;border:2.5px solid var(--c2);display:flex;align-items:center;justify-content:center;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.2)}
.badge img{max-width:32px;max-height:32px;object-fit:contain}
.badge b{font-size:11px;font-weight:900;color:var(--c1);letter-spacing:.3px}
.f-name{position:absolute;top:60px;left:6px;right:6px;text-align:center;font-size:14px;font-weight:800;color:var(--c1);line-height:1.1;text-transform:uppercase;letter-spacing:.2px}
.f-tag{position:absolute;top:79px;left:0;right:0;text-align:center;font-size:6.2px;color:#6b7680;letter-spacing:.3px}
.f-photo{position:absolute;top:92px;left:50%;width:64px;height:76px;margin-left:-32px;border:4px solid var(--c2);background:#e9f1f0;overflow:hidden}
.f-photo img{width:100%;height:100%;object-fit:cover;display:block}
.f-photo span{display:flex;height:100%;align-items:center;justify-content:center;font-size:24px;font-weight:800;color:var(--c1)}
.f-id{position:absolute;top:174px;left:0;right:0;text-align:center;font-size:8.4px;font-weight:800;color:var(--c2);letter-spacing:.2px}
.f-id b{color:var(--c1);margin-left:3px}
.f-stu{position:absolute;top:186px;left:10px;right:10px;text-align:center;font-size:12.5px;font-weight:800;color:var(--dk);text-transform:uppercase;line-height:1.15}
.f-rows{position:absolute;top:208px;left:16px;right:10px;font-size:7.4px;color:var(--dk)}
.f-rows div{margin-bottom:1.4px;display:grid;grid-template-columns:58px 1fr;gap:2px}
.f-rows span{color:#5d6770}.f-rows b{font-weight:700;word-break:break-word}
/* back */
.b-call{position:absolute;top:84px;left:16px}
.b-call i{display:inline-block;background:var(--c2);color:#fff;font-style:normal;font-size:6px;font-weight:700;padding:1px 5px;letter-spacing:.3px}
.b-call b{display:block;font-size:15px;font-weight:800;color:var(--c1);letter-spacing:.3px;margin-top:2px}
.b-addr{position:absolute;top:126px;left:16px;right:14px}
.b-addr i{display:inline-block;background:#3a3f45;color:#fff;font-style:normal;font-size:5.8px;font-weight:700;padding:2px 6px;letter-spacing:.6px}
.b-addr p{font-size:7px;color:var(--dk);margin-top:3px;line-height:1.35}
.b-addr small{display:block;font-size:6.6px;color:#5d6770;margin-top:2px}
.b-terms{position:absolute;top:194px;left:16px;right:72px;font-size:5.8px;color:#5d6770;line-height:1.4}
.b-terms b{color:var(--c1);display:block;font-size:6.4px;letter-spacing:.3px;margin-bottom:1px}
.b-qr{position:absolute;top:192px;right:14px;width:44px;text-align:center}
.b-qr canvas{width:44px;height:44px;background:#fff;border:1px solid #dfe5e8;padding:2px;display:block}
.b-qr small{display:block;font-size:5px;color:#5d6770;margin-top:1px}
.b-sign{position:absolute;bottom:52px;right:14px;z-index:2;width:90px;text-align:center;font-size:6.4px;color:var(--dk)}
.b-sign img{display:block;margin:0 auto 1px;max-height:18px;max-width:70px;object-fit:contain}
.b-sign div{border-top:1px solid #444;padding-top:2px}
@media(max-width:600px){.zoom{zoom:1.35}.bar form{margin-left:0;width:100%}}
@media print{
  body{background:#fff}.bar,.lbl,.noprint{display:none!important}
  .stage{padding:0;gap:0;display:block}.pair{display:contents}.zoom{zoom:1}
  .card{box-shadow:none}
  body.sheet .stage{display:grid;grid-template-columns:repeat(3,54mm);gap:5mm;justify-content:center}
  body.sheet .card{outline:.2mm dashed #bbb}
  body.single .card{break-after:page;border-radius:0}
}
<?php
    return ob_get_clean();
}

// One student's front + back cards. $c = admissions row + s.phone; $o = ['logo','sign','b1','S','valid','photo_prefix']
function idcard_pair($c, $o) {
    $S = $o['S']; $logo = $o['logo']; $sign = $o['sign']; $b1 = $o['b1'];
    $e = 'idcard_e';
    $photo = $c['photo'] && is_file(__DIR__ . '/../uploads/admissions/' . basename($c['photo'])) ? $o['photo_prefix'] . 'uploads/admissions/' . rawurlencode(basename($c['photo'])) : '';
    $name = trim($c['full_name']);
    $init = strtoupper(mb_substr($name, 0, 1));
    $batch = trim(($c['timing'] ?: '') . ($c['mode'] ? ' (' . $c['mode'] . ')' : ''));
    $instName = trim($S['institute_name']);
    $web = trim(preg_replace('#^https?://#', '', rtrim($S['website'], '/')));
    $validFor = function ($c) use ($o) { return idcard_valid_label($c, $o['valid'] ?? ''); };
    ob_start(); ?>
<div class="pair">
  <div>
    <div class="zoom"><div class="card front">
        <svg class="svg-top" viewBox="0 0 204 96" preserveAspectRatio="none"><path class="p1" d="M0 0H92C70 14 40 34 0 58Z"/><path class="p2" d="M38 0H204V34C176 4 146 52 112 38C84 27 60 24 38 0Z"/></svg>
        <div class="ring" style="width:16px;height:16px;left:10px;top:112px"></div><div class="dot" style="width:8px;height:8px;left:18px;top:128px;background:#ffe3c2"></div>
        <div class="ring" style="width:14px;height:14px;right:10px;top:176px"></div><div class="dot" style="width:7px;height:7px;right:6px;top:170px;background:#bfe8e3"></div>
        <div class="badge"><?php if ($logo): ?><img src="<?= $e($logo) ?>" alt=""><?php else: ?><b><?= $e($b1) ?></b><?php endif; ?></div>
        <div class="f-name"><?= $e($instName) ?></div>
        <div class="f-tag"><?= $e($S['tagline']) ?></div>
        <div class="f-photo"><?php if ($photo): ?><img src="<?= $e($photo) ?>" alt=""><?php else: ?><span><?= $e($init) ?></span><?php endif; ?></div>
        <div class="f-id">STUDENT ID<b><?= $e($c['enrollment_no']) ?></b></div>
        <div class="f-stu"><?= $e($name) ?></div>
        <div class="f-rows">
            <div><span>Father's Name</span><b>: <?= $e($c['father_name'] ?: '-') ?></b></div>
            <div><span>Course</span><b>: <?= $e($c['course']) ?></b></div>
            <div><span>Batch</span><b>: <?= $e($batch ?: '-') ?></b></div>
            <div><span>Valid Till</span><b>: <?= $e($validFor($c)) ?></b></div>
        </div>
        <svg class="svg-bot" viewBox="0 0 204 62" preserveAspectRatio="none"><path class="p1" d="M0 30C50 6 120 16 204 2V62H0Z"/><path class="p2" d="M0 34C46 22 70 54 120 46C150 41 176 24 204 26V62H0Z" style="opacity:0"/><path class="p2" d="M0 14C40 -2 76 30 124 26C160 23 184 8 204 10V40C176 36 150 52 112 50C70 48 34 26 0 40Z"/></svg>
    </div></div>
    <span class="lbl">Front &middot; <?= $e($name) ?></span>
  </div>
  <div>
    <div class="zoom"><div class="card back">
        <svg class="svg-top" viewBox="0 0 204 96" preserveAspectRatio="none"><path class="p1" d="M0 0H204V18C170 -4 150 40 100 26C60 15 40 50 0 38Z"/><path class="p2" d="M0 0H204V8C166 -10 146 30 98 16C58 5 36 38 0 26Z"/></svg>
        <div class="dot" style="width:11px;height:11px;right:34px;top:32px;background:var(--c1)"></div>
        <div class="dot" style="width:7px;height:7px;right:50px;top:48px;background:#ffd9b0"></div>
        <div class="ring" style="width:16px;height:16px;left:10px;top:76px"></div><div class="dot" style="width:8px;height:8px;left:26px;top:70px;background:#bfe8e3"></div>
        <div class="b-call"><i>For Enquiry</i><b><?= $e($S['phone'] ?: '') ?></b></div>
        <div class="b-addr"><i>INSTITUTE ADDRESS</i><p><?= $e($S['address']) ?></p>
            <small><?= $e($S['email']) ?><?= $web ? ' | ' . $e($web) : '' ?></small></div>
        <div class="b-terms"><b>STUDENT INFO</b>Mobile: <?= $e($c['phone']) ?><br>DOB: <?= $c['dob'] ? $e(date('d M Y', strtotime($c['dob']))) : '-' ?><?= $c['guardian_phone'] ? '<br>Guardian: ' . $e($c['guardian_phone']) : '' ?><br>If found, please return to the address above.</div>
        <div class="b-qr"><canvas width="96" height="96" data-qr="<?= $e($c['enrollment_no']) ?>"></canvas><small><?= $e($c['enrollment_no']) ?></small></div>
        <div class="b-sign"><?php if ($sign): ?><img src="<?= $e($sign) ?>" alt=""><?php endif; ?><div><?= $S['director_name'] !== '' ? $e($S['director_name']) . '<br>' : '' ?>Authorized Signature</div></div>
        <svg class="svg-bot" viewBox="0 0 204 62" preserveAspectRatio="none"><path class="p1" d="M0 30C50 6 120 16 204 2V62H0Z"/><path class="p2" d="M0 14C40 -2 76 30 124 26C160 23 184 8 204 10V40C176 36 150 52 112 50C70 48 34 26 0 40Z"/></svg>
    </div></div>
    <span class="lbl">Back</span>
  </div>
</div>
<?php
    return ob_get_clean();
}

function idcard_qr_script($prefix) { ?>
<script src="<?= idcard_e($prefix) ?>certificate/assets/qr.js"></script>
<script>
document.querySelectorAll('canvas[data-qr]').forEach(function(cv){
  if(!window.NCAQR) return;
  var qr=window.NCAQR(cv.getAttribute('data-qr')), n=qr.getModuleCount(), ctx=cv.getContext('2d'), cell=cv.width/n;
  ctx.fillStyle='#fff'; ctx.fillRect(0,0,cv.width,cv.height); ctx.fillStyle='#1f2933';
  for(var r=0;r<n;r++)for(var c=0;c<n;c++) if(qr.isDark(r,c)) ctx.fillRect(Math.floor(c*cell),Math.floor(r*cell),Math.ceil(cell),Math.ceil(cell));
});
function doPrint(mode){
  document.body.className=mode;
  var s=document.getElementById('pg')||document.head.appendChild(Object.assign(document.createElement('style'),{id:'pg'}));
  s.textContent = mode==='sheet' ? '@page{size:A4;margin:8mm}' : '@page{size:54mm 86mm;margin:0}';
  window.print();
}
</script>
<?php }
