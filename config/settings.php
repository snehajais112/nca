<?php
// Institute Settings (edited from admin/settings.php) + fee-receipt helpers.
// Every public page reads its name / phone / email / address / logo / social links from here.
require_once __DIR__ . '/helpers.php';

const INST_UPLOAD_DIR = __DIR__ . '/../uploads/settings/';

// key => default value (used until the admin saves something different)
function inst_defaults() {
    return [
        'institute_name' => 'NCA IT Solution',
        'tagline'        => 'IT Training & Software Development',
        'director_name'  => '',
        'phone'          => '+91 8287584509',
        'alt_phone'      => '',
        'email'          => 'ncaitsolution@gmail.com',
        'website'        => '',
        'address'        => 'Iconic Corinthian Tower, Floor 7, Office No. 705, Electronic City Metro Station, Noida, Uttar Pradesh',
        'gst'            => '',
        'pan'            => '',
        'bank_holder'    => '',
        'bank_name'      => '',
        'bank_account'   => '',
        'bank_ifsc'      => '',
        'bank_branch'    => '',
        'upi_id'         => '',
        'logo'           => '',
        'og_image'       => '',
        'hr_admin_name'  => '',
        'hr_admin_role'  => '',
        'hr_admin_email' => '',
        'hr_admin_phone' => '',
        'hr_weekly_off'  => '',
        'hr_prob_soon_days' => '',
        'admin_pass_hash'=> '',
        'seo_title'      => '',
        'seo_description'=> '',
        'seo_keywords'   => '',
        'ga_id'          => '',
        'gsc_verify'     => '',
        'bing_verify'    => '',
        'favicon'        => '',
        'facebook'       => '',
        'instagram'      => '',
        'linkedin'       => '',
        'youtube'        => '',
        'twitter'        => '',
        'whatsapp'       => '+91 8287584509',
        'signature'      => '',
        'stamp'          => '',
        // v24 HR letters (only what was missing). Authorized signatory NAME = director_name; images = signature / stamp; GSTIN = gst.
        'signatory_designation' => 'Director',
        'hr_doc_prefix'  => '',      // blank = first word of the institute name (e.g. NCA)
        'hr_numfmt_offer' => '', 'hr_numfmt_joining' => '', 'hr_numfmt_appointment' => '', 'hr_numfmt_other' => '',   // blank = {PREFIX}/HR/OL/{YYYY}/{SEQ} style default
        'hr_work_hours'  => '',      // default "Working Hours" on letters (blank = 10:00 AM to 6:00 PM)
        'hr_work_days'   => '',      // default "Weekly Working Days" on letters (blank = 6 days)
    ];
}

function inst_ensure_table() {
    global $conn;
    static $done = false;
    if ($done || empty($conn)) return;
    $done = true;
    $conn->query("CREATE TABLE IF NOT EXISTS institute_settings (
        skey VARCHAR(40) NOT NULL PRIMARY KEY,
        svalue TEXT
    ) CHARACTER SET utf8mb4");
}

function inst_all($refresh = false) {
    global $conn;
    static $cache = null;
    if ($cache !== null && !$refresh) return $cache;
    $cache = inst_defaults();
    if (!empty($conn)) {
        inst_ensure_table();
        if ($r = $conn->query("SELECT skey, svalue FROM institute_settings")) {
            while ($row = $r->fetch_assoc()) {
                if (array_key_exists($row['skey'], $cache)) $cache[$row['skey']] = (string)$row['svalue'];
            }
        }
    }
    return $cache;
}

function inst($key) { $a = inst_all(); return $a[$key] ?? ''; }

// URL of an uploaded image. $prefix = path from the current page to the site root ('' , '../').
function inst_img($key, $prefix = '') {
    $f = basename(inst($key));
    if ($f === '' || !is_file(INST_UPLOAD_DIR . $f)) return '';
    return $prefix . 'uploads/settings/' . rawurlencode($f) . '?v=' . filemtime(INST_UPLOAD_DIR . $f);
}

