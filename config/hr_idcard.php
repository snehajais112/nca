<?php
// Employee ID cards (HR module). Student ID cards (config/idcard_render.php) are NOT touched.
// Design: orange / black / cream vertical card, CR80 portrait 54mm x 86mm (same size as the student card).
//
// Card number series:  NCA 2026/09/KN001
//                      |   |    |  |  '-- running serial (never reused, never resets)
//                      |   |    |  '----- series letters
//                      |   '----'-------- year / month of JOINING
//                      '----------------- prefix
// Change HR_IDC_PREFIX / HR_IDC_SERIES / HR_IDC_PAD below to change the format. Already issued numbers never change.
require_once __DIR__ . '/hr.php';
require_once __DIR__ . '/idcard_render.php';     // idcard_e() and idcard_qr_script() (QR + print helper) are shared

const HR_IDC_PREFIX       = 'NCA ';
const HR_IDC_SERIES       = 'KN';
const HR_IDC_PAD          = 3;
const HR_IDC_SEQ_KEY      = 'idcard_emp_kn';     // row in hrm_sequences
const HR_IDC_VALID_MONTHS = 12;                  // default validity from the issue date

// ---------------------------------------------------------------- table (auto-created, same convention as the rest of HR)
function hr_idcard_boot($conn) {
    static $done = null;
    if ($done !== null) return $done;
    $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $q = "CREATE TABLE IF NOT EXISTS hrm_id_cards (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        card_no VARCHAR(40) NOT NULL,
        issue_date DATE NOT NULL,
        valid_till DATE NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'Active',
        issued_by VARCHAR(60) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_idc_emp (employee_id),
        UNIQUE KEY uq_idc_no (card_no),
        KEY idx_idc_status (status),
        CONSTRAINT fk_idc_emp FOREIGN KEY (employee_id) REFERENCES hrm_employees(id) ON DELETE CASCADE ON UPDATE CASCADE
    )$T";
    $ok = (bool)$conn->query($q);
    if (!$ok) {                                   // older MySQL/MariaDB: retry without the foreign key
        $q2 = preg_replace('/,\s*CONSTRAINT\s+fk_idc_emp[^\n]*/i', '', $q);
        $ok = (bool)$conn->query($q2);
        if (!$ok) error_log('HR ID card table error: ' . $conn->error);
    }
    $done = $ok;
    return $ok;
}

// ---------------------------------------------------------------- number series
// Atomic counter in hrm_sequences (same technique as hr_generate_employee_id): two requests can never get the same serial.
function hr_idcard_next_no($conn, $joiningDate) {
    $t = $joiningDate && $joiningDate !== '0000-00-00' ? strtotime($joiningDate) : false;
    if (!$t) $t = time();
    if (hr_exec($conn, "INSERT INTO hrm_sequences (seq_key, last_value) VALUES (?, 0) ON DUPLICATE KEY UPDATE seq_key = seq_key", 's', [HR_IDC_SEQ_KEY]) === false) return null;
    if (hr_exec($conn, "UPDATE hrm_sequences SET last_value = LAST_INSERT_ID(last_value + 1) WHERE seq_key = ?", 's', [HR_IDC_SEQ_KEY]) === false) return null;
    $n = (int)hr_val($conn, "SELECT LAST_INSERT_ID()");
    if ($n <= 0) return null;
    return HR_IDC_PREFIX . date('Y/m', $t) . '/' . HR_IDC_SERIES . str_pad((string)$n, HR_IDC_PAD, '0', STR_PAD_LEFT);
}

