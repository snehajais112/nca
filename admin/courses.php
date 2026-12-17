<?php
session_start();
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';

// Login enquiries.php wale admin login se hi hota hai
if (!isset($_SESSION['admin_ok'])) {
    header('Location: enquiries.php');
    exit;
}
$csrf = $_SESSION['csrf'];

$LEVELS = ['Beginner', 'Intermediate', 'Advanced'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function img_src($path) {           // admin folder ke hisaab se image path
    $path = trim((string)$path);
    if ($path === '') return '';
    return preg_match('#^https?://#i', $path) ? $path : '../' . ltrim($path, '/');
}

function remove_local_image($path) {
    $path = (string)$path;
    if (strpos($path, 'uploads/courses/') === 0 && basename($path) !== '' && strpos($path, '..') === false) {
        $full = __DIR__ . '/../' . $path;
        if (is_file($full)) @unlink($full);
    }
}

function handle_upload($field, &$err) {
    if (empty($_FILES[$field]['name'])) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { $err = 'Image upload failed (error code ' . (int)$f['error'] . ').'; return null; }
    if ($f['size'] > 2 * 1024 * 1024) { $err = 'Image must be under 2 MB.'; return null; }
    $info = @getimagesize($f['tmp_name']);
    $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) { $err = 'Only JPG, PNG or WEBP images are allowed.'; return null; }
    $dir = __DIR__ . '/../uploads/courses';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) { $err = 'Could not create uploads folder.'; return null; }
    $name = bin2hex(random_bytes(8)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $err = 'Could not save uploaded image.'; return null; }
    return 'uploads/courses/' . $name;
}

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Invalid request token.');
    }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'toggle' && $id) {
        $st = $conn->prepare("UPDATE courses SET is_active = 1 - is_active WHERE id = ?");
        $st->bind_param('i', $id);
        $st->execute();
        $_SESSION['flash_courses'] = ['ok', 'Course visibility updated.'];
        header('Location: courses.php');
        exit;
    }

    if ($action === 'delete' && $id) {
        $st = $conn->prepare("SELECT image FROM courses WHERE id = ?");
        $st->bind_param('i', $id);
        $st->execute();
        $old = $st->get_result()->fetch_assoc();
        $st = $conn->prepare("DELETE FROM courses WHERE id = ?");
        $st->bind_param('i', $id);
        $st->execute();
        if ($old) remove_local_image($old['image']);
        $_SESSION['flash_courses'] = ['ok', 'Course deleted.'];
        header('Location: courses.php');
        exit;
    }

    if ($action === 'save') {
        $title    = trim($_POST['title'] ?? '');
        $duration = trim($_POST['duration'] ?? '');
        $level    = $_POST['level'] ?? 'Beginner';
        $imageUrl = trim($_POST['image_url'] ?? '');
        $order    = (int)($_POST['sort_order'] ?? 0);
        $ratingRaw = trim($_POST['rating'] ?? '');
        $rating   = $ratingRaw === '' ? null : round((float)$ratingRaw, 1);
        $reviewsRaw = trim($_POST['reviews'] ?? '');
        $reviews  = $reviewsRaw === '' ? null : max(0, (int)$reviewsRaw);
        $students = mb_substr(trim($_POST['students'] ?? ''), 0, 20);
        $priceRaw = trim($_POST['price'] ?? '');
        $price    = $priceRaw === '' ? null : max(0, (int)$priceRaw);
        $origRaw  = trim($_POST['original_price'] ?? '');
        $orig     = $origRaw === '' ? null : max(0, (int)$origRaw);
        $lecRaw   = trim($_POST['lectures'] ?? '');
        $lectures = $lecRaw === '' ? null : max(0, (int)$lecRaw);
        $about    = mb_substr(trim($_POST['about'] ?? ''), 0, 2000);
        $lines = function ($key) {          // ek line = ek point (max 20 points)
            $l = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($_POST[$key] ?? '')))));
            return implode("\n", array_slice(array_map(function ($t) { return mb_substr($t, 0, 200); }, $l), 0, 20));
        };
        $syllabus = $lines('syllabus');
        $benefits = $lines('benefits');
        $outcomes = $lines('outcomes');
        $active   = isset($_POST['is_active']) ? 1 : 0;
        // extra course-page sections (saved right after the main row, so the main query stays unchanged)
        $faqLines = array_slice(array_values(array_filter(array_map(function ($t) { return mb_substr(trim($t), 0, 700); }, preg_split('/\R/', (string)($_POST['faqs'] ?? ''))), function ($t) { return strpos($t, '|') !== false; })), 0, 15);
        $extra = ['projects' => $lines('projects'), 'careers' => $lines('careers'),
                  'duration_details' => mb_substr(trim((string)($_POST['duration_details'] ?? '')), 0, 1500), 'fees_details' => mb_substr(trim((string)($_POST['fees_details'] ?? '')), 0, 1500),
                  'faqs' => implode("\n", $faqLines)];
        $saveExtra = function ($cid) use ($conn, $extra) {
            $x = $conn->prepare("UPDATE courses SET projects=?, careers=?, duration_details=?, fees_details=?, faqs=? WHERE id=?");
            $x->bind_param('sssssi', $extra['projects'], $extra['careers'], $extra['duration_details'], $extra['fees_details'], $extra['faqs'], $cid);
            $x->execute();
        };

        // tags: comma separated, max 6
        $tagList = array_values(array_filter(array_map('trim', explode(',', (string)($_POST['tags'] ?? '')))));
        $tagList = array_slice(array_map(function ($t) { return mb_substr($t, 0, 30); }, $tagList), 0, 6);
        $tags = implode(',', $tagList);

        $errors = [];
        if ($title === '' || mb_strlen($title) > 120) $errors[] = 'Course title is required (max 120 characters).';
        if (mb_strlen($duration) > 60) $errors[] = 'Duration is too long.';
        if (!in_array($level, $LEVELS, true)) $level = 'Beginner';
        if ($imageUrl !== '' && (!preg_match('#^https?://#i', $imageUrl) || mb_strlen($imageUrl) > 255)) {
            $errors[] = 'Image URL must start with http:// or https:// (max 255 characters).';
        }

        if ($rating !== null && ($rating < 0 || $rating > 5)) $errors[] = 'Rating must be between 0 and 5.';
        if ($price !== null && $orig !== null && $orig > 0 && $price > $orig) $errors[] = 'Price cannot be more than the original price.';

        $existing = null;
        if ($id) {
            $st = $conn->prepare("SELECT * FROM courses WHERE id = ?");
            $st->bind_param('i', $id);
            $st->execute();
            $existing = $st->get_result()->fetch_assoc();
            if (!$existing) $errors[] = 'Course not found.';
        }

        $uploadErr = '';
        $uploaded = $errors ? null : handle_upload('image_file', $uploadErr);
        if ($uploadErr) $errors[] = $uploadErr;

        if ($errors) {
            $_SESSION['flash_courses'] = ['err', implode(' ', $errors)];
            header('Location: courses.php' . ($id ? '?edit=' . $id : ''));
            exit;
        }

        // final image: upload > url > existing
        $image = $existing['image'] ?? '';
        if ($uploaded !== null)      $image = $uploaded;
        elseif ($imageUrl !== '')    $image = $imageUrl;
        elseif (isset($_POST['remove_image'])) $image = '';

        if ($existing && $image !== $existing['image']) remove_local_image($existing['image']);

        if ($id) {
            $st = $conn->prepare("UPDATE courses SET title=?, image=?, duration=?, level=?, tags=?, rating=?, reviews=?, students=?, price=?, original_price=?, lectures=?, about=?, syllabus=?, benefits=?, outcomes=?, sort_order=?, is_active=? WHERE id=?");
            $st->bind_param('sssssdisiiissssiii', $title, $image, $duration, $level, $tags, $rating, $reviews, $students, $price, $orig, $lectures, $about, $syllabus, $benefits, $outcomes, $order, $active, $id);
            $st->execute();
            $saveExtra($id);
            $_SESSION['flash_courses'] = ['ok', 'Course updated.'];
        } else {
            if ($order <= 0) {
                $order = (int)$conn->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM courses")->fetch_row()[0];
            }
            $st = $conn->prepare("INSERT INTO courses (title, image, duration, level, tags, rating, reviews, students, price, original_price, lectures, about, syllabus, benefits, outcomes, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param('sssssdisiiissssii', $title, $image, $duration, $level, $tags, $rating, $reviews, $students, $price, $orig, $lectures, $about, $syllabus, $benefits, $outcomes, $order, $active);
            $st->execute();
            $saveExtra((int)$conn->insert_id);
            $_SESSION['flash_courses'] = ['ok', 'Course added.'];
        }
        header('Location: courses.php');
        exit;
    }

    header('Location: courses.php');
    exit;
}

