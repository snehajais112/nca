/* Certificate renderer: draws the certificate on a <canvas> (same design as the NCA PDF template),
   then lets the student download it as PDF / image or print it. Needs qr.js and pdf-lib.min.js. */
(function () {
    'use strict';
    var d = window.CERT_DATA;
    var canvas = document.getElementById('certCanvas');
    if (!d || !canvas || !canvas.getContext) return;

    var LAND = d.layout === 'landscape';            // Course Completion = landscape blue & gold design
    var W = LAND ? 1536 : 1414, H = LAND ? 1024 : 2000, SCALE = 2;   // template size (px) and render quality
    var TEAL = '#12657B', INK = '#111111', GREY = '#4b5563';
    var SANS = 'Helvetica, Arial, "Liberation Sans", "Noto Sans", "Nirmala UI", sans-serif';
    var SERIF = '"Times New Roman", Times, "Liberation Serif", "Noto Serif", "Nirmala UI", serif';
    var ctx = canvas.getContext('2d');
    var statusEl = document.getElementById('certStatus');

    canvas.width = W * SCALE;
    canvas.height = H * SCALE;

    function setFont(style, size, fam) { ctx.font = style + ' ' + size + 'px ' + fam; }
    function width(t) { return ctx.measureText(t).width; }

    // Text centred on cx, optional letter spacing, auto-shrinks to maxW
    function centered(text, cx, base, size, style, fam, color, spacing, maxW) {
        spacing = spacing || 0;
        var s = size, total, chars = Array.from(text);
        for (;;) {
            setFont(style, s, fam);
            if (spacing) {                      // tracked (letter-spaced) text: measure per character
                total = 0;
                chars.forEach(function (c) { total += width(c); });
                total += spacing * (chars.length - 1);
            } else {                            // normal text: measure whole string (keeps Hindi etc. shaped correctly)
                total = width(text);
            }
            if (!maxW || total <= maxW || s <= 20) break;
            s -= 2;
        }
        ctx.fillStyle = color;
        if (!spacing) {
            ctx.textAlign = 'center';
            ctx.fillText(text, cx, base);
            ctx.textAlign = 'left';
            return;
        }
        ctx.textAlign = 'left';
        var x = cx - total / 2;
        chars.forEach(function (c) { ctx.fillText(c, x, base); x += width(c) + spacing; });
    }

    // Paragraph made of normal + bold runs, wrapped and centred
    function paragraph(runs, cx, firstBase, size, lineH, maxW) {
        var tokens = [], prevTrailing = false;
        runs.forEach(function (r, i) {
            var lead = /^\s/.test(r.t), trail = /\s$/.test(r.t);
            r.t.split(/\s+/).filter(Boolean).forEach(function (w, j) {
                tokens.push({ w: w, b: r.b, gap: tokens.length > 0 && (j > 0 || lead || prevTrailing) });
            });
            prevTrailing = trail;
        });
        var lines = [], sz = size;
        for (;;) {
            lines = []; var cur = [], curW = 0;
            var spaceW = (setFont('', sz, SANS), width(' '));
            tokens.forEach(function (t) {
                setFont(t.b ? 'bold' : '', sz, SANS);
                var w = width(t.w), add = w + (cur.length && t.gap ? spaceW : 0);
                if (cur.length && curW + add > maxW) { lines.push({ t: cur, w: curW }); cur = []; curW = 0; add = w; }
                cur.push({ w: t.w, b: t.b, tw: w, gap: cur.length > 0 && t.gap });
                curW += add;
            });
            if (cur.length) lines.push({ t: cur, w: curW });
            if (lines.length <= 3 || sz <= 22) break;
            sz -= 2;
        }
        var lh = lineH * sz / size;
        var start = firstBase + (lines.length === 2 ? 14 : (lines.length === 1 ? 28 : 0));
        var spaceW2 = (setFont('', sz, SANS), width(' '));
        ctx.fillStyle = INK;
        ctx.textAlign = 'left';
        lines.forEach(function (ln, i) {
            var x = cx - ln.w / 2, y = start + i * lh;
            ln.t.forEach(function (t) {
                if (t.gap) x += spaceW2;
                setFont(t.b ? 'bold' : '', sz, SANS);
                ctx.fillText(t.w, x, y);
                x += t.tw;
            });
        });
    }

    function drawQR(x, y, size) {
        if (!window.NCAQR) return false;
        var qr = window.NCAQR(d.verifyUrl), n = qr.getModuleCount(), cell = size / n;
        ctx.fillStyle = '#000';
        for (var r = 0; r < n; r++) {
            var c = 0;
            while (c < n) {
                if (qr.isDark(r, c)) {
                    var s = c;
                    while (c < n && qr.isDark(r, c)) c++;
                    ctx.fillRect(x + s * cell, y + r * cell, (c - s) * cell + 0.6, cell + 0.6);
                } else c++;
            }
        }
        return true;
    }

    function paint(bg) {
        if (LAND) return paintLand(bg);
        ctx.setTransform(SCALE, 0, 0, SCALE, 0, 0);
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, W, H);
        ctx.drawImage(bg, 0, 0, W, H);
        ctx.textBaseline = 'alphabetic';

        // "OF INTERNSHIP" line under the big CERTIFICATE title
        centered(d.typeLine, 685, 678, 52, '', SANS, INK, 7, 560);

        // Student name
        centered(d.name, 685, 985, 92, 'italic bold', SERIF, TEAL, 0, 1020);
        ctx.fillStyle = TEAL;
        ctx.fillRect(685 - 360, 1022, 720, 3);

        // Sentence
        paragraph([
            { t: 'We are happy to certify that ', b: false },
            { t: d.name, b: true },
            { t: ' ' + d.verbText + ' ', b: false },
            { t: '\u201C' + d.program + '\u201D', b: true },
            { t: ' from ', b: false },
            { t: d.startDate, b: true },
            { t: ' to ', b: false },
            { t: d.endDate, b: true },
            { t: '.', b: false }
        ], 707, 1112, 30, 56, 1060);

        // Values next to the printed labels
        ctx.textAlign = 'left';
        ctx.fillStyle = INK;
        setFont('bold', 38, SANS);
        ctx.fillText(d.certNo, 784, 1329);
        ctx.fillText(d.enrollId, 650, 1398);

        setFont('bold', 30, SANS);
        ctx.fillStyle = GREY;
        var lab1 = 'Issue Date : ', lab2 = 'Verification ID : ';
        ctx.fillText(lab1, 341, 1452);
        ctx.fillText(lab2, 341, 1496);
        var w1 = width(lab1), w2 = width(lab2);
        setFont('', 30, SANS);
        ctx.fillStyle = INK;
        ctx.fillText(d.issueDate, 341 + w1, 1452);
        ctx.fillText(d.verifyId, 341 + w2, 1496);

        // QR code (opens the verification page)
        if (!drawQR(610, 1608, 172)) {
            setFont('', 22, SANS); ctx.fillStyle = GREY;
            centered('Verify: ' + d.verifyId, 695, 1690, 22, '', SANS, GREY, 0, 300);
        }
    }

    // ---------- Landscape design: Course Completion (blue & gold) ----------
    function paintLand(bg) {
        var NAVY = '#0f2a5c', NAME = '#1c2f78', LGREY = '#3f4a63';
        var PSANS = 'Poppins, ' + SANS;
        var SCRIPT = '"Great Vibes", "Brush Script MT", "Segoe Script", "Lucida Handwriting", cursive';
        ctx.setTransform(SCALE, 0, 0, SCALE, 0, 0);
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, W, H);
        ctx.drawImage(bg, 0, 0, W, H);
        ctx.textBaseline = 'alphabetic';

        // Student name (script) sitting on the gold line
        centered(d.name, 768, 392, 88, '', SCRIPT, NAME, 0, 780);

        // Course name
        centered(d.program, 768, 518, 38, 'bold', PSANS, NAVY, 0, 800);

        // Duration / issue date / certificate no. next to the printed labels
        function val(text, x, maxW) {
            var s = 19;
            for (;;) { setFont('', s, PSANS); if (width(text) <= maxW || s <= 12) break; s -= 1; }
            ctx.textAlign = 'left'; ctx.fillStyle = LGREY;
            ctx.fillText(text, x, 729);
        }
        val(': ' + (d.duration || '-'), 419, 180);
        val(': ' + d.issueDate, 714, 200);
        val(': ' + d.certNo, 1046, 330);

        // QR code + verification ID (bottom-left, free space)
        var qx = 96, qy = 690, qs = 138;
        if (drawQR(qx, qy, qs)) {
            centered('Scan to verify', qx + qs / 2, qy + qs + 22, 15, 'bold', PSANS, NAVY, 0, 170);
            centered(d.verifyId, qx + qs / 2, qy + qs + 42, 12, '', PSANS, LGREY, 0, 170);
            centered('Enrollment: ' + d.enrollId, qx + qs / 2, qy + qs + 60, 11, '', PSANS, LGREY, 0, 190);
        } else {
            centered('Verify: ' + d.verifyId, qx + qs / 2, qy + 70, 14, '', PSANS, LGREY, 0, 180);
        }
    }

    function setStatus(msg) { if (statusEl) { statusEl.textContent = msg || ''; statusEl.hidden = !msg; } }

    var bgImg = new Image();
    bgImg.onload = function () {
        paint(bgImg);
        canvas.classList.add('ready');
        var ld = document.getElementById('certLoading'); if (ld) ld.hidden = true;
        window.CERT_READY = true;
    };
    bgImg.onerror = function () { setStatus('Could not load the certificate design. Please refresh the page.'); };
    function start() { bgImg.src = canvas.getAttribute('data-bg'); }
    if (LAND && document.fonts && document.fonts.load) {
        var fl = Promise.all([document.fonts.load('88px "Great Vibes"', d.name), document.fonts.load('bold 38px Poppins', d.program), document.fonts.load('19px Poppins', d.certNo)]);
        Promise.race([fl, new Promise(function (r) { setTimeout(r, 2500); })]).then(start, start);
    } else { start(); }

    function fileBase() {
        return ('NCA-Certificate-' + d.name.replace(/[^A-Za-z0-9]+/g, '-') + '-' + d.certNo).replace(/-+/g, '-').replace(/-$/, '');
    }
    function saveBlob(blob, name) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = name;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
    }
    function jpegBytes() {
        var b64 = canvas.toDataURL('image/jpeg', 0.93).split(',')[1], bin = atob(b64), arr = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) arr[i] = bin.charCodeAt(i);
        return arr;
    }

    var btnPdf = document.getElementById('btnPdf'), btnImg = document.getElementById('btnImg'),
        btnPrint = document.getElementById('btnPrint'), btnCopy = document.getElementById('btnCopy');

    if (btnPdf) btnPdf.addEventListener('click', function () {
        if (!window.CERT_READY) return;
        if (!window.PDFLib) { setStatus('PDF library not loaded. Use "Download Image" or Print.'); return; }
        btnPdf.disabled = true;
        var doc, PW = LAND ? 841.89 : 595.28, PH = LAND ? 561.26 : 841.89;
        window.PDFLib.PDFDocument.create().then(function (pdf) {
            doc = pdf;
            doc.setTitle('Certificate - ' + d.name);
            doc.setAuthor('NCA IT Solution');
            doc.setSubject(d.certNo + ' | ' + d.verifyId);
            return doc.embedJpg(jpegBytes());
        }).then(function (img) {
            doc.addPage([PW, PH]).drawImage(img, { x: 0, y: 0, width: PW, height: PH });
            return doc.save();
        }).then(function (bytes) {
            saveBlob(new Blob([bytes], { type: 'application/pdf' }), fileBase() + '.pdf');
            setStatus('');
        }).catch(function () {
            setStatus('Could not create the PDF. Please try "Download Image" or Print.');
        }).then(function () { btnPdf.disabled = false; });
    });

    if (btnImg) btnImg.addEventListener('click', function () {
        if (!window.CERT_READY) return;
        canvas.toBlob(function (b) { if (b) saveBlob(b, fileBase() + '.png'); }, 'image/png');
    });

    if (btnPrint) btnPrint.addEventListener('click', function () { if (window.CERT_READY) window.print(); });

    if (btnCopy) btnCopy.addEventListener('click', function () {
        var url = d.verifyUrl, orig = btnCopy.textContent;
        function done() { btnCopy.textContent = 'Link copied \u2713'; setTimeout(function () { btnCopy.textContent = orig; }, 1800); }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(done, function () { window.prompt('Copy this link:', url); });
        } else { window.prompt('Copy this link:', url); }
    });
})();