// ---------------------------------------------------------------- issue / cancel / validity
// Returns the card number, or null with $err filled.
function hr_idcard_issue($conn, $empId, &$err) {
    $err = '';
    $emp = hr_row($conn, "SELECT id, emp_code, full_name, joining_date FROM hrm_employees WHERE id = ?", 'i', [$empId]);
    if (!$emp) { $err = 'Employee not found.'; return null; }
    $today = date('Y-m-d');
    $valid = hr_add_months($today, HR_IDC_VALID_MONTHS) ?: date('Y-m-d', strtotime('+1 year'));
    $actor = mb_substr((string)($_SESSION['admin_name'] ?? (defined('ADMIN_USER') ? ADMIN_USER : 'admin')), 0, 60);

    $card = hr_row($conn, "SELECT id, card_no, status FROM hrm_id_cards WHERE employee_id = ?", 'i', [$empId]);
    if ($card) {
        if ($card['status'] === 'Active') return $card['card_no'];          // already issued: nothing to do
        // Re-issue after a cancel: SAME number, fresh dates
        if (hr_exec($conn, "UPDATE hrm_id_cards SET status = 'Active', issue_date = ?, valid_till = ?, issued_by = ? WHERE id = ?", 'sssi', [$today, $valid, $actor, (int)$card['id']]) === false) {
            $err = 'Could not re-issue the card. Please try again.'; return null;
        }
        hr_log_emp($conn, 'ID Card Re-issued', $empId, $emp['emp_code'] . ' ' . $emp['full_name'] . ' - ' . $card['card_no']);
        return $card['card_no'];
    }
    for ($try = 0; $try < 3; $try++) {
        $no = hr_idcard_next_no($conn, $emp['joining_date']);
        if (!$no) { $err = 'Could not generate the ID card number. Please try again.'; return null; }
        if (hr_exec($conn, "INSERT INTO hrm_id_cards (employee_id, card_no, issue_date, valid_till, status, issued_by) VALUES (?, ?, ?, ?, 'Active', ?)", 'issss', [$empId, $no, $today, $valid, $actor]) !== false) {
            hr_log_emp($conn, 'ID Card Issued', $empId, $emp['emp_code'] . ' ' . $emp['full_name'] . ' - ' . $no);
            return $no;
        }
        if (($GLOBALS['hr_errno'] ?? 0) !== 1062) break;                     // only a duplicate key is worth a retry
    }
    $err = 'Could not save the ID card. Please try again.';
    return null;
}
function hr_idcard_cancel($conn, $empId) {
    $card = hr_row($conn, "SELECT c.id, c.card_no, e.full_name, e.emp_code FROM hrm_id_cards c JOIN hrm_employees e ON e.id = c.employee_id WHERE c.employee_id = ? AND c.status = 'Active'", 'i', [$empId]);
    if (!$card) return false;
    if (hr_exec($conn, "UPDATE hrm_id_cards SET status = 'Cancelled' WHERE id = ?", 'i', [(int)$card['id']]) === false) return false;
    hr_log_emp($conn, 'ID Card Cancelled', $empId, $card['emp_code'] . ' ' . $card['full_name'] . ' - ' . $card['card_no']);
    return true;
}
function hr_idcard_set_valid($conn, $empId, $ymd) {
    if (!hr_date_ok($ymd)) return false;
    return hr_exec($conn, "UPDATE hrm_id_cards SET valid_till = ? WHERE employee_id = ? AND status = 'Active'", 'si', [$ymd, $empId]) !== false;
}

