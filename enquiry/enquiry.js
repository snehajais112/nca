(function () {
    var SUBMIT_URL = 'enquiry/submit.php';

    var overlay = document.getElementById('enquiryModal');
    if (!overlay) return;

    var form      = document.getElementById('enquiryForm');
    var msgBox    = document.getElementById('enquiryMsg');
    var courseSel = document.getElementById('enqCourse');
    var sourceInp = document.getElementById('enqSource');

    function showMsg(box, text, ok) {
        box.textContent = text;
        box.className = 'enq-msg show ' + (ok ? 'ok' : 'err');
    }

    function openModal(course, source) {
        form.reset();
        msgBox.className = 'enq-msg';
        sourceInp.value = source || 'Website';
        if (course) {
            var found = false;
            for (var i = 0; i < courseSel.options.length; i++) {
                if (courseSel.options[i].value.toLowerCase() === course.toLowerCase()) {
                    courseSel.selectedIndex = i; found = true; break;
                }
            }
            if (!found) {
                var opt = new Option(course, course, true, true);
                courseSel.add(opt);
            }
        }
        overlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setTimeout(function () { document.getElementById('enqName').focus(); }, 50);
    }

    function closeModal() {
        overlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Any element with data-enquire opens the modal
    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-enquire], .course-apply-btn');
        if (!el) return;
        e.preventDefault();

        var course = el.getAttribute('data-course') || '';
        var source = el.getAttribute('data-source') || '';

        if (el.classList.contains('course-apply-btn')) {
            var box = el.closest('.course-box');
            var h3 = box ? box.querySelector('h3') : null;
            if (h3) course = h3.textContent.trim();
            source = source || 'Course - Enroll Now';
        }
        openModal(course, source);
    });

    overlay.addEventListener('click', function (e) {
        if (e.target === overlay || e.target.classList.contains('enq-close')) closeModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeModal();
    });

    function send(formEl, box, btn, onSuccess) {
        var label = btn.innerHTML;
        btn.disabled = true;
        btn.textContent = 'Submitting...';

        fetch(SUBMIT_URL, { method: 'POST', body: new FormData(formEl) })
            .then(function (r) {
                return r.text().then(function (t) {
                    var data;
                    try { data = JSON.parse(t); }
                    catch (err) {
                        console.error('Server response (not JSON), status ' + r.status + ':', t);
                        data = { success: false, message: 'Server error (HTTP ' + r.status + '). Check submit.php / database config.' };
                    }
                    return data;
                });
            })
            .then(function (data) {
                showMsg(box, data.message || 'Something went wrong.', !!data.success);
                if (data.success) { formEl.reset(); if (onSuccess) onSuccess(); }
            })
            .catch(function (err) {
                console.error('Fetch failed:', err);
                showMsg(box, 'Could not reach submit.php. Open the site via http://localhost/... and check the file path.', false);
            })
            .then(function () { btn.disabled = false; btn.innerHTML = label; });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        send(form, msgBox, form.querySelector('.enq-submit'), function () {
            setTimeout(closeModal, 2500);
        });
    });

    // Internship form on the page also saves into the same database
    var intForm = document.getElementById('internshipForm');
    if (intForm) {
        var intMsg = document.getElementById('internshipMsg');
        intForm.addEventListener('submit', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            send(intForm, intMsg, intForm.querySelector('.internship-submit'));
        }, true);
    }
})();