// "NCA IT Solution" -> ['NCA', 'IT SOLUTION'] for the two-line logo lockup
function inst_brand() {
    $n = trim(inst('institute_name'));
    $p = preg_split('/\s+/', $n, 2);
    return [$p[0] ?? $n, strtoupper($p[1] ?? '')];
}

function inst_digits($v) {
    $d = preg_replace('/\D/', '', (string)$v);
    if (strlen($d) === 10) $d = '91' . $d;
    return $d;
}
function inst_tel($v) { return '+' . inst_digits($v); }

function inst_favicon_tag($prefix = '') {
    $u = inst_img('favicon', $prefix);
    return $u ? '<link rel="icon" href="' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '">' : '';
}

// ---------------- Fee receipt helpers ----------------
const RECEIPT_PREFIX = 'NCA-FR-';   // NCA-FR-2026-0003

function receipt_modes() { return ['Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque', 'Online']; }

function receipt_next_no($conn, $year) {
    $like = RECEIPT_PREFIX . $year . '-%';
    $n = 0;
    $st = $conn->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(receipt_no, '-', -1) AS UNSIGNED)) FROM fee_receipts WHERE receipt_no LIKE ?");
    if ($st) {
        $st->bind_param('s', $like);
        $st->execute();
        $st->bind_result($max);
        if ($st->fetch()) $n = (int)$max;
        $st->close();
    }
    return RECEIPT_PREFIX . $year . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}

// 1234567.5 -> "Rs. 12,34,567.50"
function fmt_rs($n) {
    $n = round((float)$n, 2);
    $neg = $n < 0; $n = abs($n);
    [$int, $dec] = explode('.', number_format($n, 2, '.', ''));
    $last3 = substr($int, -3);
    $rest  = substr($int, 0, -3);
    if ($rest !== '') $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',';
    return ($neg ? '- ' : '') . 'Rs. ' . $rest . $last3 . '.' . $dec;
}

function inr_words($amount) {
    $amount = round((float)$amount, 2);
    $rupees = (int)floor($amount);
    $paise  = (int)round(($amount - $rupees) * 100);
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
             'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = function ($n) use ($ones, $tens) {
        return $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
    };
    $three = function ($n) use ($ones, $two) {
        $s = '';
        if ($n >= 100) { $s = $ones[intdiv($n, 100)] . ' Hundred'; $n %= 100; }
        if ($n) $s .= ($s ? ' ' : '') . $two($n);
        return $s;
    };
    $words = function ($n) use ($three) {
        if ($n === 0) return 'Zero';
        $parts = [];
        foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand'] as $div => $name) {
            if ($n >= $div) { $parts[] = $three(intdiv($n, $div)) . ' ' . $name; $n %= $div; }
        }
        if ($n) $parts[] = $three($n);
        return implode(' ', $parts);
    };
    $out = 'Rupees ' . $words($rupees);
    if ($paise) $out .= ' and ' . $words($paise) . ' Paise';
    return $out . ' Only';
}

// Single source of truth for the maths (the form JS mirrors it for the live preview).
// GST is INCLUDED in the fee: fees - discount = total the student pays. CGST/SGST are only carved out of that total
// for the receipt, so the student never pays anything extra. taxable = total / (1 + rate).
function receipt_calc($course, $reg, $material, $other, $discount, $cgstPct, $sgstPct, $prev, $paid) {
    $gross = round($course + $reg + $material + $other, 2);
    $total = max(0, round($gross - $discount, 2));
    $rate  = $cgstPct + $sgstPct;
    $taxable = $rate > 0 ? round($total * 100 / (100 + $rate), 2) : $total;
    $cgst = round($taxable * $cgstPct / 100, 2);
    $sgst = $rate > 0 ? round($total - $taxable - $cgst, 2) : 0.0;   // remainder, so taxable + CGST + SGST == total exactly
    return [
        'gross' => $gross, 'subtotal' => $total, 'taxable' => $taxable, 'cgst_amt' => $cgst, 'sgst_amt' => $sgst,
        'grand' => $total, 'balance' => round($total - $prev - $paid, 2),
    ];
}