// ---------------------------------------------------------------- Code 128 (subset B) barcode, drawn server-side as inline SVG
function hr_code128_svg($text, $class = 'bc') {
    static $P = null;
    if ($P === null) $P = [
        '11011001100','11001101100','11001100110','10010011000','10010001100','10001001100','10011001000','10011000100','10001100100','11001001000',
        '11001000100','11000100100','10110011100','10011011100','10011001110','10111001100','10011101100','10011100110','11001110010','11001011100',
        '11001001110','11011100100','11001110100','11101101110','11101001100','11100101100','11100100110','11101100100','11100110100','11100110010',
        '11011011000','11011000110','11000110110','10100011000','10001011000','10001000110','10110001000','10001101000','10001100010','11010001000',
        '11000101000','11000100010','10110111000','10110001110','10001101110','10111011000','10111000110','10001110110','11101110110','11010001110',
        '11000101110','11011101000','11011100010','11011101110','11101011000','11101000110','11100010110','11101101000','11101100010','11100011010',
        '11101111010','11001000010','11110001010','10100110000','10100001100','10010110000','10010000110','10000101100','10000100110','10110010000',
        '10110000100','10011010000','10011000010','10000110100','10000110010','11000010010','11001010000','11110111010','11000010100','10001111010',
        '10100111100','10010111100','10010011110','10111100100','10011110100','10011110010','11110100100','11110010100','11110010010','11011011110',
        '11011110110','11110110110','10101111000','10100011110','10001011110','10111101000','10111100010','11110101000','11110100010','10111011110',
        '10111101110','11101011110','11110101110','11010000100','11010010000','11010011100',
    ];
    $vals = [];
    foreach (str_split((string)$text) as $ch) {
        $o = ord($ch);
        $vals[] = ($o >= 32 && $o <= 126) ? $o - 32 : 31;      // anything outside printable ASCII becomes '?'
    }
    $sum = 104;                                                  // start code B
    foreach ($vals as $i => $v) $sum += ($i + 1) * $v;
    $bits = $P[104];
    foreach ($vals as $v) $bits .= $P[$v];
    $bits .= $P[$sum % 103] . '1100011101011';                   // check character + stop pattern (with final bar)
    $rects = ''; $n = strlen($bits); $i = 0;
    while ($i < $n) {
        if ($bits[$i] === '1') {
            $j = $i; while ($j < $n && $bits[$j] === '1') $j++;
            $rects .= '<rect x="' . $i . '" y="0" width="' . ($j - $i) . '" height="1"/>';
            $i = $j;
        } else $i++;
    }
    return '<svg class="' . idcard_e($class) . '" viewBox="0 0 ' . $n . ' 1" preserveAspectRatio="none" shape-rendering="crispEdges" fill="#111" aria-label="Barcode ' . idcard_e($text) . '" role="img">' . $rects . '</svg>';
}

// ---------------------------------------------------------------- card text
function hr_idcard_terms($S) {
    $n = trim((string)($S['institute_name'] ?? '')) ?: 'the company';
    return [
        'Property of ' . $n . '. Wear this card visibly while on the premises.',
        'Not transferable. Report loss or damage to HR immediately.',
        'If found, please return it to the address given below.',
    ];
}

