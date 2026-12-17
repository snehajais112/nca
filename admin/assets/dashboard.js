/* Admin dashboard: loads data from api/dashboard.php and draws it. No external libraries. */
(function () {
    'use strict';
    var cfg = window.DASH_CFG || { api: 'api/dashboard.php', login: 'enquiries.php', pages: {} };
    var $ = function (id) { return document.getElementById(id); };
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var COLORS = ['#57091c', '#d9a441', '#2563eb', '#16a34a', '#7c3aed', '#d97706', '#0891b2', '#b91c1c', '#6b7280', '#be185d'];
    var STATUS_COLOR = {
        'Pending': '#d97706', 'Approved': '#16a34a', 'Rejected': '#b91c1c',
        'New': '#2563eb', 'Contacted': '#d97706', 'Interested': '#7c3aed', 'Not Interested': '#6b7280', 'Converted': '#16a34a',
        'Active': '#16a34a', 'Revoked': '#b91c1c', 'Cancelled': '#6b7280', 'Not Filled': '#6b7280'
    };
    var GROUP_NAME = { day: 'Daily', week: 'Weekly', month: 'Monthly' };
    var state = { overview: null, an: null, reqId: 0 };

    // ---------- formatting / escaping ----------
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }
    function toNum(v) { var n = Number(v); return isFinite(n) ? n : 0; }
    function num(v) { return toNum(v).toLocaleString('en-IN'); }
    function rs(v) { return 'Rs. ' + toNum(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function rsShort(v) {
        v = toNum(v);
        if (v >= 1e7) return trim(v / 1e7) + 'Cr';
        if (v >= 1e5) return trim(v / 1e5) + 'L';
        if (v >= 1e3) return trim(v / 1e3) + 'k';
        return String(trim(v));
    }
    function trim(n) { return parseFloat(n.toFixed(2)); }
    function parts(s) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || '')); return m ? { y: +m[1], m: +m[2], d: +m[3] } : null; }
    function fdate(s) { var p = parts(s); return p ? p.d + ' ' + MONTHS[p.m - 1] + ' ' + p.y : '-'; }
    function fshort(s) { var p = parts(s); return p ? p.d + ' ' + MONTHS[p.m - 1] : ''; }
    function link(page, qs) { return cfg.pages && cfg.pages[page] ? cfg.pages[page] + (qs || '') : null; }
    function pill(status) {
        return '<span class="pill" style="background:' + (STATUS_COLOR[status] || '#6b7280') + '">' + esc(status || '-') + '</span>';
    }
    function btn(href, text, blank) {
        return href ? '<a class="btn sm" href="' + esc(href) + '"' + (blank ? ' target="_blank" rel="noopener"' : '') + '>' + esc(text) + '</a>' : '';
    }
    function loadingHtml() { return '<div class="loading">Loading&hellip;</div>'; }
    function errHtml(retryId) {
        return '<div class="errbox">Unable to load this section. Please try again.<br><button type="button" class="btn sm" data-retry="' + retryId + '">Retry</button></div>';
    }

    // ---------- API ----------
    function api(params) {
        var qs = Object.keys(params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
        return fetch(cfg.api + '?' + qs, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) {
            if (r.status === 401) { window.location.href = cfg.login; throw new Error('auth'); }
            return r.json().then(function (j) {
                if (!j || j.success !== true) { var e = new Error('api'); e.status = r.status; e.userMsg = (r.status === 400 && j && j.message) ? j.message : ''; throw e; }
                return j.data;
            }, function () { throw new Error('bad-json'); });
        });
    }

    // ---------- tooltip ----------
    var tip = $('dTip');
    function showTip(el, x, y) {
        tip.textContent = el.getAttribute('data-tip');
        tip.hidden = false;
        var w = tip.offsetWidth, h = tip.offsetHeight;
        var left = Math.min(Math.max(6, x + 12), window.innerWidth - w - 6);
        var top = y - h - 12; if (top < 6) top = y + 16;
        tip.style.left = left + 'px'; tip.style.top = top + 'px';
    }
    function onPointer(e) {
        var t = e.target && e.target.closest ? e.target.closest('[data-tip]') : null;
        if (t) showTip(t, e.clientX, e.clientY); else tip.hidden = true;
    }
    document.addEventListener('pointermove', onPointer);
    document.addEventListener('pointerdown', onPointer);
    window.addEventListener('scroll', function () { tip.hidden = true; }, { passive: true });

    // ---------- charts ----------
    function niceStep(x) {
        var exp = Math.floor(Math.log(x) / Math.LN10), f = x / Math.pow(10, exp);
        return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * Math.pow(10, exp);
    }
    function yScale(max, money) {
        if (!(max > 0)) max = 1;
        if (!money && max <= 4) { var t = []; for (var i = 0; i <= Math.ceil(max); i++) t.push(i); return t; }
        var step = niceStep(max / 4); if (!money && step < 1) step = 1;
        var ticks = [], v = 0; while (v < max + step * 0.0001 || ticks.length < 2) { ticks.push(+v.toFixed(4)); v += step; if (ticks.length > 8) break; }
        return ticks;
    }
    function keyLabel(k, group, full) {
        var p = parts(k); if (!p) return '';
        if (group === 'month') return MONTHS[p.m - 1] + ' ' + (full ? p.y : String(p.y).slice(2));
        var s = p.d + ' ' + MONTHS[p.m - 1];
        if (full) s += ' ' + p.y;
        return (group === 'week' && full ? 'Week of ' : '') + s;
    }
    function emptyChart(el, msg) { el.innerHTML = '<div class="nodata">' + esc(msg) + '</div>'; }

    function trendChart(el, s, group, opts) {
        opts = opts || {};
        if (!el) return;
        if (!s || !s.labels || !s.labels.length || !toNum(s.total)) { emptyChart(el, opts.empty || 'No data found for the selected period.'); return; }
        var money = !!opts.money, color = opts.color || '#57091c';
        var W = Math.max(240, el.clientWidth || 300), H = 210, L = money ? 50 : 34, R = 8, T = 10, B = 26;
        var pw = W - L - R, ph = H - T - B, n = s.labels.length;
        var vals = s.values.map(toNum), max = Math.max.apply(null, vals);
        var ticks = yScale(max, money), top = ticks[ticks.length - 1] || 1;
        var out = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + esc(opts.title || 'Trend chart') + '">';
        ticks.forEach(function (t) {
            var y = T + ph - (t / top) * ph;
            out += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y + '" y2="' + y + '" stroke="#efe3e6"/>' +
                   '<text x="' + (L - 6) + '" y="' + (y + 3.5) + '" font-size="10" text-anchor="end">' + esc(money ? rsShort(t) : t) + '</text>';
        });
        var slot = pw / n;
        function tipText(i) { return keyLabel(s.labels[i], group, true) + ': ' + (money ? rs(vals[i]) : num(vals[i])); }
        if (n <= 45) {
            var bw = Math.max(2, Math.min(30, slot * 0.68));
            vals.forEach(function (v, i) {
                var h = (v / top) * ph, x = L + slot * i + (slot - bw) / 2;
                if (v > 0) out += '<rect x="' + x.toFixed(1) + '" y="' + (T + ph - h).toFixed(1) + '" width="' + bw.toFixed(1) + '" height="' + Math.max(1, h).toFixed(1) + '" rx="2" fill="' + color + '"/>';
            });
        } else {
            var pts = vals.map(function (v, i) { return [L + slot * i + slot / 2, T + ph - (v / top) * ph]; });
            var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join(' ');
            out += '<path d="' + d + ' L' + pts[n - 1][0].toFixed(1) + ' ' + (T + ph) + ' L' + pts[0][0].toFixed(1) + ' ' + (T + ph) + ' Z" fill="' + color + '" opacity=".12"/>' +
                   '<path d="' + d + '" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round"/>';
        }
        // full-height transparent hit areas: easy to hover / tap, and they carry the tooltip
        for (var i = 0; i < n; i++) out += '<rect x="' + (L + slot * i).toFixed(1) + '" y="' + T + '" width="' + slot.toFixed(1) + '" height="' + ph + '" fill="transparent" data-tip="' + esc(tipText(i)) + '"/>';
        var step = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(pw / 62))));
        for (var j = 0; j < n; j += step) {
            out += '<text x="' + (L + slot * j + slot / 2).toFixed(1) + '" y="' + (H - 8) + '" font-size="10" text-anchor="middle">' + esc(keyLabel(s.labels[j], group, false)) + '</text>';
        }
        el.innerHTML = out + '</svg>';
    }

    function colorFor(label, i) { return STATUS_COLOR[label] || COLORS[i % COLORS.length]; }
    function donutChart(el, items, opts) {
        opts = opts || {};
        if (!el) return;
        var money = !!opts.money;
        var data = (items || []).filter(function (x) { return toNum(x.value) > 0; });
        var total = data.reduce(function (a, x) { return a + toNum(x.value); }, 0);
        if (!data.length) { emptyChart(el, opts.empty || 'No data found for the selected period.'); return; }
        var r = 55, C = 2 * Math.PI * r, off = 0;
        var svg = '<svg viewBox="0 0 150 150" role="img" aria-label="' + esc(opts.title || 'Distribution') + '"><g transform="rotate(-90 75 75)">';
        var legend = '';
        data.forEach(function (x, i) {
            var v = toNum(x.value), len = (v / total) * C, col = opts.colors === false ? COLORS[i % COLORS.length] : colorFor(x.label, i);
            var pct = (v / total * 100).toFixed(v / total * 100 < 10 ? 1 : 0).replace(/\.0$/, '');
            var t = x.label + ': ' + (money ? rs(v) : num(v)) + (x.count != null ? ' (' + num(x.count) + ' receipts)' : '') + ' - ' + pct + '%';
            svg += '<circle cx="75" cy="75" r="' + r + '" fill="none" stroke="' + col + '" stroke-width="26" stroke-dasharray="' + len.toFixed(2) + ' ' + (C - len).toFixed(2) + '" stroke-dashoffset="' + (-off).toFixed(2) + '" data-tip="' + esc(t) + '"/>';
            off += len;
            legend += '<div data-tip="' + esc(t) + '"><i style="background:' + col + '"></i><span>' + esc(x.label) + '</span><b>' + esc(money ? rs(v) : num(v)) + '</b></div>';
        });
        svg += '</g><text x="75" y="72" text-anchor="middle" font-size="10" fill="#777">Total</text><text x="75" y="88" text-anchor="middle" font-size="' + (money ? 11 : 15) + '" font-weight="700" style="fill:#2b1016">' + esc(money ? rsShort(total) : num(total)) + '</text></svg>';
        el.innerHTML = '<div class="donut">' + svg + '<div class="legend">' + legend + '</div></div>';
    }

    function hBars(el, items, opts) {
        opts = opts || {};
        if (!el) return;
        var data = (items || []).filter(function (x) { return toNum(x.value) > 0; });
        if (!data.length) { emptyChart(el, opts.empty || 'No data found for the selected period.'); return; }
        var money = !!opts.money, max = Math.max.apply(null, data.map(function (x) { return toNum(x.value); }));
        el.innerHTML = '<div class="hbars">' + data.map(function (x) {
            var v = toNum(x.value), t = x.label + ': ' + (money ? rs(v) : num(v));
            return '<div class="hb" data-tip="' + esc(t) + '"><span class="lb">' + esc(x.label) + '</span><span class="bar"><i style="width:' + Math.max(1, v / max * 100).toFixed(1) + '%"></i></span><span class="vl">' + esc(money ? rs(v) : num(v)) + '</span></div>';
        }).join('') + '</div>';
    }

    // ---------- overview (KPI, today, recent) ----------
    var KPIS = [
        ['Total Students', 'total_students', 'n', 'admissions', '', '', 'Registered accounts'],
        ['Total Admissions', 'total_admissions', 'n', 'admissions', '', '', 'Forms submitted'],
        ['Pending Admissions', 'pending_admissions', 'n', 'admissions', '?status=Pending', 'warn', 'Awaiting review'],
        ['Approved Admissions', 'approved_admissions', 'n', 'admissions', '?status=Approved', 'ok', ''],
        ['Total Courses', 'total_courses', 'n', 'courses', '', '', ''],
        ['Active Courses', 'active_courses', 'n', 'courses', '', 'ok', 'Shown on website'],
        ['Total Certificates', 'total_certificates', 'n', 'certificates', '', '', ''],
        ['Active Certificates', 'active_certificates', 'n', 'certificates', '?status=Active', 'ok', ''],
        ['Revoked Certificates', 'revoked_certificates', 'n', 'certificates', '?status=Revoked', 'bad', ''],
        ['Total Enquiries', 'total_enquiries', 'n', 'enquiries', '', '', ''],
        ['Pending Enquiries', 'pending_enquiries', 'n', 'enquiries', '?status=New', 'warn', 'Status: New'],
        ["Today's Collection", 'todays_collection', 'm', 'receipts', '', 'gold', 'Today only'],
        ['Total Fee Collected', 'total_collected', 'm', 'receipts', '', 'gold', 'Cancelled receipts excluded'],
        ['Total Outstanding', 'total_outstanding', 'm', 'receipts', '', 'bad', 'Latest balance per student']
    ];
    function renderKpis(k) {
        $('kpis').innerHTML = KPIS.map(function (d) {
            var href = link(d[3], d[4]), val = d[2] === 'm' ? rs(k[d[1]]) : num(k[d[1]]);
            var inner = '<small>' + esc(d[0]) + '</small><span class="v">' + esc(val) + '</span>' + (d[6] ? '<span class="n">' + esc(d[6]) + '</span>' : '');
            return href ? '<a class="kpi ' + d[5] + '" href="' + esc(href) + '">' + inner + '</a>' : '<div class="kpi ' + d[5] + '">' + inner + '</div>';
        }).join('');
    }
    function renderToday(t) {
        var items = [
            ["Today's New Admissions", num(t.admissions), link('admissions')],
            ["Today's Approved Admissions", num(t.approved), link('admissions', '?status=Approved')],
            ["Today's Enquiries", num(t.enquiries), link('enquiries')],
            ["Today's Certificates Issued", num(t.certificates), link('certificates')],
            ["Today's Receipts", num(t.receipts), link('receipts')],
            ["Today's Collection", rs(t.collection), link('receipts')],
            ["Due From Today's Payers", rs(t.outstanding), link('receipts')]
        ];
        $('todays').innerHTML = items.map(function (x) {
            var inner = '<small>' + esc(x[0]) + '</small><span class="v">' + esc(x[1]) + '</span>';
            return x[2] ? '<a class="tcard" href="' + esc(x[2]) + '">' + inner + '</a>' : '<div class="tcard">' + inner + '</div>';
        }).join('');
    }
    function table(cols, rows, empty) {
        if (!rows || !rows.length) return '<div class="nodata">' + esc(empty) + '</div>';
        return '<div class="card"><table><thead><tr>' + cols.map(function (c) { return '<th' + (c.num ? ' class="num"' : '') + '>' + esc(c.h) + '</th>'; }).join('') + '</tr></thead><tbody>' +
            rows.map(function (r) { return '<tr>' + cols.map(function (c) { return '<td' + (c.num ? ' class="num"' : '') + '>' + c.f(r) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div>';
    }
    function renderRecent(rc) {
        $('rAdm').innerHTML = table([
            { h: 'Student', f: function (r) { return esc(r.full_name); } },
            { h: 'Enrollment No.', f: function (r) { return r.enrollment_no ? esc(r.enrollment_no) : '<span style="color:#999">Not assigned</span>'; } },
            { h: 'Course', f: function (r) { return esc(r.course); } },
            { h: 'Status', f: function (r) { return pill(r.status); } },
            { h: 'Admission Date', f: function (r) { return esc(fdate(r.submitted_at)); } },
            { h: 'Action', f: function (r) { return btn(link('admissions', '?view=' + encodeURIComponent(r.student_id)), 'View'); } }
        ], rc.admissions, 'No admissions found yet.');
        $('rEnq').innerHTML = table([
            { h: 'Name', f: function (r) { return esc(r.name); } },
            { h: 'Phone', f: function (r) { return esc(r.phone); } },
            { h: 'Course / Interest', f: function (r) { return r.course ? esc(r.course) : '<span style="color:#999">Not specified</span>'; } },
            { h: 'Status', f: function (r) { return pill(r.status); } },
            { h: 'Date', f: function (r) { return esc(fdate(r.created_at)); } },
            { h: 'Action', f: function (r) { return btn(link('enquiries', '?view=' + encodeURIComponent(r.id)), 'View'); } }
        ], rc.enquiries, 'No enquiries found yet.');
        $('rCer').innerHTML = table([
            { h: 'Student', f: function (r) { return esc(r.student_name); } },
            { h: 'Certificate No.', f: function (r) { return esc(r.certificate_no); } },
            { h: 'Course / Program', f: function (r) { return esc(r.program); } },
            { h: 'Issue Date', f: function (r) { return esc(fdate(r.issued_on)); } },
            { h: 'Status', f: function (r) { return pill(r.status); } },
            { h: 'Action', f: function (r) { return btn(link('certificates', '?view=' + encodeURIComponent(r.id)), 'View'); } }
        ], rc.certificates, 'No certificates issued yet.');
        $('rRec').innerHTML = table([
            { h: 'Receipt No.', f: function (r) { return esc(r.receipt_no); } },
            { h: 'Student', f: function (r) { return esc(r.student_name); } },
            { h: 'Amount', num: true, f: function (r) { return esc(rs(r.amount_paid)); } },
            { h: 'Payment Mode', f: function (r) { return esc(r.payment_mode); } },
            { h: 'Date', f: function (r) { return esc(fdate(r.payment_date)); } },
            { h: 'Status', f: function (r) { return pill(r.status); } },
            { h: 'Action', f: function (r) { return btn(cfg.pages.receipts ? '../receipt.php?r=' + encodeURIComponent(r.receipt_no) : null, 'View', true); } }
        ], rc.receipts, 'No fee receipts found yet.');
    }
    function loadOverview() {
        ['kpis', 'todays', 'rAdm', 'rEnq', 'rCer', 'rRec'].forEach(function (id) { $(id).innerHTML = loadingHtml(); });
        return api({ section: 'overview' }).then(function (d) {
            state.overview = d;
            renderKpis(d.kpi); renderToday(d.today_overview); renderRecent(d.recent);
            var now = new Date();
            $('asOf').textContent = 'Live data \u00b7 Server date ' + fdate(d.today) + ' \u00b7 Updated ' + now.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
            $('todayTag').textContent = 'Today \u00b7 ' + fdate(d.today);
        }).catch(function (e) {
            if (e && e.message === 'auth') return;
            ['kpis', 'todays', 'rAdm', 'rEnq', 'rCer', 'rRec'].forEach(function (id) { $(id).innerHTML = errHtml('overview'); });
            $('asOf').textContent = 'Unable to refresh.';
        });
    }

    // ---------- analytics ----------
    function minis(list) {
        return '<div class="minis">' + list.map(function (m) {
            return '<div class="mini"><small>' + esc(m[0]) + (m[2] ? ' <span class="tag ' + m[2] + '">' + (m[2] === 'life' ? 'All time' : m[2] === 'today' ? 'Today' : 'Period') + '</span>' : '') + '</small><b>' + esc(m[1]) + '</b></div>';
        }).join('') + '</div>';
    }
    function head(title, tag) { return '<div class="ph"><h2>' + esc(title) + '</h2>' + (tag ? '<span class="tag ' + tag + '">' + (tag === 'per' ? 'Selected period' : tag === 'life' ? 'All time' : 'Period + all-time figures') + '</span>' : '') + '</div>'; }
    function chartBox(id, title) { return '<h3>' + esc(title) + '</h3><div class="chart" id="' + id + '"></div>'; }

    function renderAnalytics(a) {
        var g = a.group, gn = GROUP_NAME[g] || 'Daily', per = 'in the selected period';

        var ad = a.admissions;
        $('pAdm').innerHTML = head('Admission Analytics', 'per') +
            minis([['Total', num(ad.total)], ['Pending', num(ad.pending)], ['Approved', num(ad.approved)], ['Rejected', num(ad.rejected)]]) +
            chartBox('cAdmT', 'Admissions over time (' + gn + ')') + chartBox('cAdmS', 'Status distribution') + chartBox('cAdmC', 'Course-wise admissions');
        trendChart($('cAdmT'), ad.trend, g, { empty: 'No admissions found for the selected period.', title: 'Admissions over time' });
        donutChart($('cAdmS'), ad.status, { empty: 'No admissions found for the selected period.', title: 'Admission status' });
        hBars($('cAdmC'), ad.by_course, { empty: 'No admissions found for the selected period.' });

        var eq = a.enquiries;
        $('pEnq').innerHTML = head('Enquiry Analytics', 'per') +
            minis([['Total', num(eq.total)]].concat(eq.statuses.map(function (s) { return [s.label, num(s.value)]; }))) +
            chartBox('cEnqT', 'Enquiries over time (' + gn + ')') + chartBox('cEnqS', 'Status distribution') + chartBox('cEnqC', 'Course-wise enquiries');
        trendChart($('cEnqT'), eq.trend, g, { empty: 'No enquiries found for the selected period.', color: '#2563eb', title: 'Enquiries over time' });
        donutChart($('cEnqS'), eq.statuses, { empty: 'No enquiries found for the selected period.', title: 'Enquiry status' });
        hBars($('cEnqC'), eq.by_course, { empty: 'No enquiries found for the selected period.' });

        var ce = a.certificates;
        $('pCer').innerHTML = head('Certificate Analytics', 'mix') +
            minis([['Total', num(ce.total), 'life'], ['Active', num(ce.active), 'life'], ['Revoked', num(ce.revoked), 'life'], ['Issued', num(ce.issued_period), 'per']]) +
            chartBox('cCerT', 'Certificates issued (' + gn + ')') + chartBox('cCerP', 'Course / program-wise certificates') + chartBox('cCerS', 'Active vs revoked (all time)');
        trendChart($('cCerT'), ce.trend, g, { empty: 'No certificates issued for the selected period.', color: '#16a34a', title: 'Certificates issued' });
        hBars($('cCerP'), ce.by_program, { empty: 'No certificates issued for the selected period.' });
        donutChart($('cCerS'), ce.status, { empty: 'No certificates found.', title: 'Active vs revoked' });

        var f = a.fees;
        $('pFee').innerHTML = head('Fee / Revenue Analytics', 'mix') +
            minis([["Today's collection", rs(f.today), 'today'], ['Period collection', rs(f.period), 'per'], ['Total collection', rs(f.total), 'life'], ['Outstanding now', rs(f.outstanding), 'life'],
                   ['Receipts', num(f.receipts_period), 'per'], ['Cancelled', num(f.cancelled_period), 'per']]) +
            chartBox('cFeeT', 'Collection over time (' + gn + ')') + chartBox('cFeeM', 'Payment mode distribution') +
            chartBox('cFeeC', 'Course-wise collection') + chartBox('cFeeD', 'Paid vs due (all time)') +
            '<p class="note">Cancelled receipts are never counted as collected. Outstanding = balance left on each student\'s latest active receipt.</p>';
        trendChart($('cFeeT'), f.trend, g, { money: true, empty: 'No collection found for the selected period.', color: '#d9a441', title: 'Collection over time' });
        donutChart($('cFeeM'), f.modes, { money: true, colors: false, empty: 'No payments found for the selected period.', title: 'Payment modes' });
        hBars($('cFeeC'), f.by_course, { money: true, empty: 'No collection found for the selected period.' });
        donutChart($('cFeeD'), f.paid_vs_due, { money: true, colors: false, empty: 'No fee data found.', title: 'Paid vs due' });

        var c = a.courses, rows = c.table.slice();
        var colsHead = '<tr><th>Course</th><th>Status</th><th class="num">Admissions</th><th class="num">Enquiries</th><th class="num">Certificates</th><th class="num">Revenue</th></tr>';
        var body = rows.map(function (r) {
            return '<tr><td>' + esc(r.title) + '</td><td>' + pill(r.active ? 'Active' : 'Inactive') + '</td><td class="num">' + num(r.admissions) + '</td><td class="num">' + num(r.enquiries) + '</td><td class="num">' + num(r.certificates) + '</td><td class="num">' + esc(rs(r.revenue)) + '</td></tr>';
        }).join('');
        if (c.other) body += '<tr><td><i>Other / not matching a listed course</i></td><td>-</td><td class="num">' + num(c.other.admissions) + '</td><td class="num">' + num(c.other.enquiries) + '</td><td class="num">' + num(c.other.certificates) + '</td><td class="num">' + esc(rs(c.other.revenue)) + '</td></tr>';
        $('pCrs').innerHTML = head('Course Analytics', 'mix') +
            minis([['Total courses', num(c.total), 'life'], ['Active', num(c.active), 'life'], ['Inactive', num(c.inactive), 'life']]) +
            '<h3>Course-wise performance (selected period)</h3>' +
            (rows.length ? '<div class="card"><table><thead>' + colsHead + '</thead><tbody>' + body + '</tbody></table></div>' : '<div class="nodata">No courses found.</div>') +
            '<p class="note">Counts are matched by the course name saved on each admission, enquiry, certificate and receipt. Records whose course name does not match a listed course appear in the "Other" row.</p>';

        var s = a.students;
        $('pStu').innerHTML = head('Student Analytics', 'mix') +
            minis([['Total students', num(s.total), 'life'], ['New students', num(s.new_period), 'per'], ['Enrolled (approved)', num(s.enrolled), 'life']]) +
            chartBox('cStuT', 'Student registrations (' + gn + ')') + chartBox('cStuC', 'Course-wise students (all time)') +
            '<p class="note">Student accounts have no active/inactive status, so "Enrolled" counts students with an approved admission. Course-wise students counts students who submitted an admission form for that course.</p>';
        trendChart($('cStuT'), s.trend, g, { empty: 'No new students found for the selected period.', color: '#7c3aed', title: 'Student registrations' });
        hBars($('cStuC'), s.by_course, { empty: 'No admission forms submitted yet.' });
    }

    function periodLine(a) {
        var r = a.range, txt = r.start === r.end ? fdate(r.start) : fdate(r.start) + ' \u2013 ' + fdate(r.end) + ' (' + r.days + ' days)';
        return r.label + ': ' + txt;
    }
    function showFErr(msg) { var b = $('fErr'); b.hidden = !msg; b.textContent = msg || ''; }

    function currentParams() {
        var p = { section: 'analytics', range: $('fRange').value, group: $('fGroup').value };
        if (p.range === 'custom') { p.from = $('fFrom').value; p.to = $('fTo').value; }
        return p;
    }
    function validCustom() {
        var f = $('fFrom').value, t = $('fTo').value;
        if (!f || !t) return 'Please choose both a start date and an end date.';
        if (f > t) return 'Start date cannot be after the end date.';
        return '';
    }
    function loadAnalytics() {
        var p = currentParams();
        if (p.range === 'custom') { var v = validCustom(); if (v) { showFErr(v); return Promise.resolve(); } }
        showFErr('');
        var id = ++state.reqId;
        ['pAdm', 'pEnq', 'pCer', 'pFee', 'pCrs', 'pStu'].forEach(function (k) { $(k).innerHTML = loadingHtml(); });
        return api(p).then(function (a) {
            if (id !== state.reqId) return;   // a newer request superseded this one
            state.an = a;
            $('fGroup').value = a.group;
            $('periodText').textContent = periodLine(a) + (a.group !== p.group ? ' \u00b7 grouped ' + (GROUP_NAME[a.group] || '').toLowerCase() + ' for readability' : '');
            renderAnalytics(a);
        }).catch(function (e) {
            if (id !== state.reqId || (e && e.message === 'auth')) return;
            if (e && e.userMsg) { showFErr(e.userMsg); if (state.an) { renderAnalytics(state.an); return; } }
            ['pAdm', 'pEnq', 'pCer', 'pFee', 'pCrs', 'pStu'].forEach(function (k) { $(k).innerHTML = errHtml('analytics'); });
        });
    }

    // ---------- wiring ----------
    $('fRange').addEventListener('change', function () {
        var custom = this.value === 'custom';
        $('custBox').hidden = !custom;
        if (!custom) loadAnalytics(); else showFErr('');
    });
    $('fGroup').addEventListener('change', loadAnalytics);
    $('fApply').addEventListener('click', loadAnalytics);
    $('refreshAll').addEventListener('click', function () { loadOverview(); loadAnalytics(); });
    $('dash').addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-retry]') : null;
        if (!b) return;
        if (b.getAttribute('data-retry') === 'overview') loadOverview(); else loadAnalytics();
    });
    var lastW = 0, rt = null;
    window.addEventListener('resize', function () {
        clearTimeout(rt);
        rt = setTimeout(function () {
            var w = $('dash').clientWidth;
            if (w !== lastW && state.an) { lastW = w; renderAnalytics(state.an); }
        }, 150);
    });

    lastW = $('dash').clientWidth;
    loadOverview();
    loadAnalytics();
})();
