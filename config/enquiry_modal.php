<?php // Enquiry popup markup. $courses (list with 'title') aur h() zaroori hain. ?>
<div class="enq-overlay" id="enquiryModal" role="dialog" aria-modal="true" aria-labelledby="enqTitle">
    <div class="enq-box">
        <button type="button" class="enq-close" aria-label="Close">&times;</button>
        <h3 id="enqTitle">Enquire Now</h3>
        <p class="enq-sub">Fill in your details and our team will contact you shortly.</p>

        <form class="enq-form" id="enquiryForm" novalidate>
            <label for="enqName">Name *</label>
            <input id="enqName" name="name" type="text" placeholder="Enter your name" maxlength="100" required>

            <label for="enqPhone">Phone *</label>
            <input id="enqPhone" name="phone" type="tel" placeholder="Enter your phone number" maxlength="20" required>

            <label for="enqEmail">Email</label>
            <input id="enqEmail" name="email" type="email" placeholder="Enter your email (optional)" maxlength="150">

            <label for="enqCourse">Course *</label>
            <select id="enqCourse" name="course" required>
                <option value="">Select a course</option>
                <?php foreach ($courses as $course): ?>
                <option value="<?= h($course['title']) ?>"><?= h($course['title']) ?></option>
                <?php endforeach; ?>
                <option value="Other">Other</option>
            </select>

            <label for="enqMessage">Message</label>
            <textarea id="enqMessage" name="message" rows="3" maxlength="1500" placeholder="Any question? (optional)"></textarea>

            <input type="hidden" name="source" id="enqSource" value="Website">
            <input type="text" name="website" class="enq-hp" tabindex="-1" autocomplete="off" aria-hidden="true">

            <div class="enq-msg" id="enquiryMsg" role="status"></div>

            <button type="submit" class="enq-submit">Submit Enquiry</button>
        </form>
    </div>
</div>