// ---------------------------------------------------------------- CSS
function hr_idcard_css() {
    ob_start(); ?>
:root{--or:#f58220;--cr:#f3e6c8;--bk:#1d1e21;--tx:#2a2d33}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,Arial,Helvetica,sans-serif;background:#e9ecee;color:var(--tx);-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{position:sticky;top:0;z-index:50;background:#1d1e21;color:#fff;padding:10px clamp(12px,3vw,32px);display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.bar a,.bar button{background:#f58220;color:#fff;border:0;border-radius:18px;padding:8px 16px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;white-space:nowrap}
.bar a.alt{background:transparent;color:#f58220;border:1px solid #f58220}
.bar form{display:flex;gap:6px;align-items:center;flex-wrap:wrap;font-size:12px;color:#fff;margin-left:auto}
.bar input{padding:6px 8px;border-radius:6px;border:0;font:inherit;font-size:12px}
.flash{background:#fff3e0;color:#7a3e00;padding:8px 14px;font-size:12px;text-align:center}
.stage{padding:24px clamp(10px,3vw,32px) 50px;display:flex;flex-direction:column;gap:26px;align-items:center}
.pair{display:flex;gap:26px;flex-wrap:wrap;justify-content:center;align-items:flex-start}
.lbl{display:block;text-align:center;font-size:11px;color:#7d8790;margin-top:8px;letter-spacing:.4px;text-transform:uppercase}
.zoom{zoom:1.9}
.empty{background:#fff;padding:34px;border-radius:12px;text-align:center;color:#777;max-width:420px}

/* ===== CARD: CR80 portrait 54mm x 86mm (204 x 325 px) ===== */
.card{position:relative;width:54mm;height:86mm;background:#fff;border-radius:3.4mm;overflow:hidden;box-shadow:0 6px 22px rgba(0,0,0,.22);font-size:9px;line-height:1.25;break-inside:avoid;page-break-inside:avoid}
.card .bg{position:absolute;left:0;top:0;width:100%;height:100%;display:block}
.slot{position:absolute;top:9px;left:50%;width:38px;height:7px;margin-left:-19px;border-radius:4px}
.front .slot{background:#d9dce0;box-shadow:inset 0 1px 2px rgba(0,0,0,.35)}
.back .slot{background:#fff;border:1px solid #c9cdd2}
/* front */
.f-brand{position:absolute;top:24px;left:12px;right:12px;display:flex;align-items:center;gap:6px;color:#fff}
.f-brand .lg{width:26px;height:26px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;flex:0 0 26px;border:1.5px solid var(--or)}
.f-brand .lg img{max-width:20px;max-height:20px;object-fit:contain}
.f-brand .lg b{font-size:8px;font-weight:900;color:var(--bk)}
.f-brand .tx b{display:block;font-size:8.2px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;line-height:1.1}
.f-brand .tx small{display:block;font-size:5.2px;color:#c9ccd1;margin-top:1px;letter-spacing:.2px}
.f-photo{position:absolute;top:66px;left:50%;width:76px;height:76px;margin-left:-38px;border-radius:50%;border:3px solid #fff;box-shadow:0 0 0 1.5px var(--or);background:#eceff1;overflow:hidden}
.f-photo img{width:100%;height:100%;object-fit:cover;display:block}
.f-photo span{display:flex;height:100%;align-items:center;justify-content:center;font-size:26px;font-weight:800;color:var(--or);background:#fff4e8}
.f-name{position:absolute;top:212px;left:8px;right:8px;text-align:center;font-weight:800;text-transform:uppercase;line-height:1.1;letter-spacing:.2px;color:var(--bk)}
.f-name em{font-style:normal;color:var(--or)}
.f-name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.f-name.n1{font-size:17px}.f-name.n2{font-size:14px}.f-name.n3{font-size:11px}.f-name.n4{font-size:9px}
.f-role{position:absolute;top:236px;left:10px;right:10px;display:flex;align-items:center;justify-content:center;gap:5px;font-size:8.4px;font-weight:600;color:#2f3338;text-align:center}
.f-role:before,.f-role:after{content:"";width:14px;height:1px;background:#2f3338;flex:0 0 14px}
.f-rows{position:absolute;top:257px;left:26px;right:14px;font-size:7.4px;color:var(--bk)}
.f-rows div{display:grid;grid-template-columns:34px 8px 1fr;margin-bottom:2.4px;align-items:baseline}
.f-rows i{font-style:normal}.f-rows span{color:#5b616a}.f-rows b{font-weight:700;word-break:break-word}
.f-bar{position:absolute;left:14px;right:14px;top:283px;height:30px;border:1px solid #1d1e21;border-radius:3px;padding:3px 5px;background:#fff}
.f-bar .bc{display:block;width:100%;height:100%}
/* back */
.b-pill{position:absolute;top:26px;left:38px;right:38px;height:19px;border:1px solid var(--or);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:8.2px;font-weight:700;color:var(--bk);background:#fff}
.b-terms{position:absolute;top:56px;left:14px;right:14px}
.b-terms div{display:flex;gap:6px;margin-bottom:7px;font-size:6.2px;line-height:1.35;color:#555b63}
.b-terms svg{flex:0 0 9px;width:9px;height:9px;margin-top:.5px}
.b-who{position:absolute;top:127px;left:14px;display:flex;align-items:center;gap:7px}
.b-who .lg{width:28px;height:28px;border-radius:50%;background:#fff;border:1px solid #d9dce0;display:flex;align-items:center;justify-content:center;overflow:hidden;flex:0 0 28px}
.b-who .lg img{max-width:22px;max-height:22px;object-fit:contain}
.b-who .lg b{font-size:8px;font-weight:900;color:var(--or)}
.b-who p{font-size:6.1px;line-height:1.5;color:#444;white-space:nowrap}
.b-who p span{display:inline-block;width:36px;color:#7b828a}.b-who p b{font-weight:700;color:var(--bk)}
.b-info{position:absolute;top:241px;left:60px;right:60px;height:16px;border:1px solid #fff;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:7.6px;font-weight:700;color:#fff;letter-spacing:.3px}
.b-list{position:absolute;top:264px;left:14px;width:128px;color:#fff;font-size:5.9px;line-height:1.3}
.b-list div{display:flex;gap:5px;margin-bottom:3.2px;align-items:flex-start;word-break:break-word}
.b-list svg{flex:0 0 8px;width:8px;height:8px;margin-top:.3px}
.b-list .ad{display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.b-qr{position:absolute;right:12px;top:262px;width:46px;height:46px;background:#fff;padding:2px;border-radius:2px}
.b-qr canvas{display:block;width:42px;height:42px}
@media(max-width:600px){.zoom{zoom:1.35}.bar form{margin-left:0;width:100%}}
@media print{
  body{background:#fff}.bar,.flash,.lbl,.noprint{display:none!important}
  .stage{padding:0;gap:0;display:block}.pair{display:contents}.zoom{zoom:1}
  .card{box-shadow:none}
  body.sheet .stage{display:grid;grid-template-columns:repeat(3,54mm);gap:5mm;justify-content:center}
  body.sheet .card{outline:.2mm dashed #bbb}
  body.single .card{break-after:page;border-radius:0}
}
<?php
    return ob_get_clean();
}

// ---------------------------------------------------------------- one employee: front + back
// $c: employee_id, full_name, desig_name, blood_group, photo, card_no, issue_date, valid_till
// $o: S (institute settings), logo (url), b1 (brand initials), photo_url (prefix, the employee id is appended)
function hr_idcard_pair($c, $o) {
    $e = 'idcard_e';
    $S = $o['S']; $logo = $o['logo']; $b1 = $o['b1'];
    $name = trim((string)$c['full_name']);
    $parts = preg_split('/\s+/', $name, 2);
    $first = $parts[0] ?? $name; $rest = $parts[1] ?? '';
    $len = mb_strlen($name);
    $nameCls = $len <= 14 ? 'n1' : ($len <= 18 ? 'n2' : ($len <= 23 ? 'n3' : 'n4'));
    $photo = !empty($c['photo']) ? $o['photo_url'] . (int)$c['employee_id'] : '';
    $role = trim((string)($c['desig_name'] ?? '')) ?: 'Employee';
    $blood = trim((string)($c['blood_group'] ?? '')) ?: '-';
    $no = (string)$c['card_no'];
    $inst = trim((string)$S['institute_name']);
    $web = trim(preg_replace('#^https?://#', '', rtrim((string)$S['website'], '/')));
    $fd = function ($d) { return ($d && $d !== '0000-00-00') ? date('d/m/y', strtotime($d)) : '-'; };
    $terms = hr_idcard_terms($S);
    $iconDoc = '<svg viewBox="0 0 12 12"><rect x="1.5" y="0.8" width="9" height="10.4" rx="1.6" fill="#f58220"/><path d="M3.6 4h4.8M3.6 6h4.8M3.6 8h3" stroke="#fff" stroke-width="1" stroke-linecap="round"/></svg>';
    $icoPhone = '<svg viewBox="0 0 24 24" fill="none" stroke="#f58220" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>';
    $icoMail = '<svg viewBox="0 0 24 24" fill="none" stroke="#f58220" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>';
    $icoWeb = '<svg viewBox="0 0 24 24" fill="none" stroke="#f58220" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg>';
    $icoPin = '<svg viewBox="0 0 24 24" fill="none" stroke="#f58220" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
    ob_start(); ?>
<div class="pair">
  <div>
    <div class="zoom"><div class="card front">
        <svg class="bg" viewBox="0 0 204 325" preserveAspectRatio="none" aria-hidden="true">
            <rect width="204" height="325" fill="#fff"/>
            <path d="M0 116C60 130 140 168 204 190V208C140 186 60 150 0 134Z" fill="#f3e6c8"/>
            <path d="M0 86C60 94 140 132 204 156V190C140 168 60 130 0 116Z" fill="#f58220"/>
            <path d="M0 0H204V156C140 132 60 94 0 86Z" fill="#1d1e21"/>
        </svg>
        <div class="slot"></div>
        <div class="f-brand"><div class="lg"><?php if ($logo): ?><img src="<?= $e($logo) ?>" alt=""><?php else: ?><b><?= $e($b1) ?></b><?php endif; ?></div>
            <div class="tx"><b><?= $e($inst) ?></b><?php if (trim((string)$S['tagline']) !== ''): ?><small><?= $e($S['tagline']) ?></small><?php endif; ?></div></div>
        <div class="f-photo"><?php if ($photo): ?><img src="<?= $e($photo) ?>" alt=""><?php else: ?><span><?= $e(hr_initials($name)) ?></span><?php endif; ?></div>
        <div class="f-name <?= $nameCls ?>"><em><?= $e($first) ?></em><?= $rest !== '' ? ' ' . $e($rest) : '' ?></div>
        <div class="f-role"><?= $e($role) ?></div>
        <div class="f-rows">
            <div><span>ID No</span><i>:</i><b><?= $e($no) ?></b></div>
            <div><span>Blood</span><i>:</i><b><?= $e($blood) ?></b></div>
        </div>
        <div class="f-bar"><?= hr_code128_svg($no) ?></div>
    </div></div>
    <span class="lbl">Front &middot; <?= $e($name) ?></span>
  </div>
  <div>
    <div class="zoom"><div class="card back">
        <svg class="bg" viewBox="0 0 204 325" preserveAspectRatio="none" aria-hidden="true">
            <rect width="204" height="325" fill="#fff"/>
            <path d="M0 198C70 204 150 192 204 146V164C150 214 70 222 0 218Z" fill="#f3e6c8"/>
            <path d="M0 172C70 182 150 162 204 108V146C150 192 70 204 0 198Z" fill="#f58220"/>
            <path d="M0 232C70 240 150 224 204 176V325H0Z" fill="#1d1e21"/>
        </svg>
        <div class="slot"></div>
        <div class="b-pill">Terms And Conditions</div>
        <div class="b-terms"><?php foreach ($terms as $t): ?><div><?= $iconDoc ?><span><?= $e($t) ?></span></div><?php endforeach; ?></div>
        <div class="b-who"><div class="lg"><?php if ($logo): ?><img src="<?= $e($logo) ?>" alt=""><?php else: ?><b><?= $e($b1) ?></b><?php endif; ?></div>
            <p><span>Issue Date</span><b><?= $e($fd($c['issue_date'])) ?></b><br><span>Expire Date</span><b><?= $e($fd($c['valid_till'])) ?></b></p></div>
        <div class="b-info">Information</div>
        <div class="b-list">
            <?php if (trim((string)$S['phone']) !== ''): ?><div><?= $icoPhone ?><span><?= $e($S['phone']) ?></span></div><?php endif; ?>
            <?php if (trim((string)$S['email']) !== ''): ?><div><?= $icoMail ?><span><?= $e($S['email']) ?></span></div><?php endif; ?>
            <?php if ($web !== ''): ?><div><?= $icoWeb ?><span><?= $e($web) ?></span></div><?php endif; ?>
            <?php if (trim((string)$S['address']) !== ''): ?><div><?= $icoPin ?><span class="ad"><?= $e($S['address']) ?></span></div><?php endif; ?>
        </div>
        <div class="b-qr"><canvas width="96" height="96" data-qr="<?= $e($no) ?>"></canvas></div>
    </div></div>
    <span class="lbl">Back</span>
  </div>
</div>
<?php
    return ob_get_clean();
}