$flash = $_SESSION['flash_courses'] ?? null;
unset($_SESSION['flash_courses']);

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId) {
    $st = $conn->prepare("SELECT * FROM courses WHERE id = ?");
    $st->bind_param('i', $editId);
    $st->execute();
    $edit = $st->get_result()->fetch_assoc();
}

$list = $conn->query("SELECT * FROM courses ORDER BY sort_order ASC, id ASC");
$rows = [];
while ($r = $list->fetch_assoc()) $rows[] = $r;

$f = $edit ?: ['id' => 0, 'title' => '', 'image' => '', 'duration' => '', 'level' => 'Beginner', 'tags' => '', 'rating' => '', 'reviews' => '', 'students' => '', 'price' => '', 'original_price' => '', 'lectures' => '', 'about' => '', 'syllabus' => '', 'benefits' => '', 'outcomes' => '', 'projects' => '', 'careers' => '', 'duration_details' => '', 'fees_details' => '', 'faqs' => '', 'sort_order' => '', 'is_active' => 1];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Courses - NCA IT Solution Admin</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,Arial,sans-serif;background:#f6f1f2;color:#2b1016;font-size:14px}
a{color:inherit;text-decoration:none}
.top{background:#57091c;color:#fff;padding:14px 22px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.top b{color:#ffd27d;font-size:17px}.top a{color:#ffd27d;font-size:13px;margin-left:14px}
.top a.on{border-bottom:2px solid #ffd27d;padding-bottom:2px}
.wrap{max-width:1150px;margin:0 auto;padding:20px 16px}
.btn{display:inline-block;padding:9px 16px;border:0;border-radius:20px;background:#57091c;color:#ffd27d;font:inherit;font-size:12px;font-weight:700;cursor:pointer}
.btn.alt{background:#fff;color:#57091c;border:1px solid #57091c}
.btn.danger{background:#b91c1c;color:#fff}.btn.grey{background:#6b7280;color:#fff}.btn.green{background:#16a34a;color:#fff}
.flash{padding:10px 14px;border-radius:8px;margin-bottom:14px}
.flash.ok{background:#e7f7ec;color:#14612b}.flash.err{background:#fde8e8;color:#9b1c1c}
.panel{background:#fff;border-radius:12px;padding:20px;box-shadow:0 2px 6px rgba(0,0,0,.05);margin-bottom:20px}
.panel h2{color:#57091c;font-size:17px;margin-bottom:12px}
.fg{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}
.fg label{display:block;font-size:12px;font-weight:600;color:#57091c;margin-bottom:4px}
.fg textarea{width:100%;padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px;resize:vertical}
.fg input[type=text],.fg input[type=number],.fg input[type=file],.fg select{width:100%;padding:9px 11px;border:1px solid #d9c9cc;border-radius:7px;font:inherit;font-size:13px;background:#fff}
.fg .full{grid-column:1/-1}
.hint{font-size:11px;color:#888;margin-top:3px}
.chk{display:flex;align-items:center;gap:8px;font-size:13px}
.card{background:#fff;border-radius:10px;box-shadow:0 2px 6px rgba(0,0,0,.05);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:980px}
th{background:#57091c;color:#ffd27d;text-align:left;padding:11px 12px;font-size:12px}
td{padding:10px 12px;border-bottom:1px solid #f0e6e8;font-size:13px;vertical-align:middle}
td img{width:64px;height:44px;object-fit:cover;border-radius:6px;background:#eee;display:block}
.pill{color:#fff;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600}
.acts{display:flex;gap:6px;flex-wrap:wrap}.acts .btn{padding:6px 11px;font-size:11px}
.preview{width:120px;height:80px;object-fit:cover;border-radius:8px;margin-top:6px;display:block}
.tag{display:inline-block;background:#f6e9ec;color:#57091c;padding:2px 8px;border-radius:10px;font-size:11px;margin:1px 2px 1px 0}
</style><link rel="stylesheet" href="assets/admin-common.css?v=15"><script src="assets/notify.js?v=15" defer></script></head><body>

<div class="top">
    <b>NCA IT Solution &middot; Admin</b>
    <div>
        <a href="index.php">Dashboard</a>
        <a href="enquiries.php">Enquiries</a>
        <a href="admissions.php">Admissions</a>
        <a href="courses.php" class="on">Courses</a>
        <a href="certificates.php">Certificates</a><a href="receipts.php">Receipts</a><a href="idcards.php">ID Cards</a><?php if (!isset($_SESSION['admin_perms']) || !is_array($_SESSION['admin_perms']) || in_array('hr.view', $_SESSION['admin_perms'], true)): ?><a href="hr.php" title="HR Management">HR</a><?php endif; ?><a href="settings.php">Settings</a>
        <a href="../index.php" target="_blank">View Website</a>
        <a href="enquiries.php?logout=1">Logout</a>
    </div>
</div>

<div class="wrap">
<?php if ($flash): ?><div class="flash <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>

<div class="panel" id="form">
    <h2><?= $edit ? 'Edit Course #' . (int)$edit['id'] : 'Add New Course' ?></h2>
    <?php if ($editId && !$edit): ?><div class="flash err">Course not found.</div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">

        <div class="fg">
            <div class="full"><label>Course Title *</label>
                <input type="text" name="title" maxlength="120" required value="<?= e($f['title']) ?>" placeholder="e.g. Full Stack Developer"></div>

            <div><label>Duration</label>
                <input type="text" name="duration" maxlength="60" value="<?= e($f['duration']) ?>" placeholder="e.g. 4-6 Months"></div>

            <div><label>Level</label>
                <select name="level">
                    <?php foreach ($LEVELS as $lv): ?><option <?= $f['level'] === $lv ? 'selected' : '' ?>><?= e($lv) ?></option><?php endforeach; ?>
                </select></div>

            <div><label>Rating (0-5)</label>
                <input type="number" name="rating" step="0.1" min="0" max="5" value="<?= e($f['rating']) ?>" placeholder="4.5"></div>

            <div><label>Total Reviews</label>
                <input type="number" name="reviews" min="0" value="<?= e($f['reviews']) ?>" placeholder="96"></div>

            <div><label>Students</label>
                <input type="text" name="students" maxlength="20" value="<?= e($f['students']) ?>" placeholder="180+"></div>

            <div><label>Original Price (₹)</label>
                <input type="number" name="original_price" min="0" value="<?= e($f['original_price']) ?>" placeholder="25000"></div>

            <div><label>Selling Price (₹)</label>
                <input type="number" name="price" min="0" value="<?= e($f['price']) ?>" placeholder="14999">
                <div class="hint">Discount % apne aap calculate hoga.</div></div>

            <div><label>Total Lectures</label>
                <input type="number" name="lectures" min="0" value="<?= e($f['lectures']) ?>" placeholder="85"></div>

            <div class="full"><label>About this course</label>
                <textarea name="about" rows="3" maxlength="2000"><?= e($f['about']) ?></textarea>
                <div class="hint">"View Course" button tabhi dikhega jab About / Syllabus / Benefits / Upskilling me se kuch bhara ho.</div></div>

            <div class="full"><label>Syllabus / What you'll learn (ek line = ek point)</label>
                <textarea name="syllabus" rows="5"><?= e($f['syllabus']) ?></textarea></div>

            <div class="full"><label>Why learn this course (ek line = ek point)</label>
                <textarea name="benefits" rows="4"><?= e($f['benefits']) ?></textarea><div class="hint">Course page par "Why Learn ...?" section me dikhega.</div></div>

            <div class="full"><label>Projects (ek line = ek project)</label>
                <textarea name="projects" rows="4" placeholder="E-commerce website with cart and payment&#10;Chat app with Socket.io"><?= e($f['projects'] ?? '') ?></textarea></div>

            <div class="full"><label>Career opportunities (ek line = ek job role)</label>
                <textarea name="careers" rows="3" placeholder="Full Stack Developer&#10;Backend Developer"><?= e($f['careers'] ?? '') ?></textarea></div>

            <div class="full"><label>Course duration details (optional)</label>
                <textarea name="duration_details" rows="3" maxlength="1500" placeholder="6 months, weekday and weekend batches, live classes plus recordings"><?= e($f['duration_details'] ?? '') ?></textarea>
                <div class="hint">Upar wali Duration field bhi section me apne aap dikhegi.</div></div>

            <div class="full"><label>Course fees details (optional)</label>
                <textarea name="fees_details" rows="3" maxlength="1500" placeholder="EMI available. Fee includes certificate, projects and placement support."><?= e($f['fees_details'] ?? '') ?></textarea>
                <div class="hint">Price / Original Price upar se aayega, yahan sirf extra baat likho.</div></div>

            <div class="full"><label>FAQs (ek line = ek sawal; format: Sawal? | Jawab)</label>
                <textarea name="faqs" rows="5" maxlength="9000" placeholder="Kya beginners join kar sakte hain? | Haan, course zero se shuru hota hai.&#10;Kya certificate milega? | Haan, verifiable certificate milega."><?= e($f['faqs'] ?? '') ?></textarea></div>

            <div class="full"><label>What you'll be able to do - Upskilling (ek line = ek point)</label>
                <textarea name="outcomes" rows="3"><?= e($f['outcomes']) ?></textarea></div>

            <div><label>Display Order</label>
                <input type="number" name="sort_order" value="<?= e($f['sort_order']) ?>" placeholder="Auto (last)">
                <div class="hint">Chhota number pehle dikhega.</div></div>

            <div class="full"><label>Tags / Skills (comma separated, max 6)</label>
                <input type="text" name="tags" maxlength="255" value="<?= e($f['tags']) ?>" placeholder="HTML, CSS, JavaScript"></div>

            <div><label>Upload Image (JPG/PNG/WEBP, max 2 MB)</label>
                <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></div>

            <div><label>...ya Image URL</label>
                <input type="text" name="image_url" maxlength="255" placeholder="https://...">
                <div class="hint">Upload karoge to wahi use hoga.</div></div>

            <?php if ($edit && $edit['image']): ?>
            <div class="full"><label>Current Image</label>
                <img class="preview" src="<?= e(img_src($edit['image'])) ?>" alt="">
                <label class="chk" style="margin-top:6px"><input type="checkbox" name="remove_image" value="1"> Image hata do</label></div>
            <?php endif; ?>

            <div class="full"><label class="chk"><input type="checkbox" name="is_active" value="1" <?= $f['is_active'] ? 'checked' : '' ?>> Website par dikhao (Active)</label></div>
        </div>

        <p style="margin-top:16px">
            <button class="btn" type="submit"><?= $edit ? 'Update Course' : 'Add Course' ?></button>
            <?php if ($edit): ?><a class="btn alt" href="courses.php">Cancel</a><?php endif; ?>
        </p>
    </form>
</div>

<div class="card">
<?php if (!$rows): ?>
    <p style="padding:30px;text-align:center;color:#888">No courses yet. Upar form se add karo.</p>
<?php else: ?>
    <table>
        <tr><th>Order</th><th>Image</th><th>Course</th><th>Duration</th><th>Level</th><th>Rating</th><th>Price</th><th>Tags</th><th>Status</th><th>Action</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= (int)$r['sort_order'] ?></td>
            <td><?php if ($r['image']): ?><img src="<?= e(img_src($r['image'])) ?>" alt="" loading="lazy"><?php else: ?>-<?php endif; ?></td>
            <td><b><?= e($r['title']) ?></b></td>
            <td><?= e($r['duration'] ?: '-') ?></td>
            <td><?= e($r['level']) ?></td>
            <td><?= $r['rating'] !== null ? '★ ' . e($r['rating']) . ($r['reviews'] ? ' (' . (int)$r['reviews'] . ')' : '') : '-' ?></td>
            <td><?php if ($r['price']): ?>₹<?= number_format((int)$r['price']) ?><?php if ($r['original_price'] > $r['price']): ?> <small style="color:#888"><del>₹<?= number_format((int)$r['original_price']) ?></del></small><?php endif; ?><?php else: ?>-<?php endif; ?></td>
            <td><?php foreach (array_filter(array_map('trim', explode(',', (string)$r['tags']))) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?></td>
            <td><span class="pill" style="background:<?= $r['is_active'] ? '#16a34a' : '#6b7280' ?>"><?= $r['is_active'] ? 'Active' : 'Hidden' ?></span></td>
            <td><div class="acts">
                <a class="btn" href="courses.php?edit=<?= (int)$r['id'] ?>#form">Edit</a>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button class="btn grey" type="submit"><?= $r['is_active'] ? 'Hide' : 'Show' ?></button>
                </form>
                <form method="post" onsubmit="return confirm('Delete this course permanently?');">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button class="btn danger" type="submit">Delete</button>
                </form>
            </div></td>
        </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
</div>
</div>
</body></html>
