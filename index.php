<?php
// Courses database se load hote hain (DB na chale to default list dikhti hai)
define('DB_SOFT_FAIL', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/site.php';
require_once __DIR__ . '/config/settings.php';

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function inr($n) { $s = (string)(int)$n; $l = substr($s, -3); $r = substr($s, 0, -3); if ($r !== '') $l = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $r) . ',' . $l; return '₹' . $l; }

$courses = [];
if (!empty($conn)) {
    $res = $conn->query("SELECT id, title, image, duration, level, tags, rating, reviews, students, price, original_price, (COALESCE(about,'')<>'' OR COALESCE(syllabus,'')<>'' OR COALESCE(benefits,'')<>'' OR COALESCE(outcomes,'')<>'' OR COALESCE(projects,'')<>'' OR COALESCE(careers,'')<>'' OR COALESCE(faqs,'')<>'') AS has_details FROM courses WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) $courses[] = $row;
    }
} else {
    $courses = require __DIR__ . '/config/courses_seed.php';
}
// ---------- SEO (title, description, canonical, structured data) ----------
$seoBase  = app_base_url();
$seoTitle = trim(inst('seo_title')) !== '' ? trim(inst('seo_title')) : 'NCA IT Solution | IT Training, Internship & Software Development in Noida';
$seoDesc  = trim(inst('seo_description')) !== '' ? trim(inst('seo_description')) : 'NCA IT Solution, Noida - job-oriented IT courses, internships and software development. Learn Full Stack, Python, Data Science & AI, Web Designing, Cyber Security and Mobile App Development. Verify your certificate online.';
$seoLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'EducationalOrganization',
            '@id' => $seoBase . '/#organization',
            'name' => inst('institute_name'),
            'url' => $seoBase . '/',
            'description' => $seoDesc,
            'telephone' => inst_tel(inst('phone')),
            'email' => inst('email'),
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => inst('address'),
                'addressLocality' => 'Noida',
                'addressRegion' => 'Uttar Pradesh',
                'addressCountry' => 'IN',
            ],
            'contactPoint' => ['@type' => 'ContactPoint', 'telephone' => inst_tel(inst('phone')), 'contactType' => 'admissions', 'areaServed' => 'IN', 'availableLanguage' => ['English', 'Hindi']],
        ],
        ['@type' => 'WebSite', '@id' => $seoBase . '/#website', 'url' => $seoBase . '/', 'name' => SITE_NAME, 'publisher' => ['@id' => $seoBase . '/#organization'], 'inLanguage' => 'en-IN'],
    ],
];
require_once __DIR__ . '/config/seo.php';
$seoOgImg = seo_og_image($seoBase);
seo_enrich_org($seoLd['@graph'][0], $seoBase);
$seoItems = [];
foreach ($courses as $i => $c) {
    if (!empty($c['id'])) {
        $seoItems[] = ['@type' => 'ListItem', 'position' => count($seoItems) + 1, 'name' => $c['title'], 'url' => $seoBase . '/course.php?id=' . (int)$c['id']];
    }
}
if ($seoItems) $seoLd['@graph'][] = ['@type' => 'ItemList', 'name' => 'Popular IT Courses', 'itemListElement' => $seoItems];
?><!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= h($seoTitle) ?></title>
    <meta name="description" content="<?= h($seoDesc) ?>">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="<?= h($seoBase) ?>/">
    <meta name="theme-color" content="#57091c">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= h(SITE_NAME) ?>">
    <meta property="og:title" content="<?= h($seoTitle) ?>">
    <meta property="og:description" content="<?= h($seoDesc) ?>">
    <meta property="og:url" content="<?= h($seoBase) ?>/">
    <meta property="og:locale" content="en_IN">
    <?php if ($seoOgImg !== ''): ?><meta property="og:image" content="<?= h($seoOgImg) ?>"><meta name="twitter:image" content="<?= h($seoOgImg) ?>"><?php endif; ?>
    <?= seo_extra_head() ?>
    <meta name="twitter:card" content="<?= $seoOgImg !== '' ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= h($seoTitle) ?>">
    <meta name="twitter:description" content="<?= h($seoDesc) ?>">
    <script type="application/ld+json"><?= json_encode($seoLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
    <link rel="stylesheet" href="enquiry/enquiry.css?v=<?php echo filemtime(__DIR__ . '/enquiry/enquiry.css'); ?>">
    <link rel="stylesheet" href="certificate/verify.css?v=<?php echo filemtime(__DIR__ . '/certificate/verify.css'); ?>">
<?= inst_favicon_tag() ?>
</head> 

<body>

<!-- ================= NAVBAR ================= -->

<header class="navbar">

    <?php [$bA, $bB] = inst_brand(); $lg = inst_img('logo'); ?>
    <div class="logo">
        <?php if ($lg): ?><img src="<?= h($lg) ?>" alt="<?= h(inst('institute_name')) ?>" style="height:44px;width:auto;max-width:64px;object-fit:contain;margin-right:8px"><?php else: ?><strong><?= h($bA) ?></strong><?php endif; ?>
        <div>
            <b><?= h($bB) ?></b>
            <small><?= h(inst('tagline')) ?></small>
        </div>
    </div>

    <button class="menu-toggle" aria-label="Toggle navigation" aria-expanded="false">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <nav class="nav-menu">
        <a href="#home" class="active">Home</a>
        <a href="#about">About Us</a>
        <a href="#training">Our Services</a>
        <a href="#courses">Courses</a>
        <a href="#portfolio">Portfolio</a>
        <a href="#internship">Internship</a>
        <a href="#certificate">Certificate</a>
        <a href="#contact">Contact</a>
    </nav>

    
</header>


<!-- ================= HERO ================= -->

<section class="hero" id="home">

    <div class="hero-content">

        <p class="welcome">
            WELCOME TO NCA IT SOLUTION
        </p>

        <h1>
            Empowering Careers.<br>
            Building <span>Digital Solutions.</span>
        </h1>

        <p class="hero-description">
            NCA IT Solution is an IT Training and Software Development
            company helping students, professionals and businesses grow
            through practical technology education and innovative digital solutions.
        </p>

        <div class="hero-buttons">

            <a href="#" class="outline-btn" data-enquire data-source="Hero - Enquire Now">
                Enquire now →
            </a>

            <a href="admission/register.php" class="outline-btn">
                Get Admission →
            </a>

        </div>


        <div class="hero-features">

            <div>
                <span>▣</span>
                <p>
                    <b>Practical Learning</b><br>
                    & Live Projects
                </p>
            </div>

            <div>
                <span>♟</span>
                <p>
                    <b>Experienced</b><br>
                    Trainers & Developers
                </p>
            </div>

            <div>
                <span>▦</span>
                <p>
                    <b>Placement &</b><br>
                    Career Support
                </p>
            </div>

            <div>
                <span>▣</span>
                <p>
                    <b>100% Job Oriented</b><br>
                    Training
                </p>
            </div>

        </div>

    </div>


    <!-- ================= DYNAMIC HERO IMAGE ================= -->

    <div class="hero-image">

        <img
            id="heroGirl"
            fetchpriority="high"
            src="https://images.pexels.com/photos/3769021/pexels-photo-3769021.jpeg?auto=compress&cs=tinysrgb&w=700"
            alt="Professional woman working on laptop"
        >

        
    </div>

</section>



<!-- ================= TRAINING + SOFTWARE ================= -->

<section class="two-cards" id="training">

    <div class="big-card training-card">

        <div class="card-heading">

            <div class="big-icon">🎓</div>

            <div>
                <h2>IT TRAINING</h2>

                <p>
                    Build industry-relevant skills with practical,
                    project-based training.
                </p>
            </div>

        </div>

        <a href="#courses" class="small-btn">
            View All Courses →
        </a>

        <div class="course-list">

            <ul>
                <li>Full Stack Development</li>
                <li>MERN Stack Development</li>
                <li>Java Full Stack</li>
                <li>Python Full Stack</li>
                <li>.NET Full Stack</li>
                <li>Data Science & AI</li>
            </ul>

            <ul>
                <li>Cyber Security</li>
                <li>Web Designing</li>
                <li>Cloud Computing</li>
                <li>Data Analytics</li>
                <li>Digital Marketing</li>
                <li>Advanced Excel</li>
            </ul>

        </div>

    </div>


    <div class="big-card software-card" id="software">

        <div class="card-heading">

            <div class="big-icon code-icon">
                &lt;/&gt;
            </div>

            <div>
                <h2>SOFTWARE DEVELOPMENT</h2>

                <p>
                    Turn your business ideas into powerful digital products.
                </p>
            </div>

        </div>

        <a href="#contact" class="small-btn">
            Our Services →
        </a>

        <ul class="software-list">

            <li>Website Design & Development</li>
            <li>Custom Software Development</li>
            <li>Mobile App Development</li>
            <li>E-Commerce Development</li>
            <li>CRM & ERP Solutions</li>

        </ul>

    </div>

</section>



<!-- ================= POPULAR COURSES ================= -->

<section class="popular" id="courses">

    <div class="section-heading">

        <div>
            <h2>Popular Courses</h2>

            <p>
                Gain in-demand skills and take your career to the next level.
            </p>
        </div>

        <a href="#training">
            View All Courses →
        </a>

    </div>


    <div class="course-grid">

        <?php if (!$courses): ?>
            <p style="grid-column:1/-1;text-align:center;color:#777;">New courses coming soon.</p>
        <?php endif; ?>

        <?php foreach ($courses as $course):
            $img = trim($course['image'] ?? '');
            if ($img !== '' && !preg_match('#^https?://#i', $img)) $img = ltrim($img, '/');
            $tags = array_filter(array_map('trim', explode(',', (string)($course['tags'] ?? ''))));
        ?>
        <?php
            $price = (int)($course['price'] ?? 0);
            $orig  = (int)($course['original_price'] ?? 0);
            $off   = ($orig > $price && $price > 0) ? (int)round(($orig - $price) / $orig * 100) : 0;
            $hasDetails = !empty($course['id']) && !empty($course['has_details']);
            $rating = (float)($course['rating'] ?? 0);
        ?>
        <div class="course-box">
            <?php if ($img !== ''): ?>
            <img class="course-image" src="<?= h($img) ?>" alt="<?= h($course['title']) ?>" loading="lazy">
            <?php endif; ?>
            <div class="course-content">
                <h3><?= h($course['title']) ?></h3>
                <?php if ($rating > 0): ?>
                <div class="course-rating"><span class="star">★</span> <b><?= h(number_format($rating, 1)) ?></b><?php if (!empty($course['reviews'])): ?> <span>(<?= (int)$course['reviews'] ?>)</span><?php endif; ?></div>
                <?php endif; ?>
                <div class="course-meta">
                    <?php if (!empty($course['duration'])): ?><span>⏳ <?= h($course['duration']) ?></span><?php endif; ?>
                    <?php if (!empty($course['students'])): ?><span class="course-students">👨‍🎓 <?= h($course['students']) ?> Students</span><?php endif; ?>
                    <?php if (!empty($course['level'])): ?><span><?= h($course['level']) ?></span><?php endif; ?>
                </div>
                <?php if ($tags): ?>
                <div class="course-badges">
                    <?php foreach ($tags as $tag): ?><span><?= h($tag) ?></span><?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if ($price > 0): ?>
                <div class="course-price">
                    <?php if ($off): ?><del><?= h(inr($orig)) ?></del><?php endif; ?>
                    <strong><?= h(inr($price)) ?></strong>
                    <?php if ($off): ?><em><?= $off ?>% OFF</em><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="course-actions">
                    <a href="#contact" class="course-apply-btn">Enroll Now</a>
                    <?php if ($hasDetails): ?><a href="course.php?id=<?= (int)$course['id'] ?>" class="course-learn-btn">View Course</a><?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

</section>



<!-- ================= TECHNOLOGY STACK ================= -->

<section class="technology">

    <div class="section-heading">

        <div>
            <h2>Our Technology Stack</h2>

            <p>
                Work with the latest and most in-demand technologies.
            </p>
        </div>

    </div>


    <div class="technology-grid">

        <div class="technology-track">
            <div class="technology-card">🟧<b>HTML</b><small>HTML5</small></div>
            <div class="technology-card">🟦<b>CSS</b><small>CSS3</small></div>
            <div class="technology-card">🟨<b>JS</b><small>JavaScript</small></div>
            <div class="technology-card">⚛<b>React</b><small>React</small></div>
            <div class="technology-card">🟩<b>Node</b><small>Node.js</small></div>
            <div class="technology-card">🐍<b>Python</b><small>Python</small></div>
            <div class="technology-card">☕<b>Java</b><small>Java</small></div>
            <div class="technology-card">🔵<b>.NET</b><small>.NET</small></div>
            <div class="technology-card">🍃<b>Mongo</b><small>MongoDB</small></div>
            <div class="technology-card">🐬<b>MySQL</b><small>MySQL</small></div>
            <div class="technology-card">🐘<b>PostgreSQL</b><small>PostgreSQL</small></div>
            <div class="technology-card">☁<b>AWS</b><small>AWS</small></div>

            <div class="technology-card" aria-hidden="true">🟧<b>HTML</b><small>HTML5</small></div>
            <div class="technology-card" aria-hidden="true">🟦<b>CSS</b><small>CSS3</small></div>
            <div class="technology-card" aria-hidden="true">🟨<b>JS</b><small>JavaScript</small></div>
            <div class="technology-card" aria-hidden="true">⚛<b>React</b><small>React</small></div>
            <div class="technology-card" aria-hidden="true">🟩<b>Node</b><small>Node.js</small></div>
            <div class="technology-card" aria-hidden="true">🐍<b>Python</b><small>Python</small></div>
            <div class="technology-card" aria-hidden="true">☕<b>Java</b><small>Java</small></div>
            <div class="technology-card" aria-hidden="true">🔵<b>.NET</b><small>.NET</small></div>
            <div class="technology-card" aria-hidden="true">🍃<b>Mongo</b><small>MongoDB</small></div>
            <div class="technology-card" aria-hidden="true">🐬<b>MySQL</b><small>MySQL</small></div>
            <div class="technology-card" aria-hidden="true">🐘<b>PostgreSQL</b><small>PostgreSQL</small></div>
            <div class="technology-card" aria-hidden="true">☁<b>AWS</b><small>AWS</small></div>
        </div>

    </div>

</section>



<!-- ================= WHY CHOOSE US ================= -->

<section class="why-us" id="about">

    <div class="why-heading">
        <p class="why-eyebrow">WHY LEARN WITH US</p>
        <h2>Why Choose NCA IT Solution?</h2>
        <p>Your success is our priority. Learn practical skills, build real projects, and move forward with expert support.</p>
    </div>

    <div class="why-grid">

        <div class="why-card">
            <span class="why-icon" aria-hidden="true">✦</span>
            <h3>Industry-Oriented Training</h3>
            <p>Learn the tools and workflows used by modern technology teams.</p>
        </div>

        <div class="why-card">
            <span class="why-icon" aria-hidden="true">⌘</span>
            <h3>Practical Live Projects</h3>
            <p>Turn concepts into portfolio-ready projects with guided practice.</p>
        </div>

        <div class="why-card">
            <span class="why-icon" aria-hidden="true">◎</span>
            <h3>Expert Mentorship</h3>
            <p>Get guidance from experienced trainers and working developers.</p>
        </div>

        <div class="why-card">
            <span class="why-icon" aria-hidden="true">◫</span>
            <h3>Flexible Learning</h3>
            <p>Choose online, offline, or hybrid learning that fits your schedule.</p>
        </div>

        <div class="why-card">
            <span class="why-icon" aria-hidden="true">↗</span>
            <h3>Career Support</h3>
            <p>Prepare for interviews, internships, and your next career opportunity.</p>
        </div>

        <div class="why-card">
            <span class="why-icon" aria-hidden="true">+</span>
            <h3>Dedicated Support</h3>
            <p>Keep growing with responsive technical and learning support.</p>
        </div>

    </div>

    <div class="why-stats" aria-label="NCA IT Solution results">
        <div><strong>500+</strong><span>Students Trained</span></div>
        <div><strong>50+</strong><span>Live Projects</span></div>
        <div><strong>20+</strong><span>Industry Courses</span></div>
        <div><strong>95%</strong><span>Student Satisfaction</span></div>
    </div>

    <a href="#courses" class="why-cta">Start Your Learning Journey <span aria-hidden="true">→</span></a>

</section>



<!-- ================= PORTFOLIO ================= -->

<section class="portfolio" id="portfolio">

    <div class="section-heading">

        <div>

            <h2>Our Portfolio</h2>

            <p>
                Real Projects. Real Experience. Real Results.
            </p>

            <a href="#contact" class="small-btn">
                View All Projects →
            </a>

        </div>

    </div>


    <div class="portfolio-grid">

        <div class="portfolio-card">
            <div class="portfolio-image">💻</div>
            <h3>Business Website</h3>
        </div>

        <div class="portfolio-card">
            <div class="portfolio-image">🛒</div>
            <h3>E-Commerce Website</h3>
        </div>

        <div class="portfolio-card">
            <div class="portfolio-image">🏫</div>
            <h3>School/College Management</h3>
        </div>

        <div class="portfolio-card">
            <div class="portfolio-image">📊</div>
            <h3>CRM Application</h3>
        </div>

        <div class="portfolio-card">
            <div class="portfolio-image">📱</div>
            <h3>Mobile App Development</h3>
        </div>

    </div>

</section>



<!-- ================= TESTIMONIALS ================= -->

<section class="testimonials">

    <div class="section-heading">

        <div>

            <h2>What Our Students & Clients Say</h2>

            <p>
                Trusted by learners and businesses across India.
            </p>

        </div>

    </div>


    <div class="testimonial-grid">
        <div class="testimonial-track">


        <!-- Rahul -->

        <div class="testimonial-card">

            <div class="profile">

                <div class="profile-picture">

                    <img
                        src="https://randomuser.me/api/portraits/men/32.jpg" loading="lazy" decoding="async"
                        alt="Rahul Sharma"
                    >

                </div>

                <div>
                    <h3>Rahul Sharma</h3>
                    <small>Full Stack Developer</small>
                </div>

            </div>

            <p>
                "NCA IT Solution gave me the right skills and guidance.
                The trainers are very supportive and the placement support
                is excellent."
            </p>

            <div class="stars">
                ★★★★★
            </div>

        </div>



        <!-- Priya -->

        <div class="testimonial-card">

            <div class="profile">

                <div class="profile-picture">

                    <img
                        src="https://randomuser.me/api/portraits/women/44.jpg" loading="lazy" decoding="async"
                        alt="Priya Singh"
                    >

                </div>

                <div>
                    <h3>Priya Singh</h3>
                    <small>MERN Stack Student</small>
                </div>

            </div>

            <p>
                "I learned MERN stack here and worked on real projects.
                The experience is amazing and very helpful for my career."
            </p>

            <div class="stars">
                ★★★★★
            </div>

        </div>



        <!-- Amit -->

        <div class="testimonial-card">

            <div class="profile">

                <div class="profile-picture">

                    <img
                        src="https://randomuser.me/api/portraits/men/46.jpg" loading="lazy" decoding="async"
                        alt="Amit Verma"
                    >

                </div>

                <div>
                    <h3>Amit Verma</h3>
                    <small>Business Owner</small>
                </div>

            </div>

            <p>
                "We got our website developed from NCA IT Solution.
                The team is professional, responsive and delivered on time."
            </p>

            <div class="stars">
                ★★★★★
            </div>

        </div>

        <!-- Neha -->

        <div class="testimonial-card">

            <div class="profile">
                <div class="profile-picture">
                    <img src="https://randomuser.me/api/portraits/women/65.jpg" loading="lazy" decoding="async" alt="Neha Kapoor">
                </div>
                <div>
                    <h3>Neha Kapoor</h3>
                    <small>Python Full Stack Student</small>
                </div>
            </div>

            <p>
                "The practical assignments made difficult topics easy to understand.
                I now feel confident building Python applications."
            </p>

            <div class="stars">★★★★★</div>

        </div>

        <!-- Arjun -->

        <div class="testimonial-card">

            <div class="profile">
                <div class="profile-picture">
                    <img src="https://randomuser.me/api/portraits/men/52.jpg" loading="lazy" decoding="async" alt="Arjun Mehta">
                </div>
                <div>
                    <h3>Arjun Mehta</h3>
                    <small>Data Analytics Student</small>
                </div>
            </div>

            <p>
                "The trainers explain every concept clearly and the live projects
                helped me prepare for real interviews."
            </p>

            <div class="stars">★★★★★</div>

        </div>

        <!-- Simran -->

        <div class="testimonial-card">

            <div class="profile">
                <div class="profile-picture">
                    <img src="https://randomuser.me/api/portraits/women/68.jpg" loading="lazy" decoding="async" alt="Simran Kaur">
                </div>
                <div>
                    <h3>Simran Kaur</h3>
                    <small>Web Designing Student</small>
                </div>
            </div>

            <p>
                "I improved my design skills through hands-on practice and received
                helpful feedback throughout the course."
            </p>

            <div class="stars">★★★★★</div>

        </div>

        </div>

</section>



<!-- ================= INTERNSHIP ================= -->

<section class="internship" id="internship">

    <div class="internship-content">

        <p class="welcome">
            START YOUR CAREER
        </p>

        <h2>
            Build Skills.<br>
            Gain Experience.<br>
            <span>Grow Your Career.</span>
        </h2>

        <p>
            Get practical experience through industry-focused
            internship programs and live projects.
        </p>

    </div>

    <form class="internship-form" id="internshipForm">
        <h3>Apply for Internship</h3>
        <p>Share your details and our team will contact you.</p>

        <label for="internshipName">Full Name</label>
        <input id="internshipName" name="name" type="text" placeholder="Enter your name" required>

        <label for="internshipEmail">Email Address</label>
        <input id="internshipEmail" name="email" type="email" placeholder="Enter your email" required>

        <label for="internshipPhone">Phone Number</label>
        <input id="internshipPhone" name="phone" type="tel" placeholder="Enter your phone number" required>

        <label for="internshipCourse">Preferred Program</label>
        <select id="internshipCourse" name="course" required>
            <option value="">Select a program</option>
            <option>Full Stack Development</option>
            <option>Python Full Stack</option>
            <option>Data Science &amp; AI</option>
            <option>Web Designing</option>
            <option>Cyber Security</option>
            <option>Mobile App Development</option>
        </select>

        <input type="hidden" name="source" value="Internship Form">
        <input type="text" name="website" class="enq-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="enq-msg" id="internshipMsg" role="status"></div>

        <button type="submit" class="internship-submit">Submit Application <span aria-hidden="true">→</span></button>
    </form>

</section>



<!-- ================= CERTIFICATE VERIFICATION ================= -->

<section class="vf-home" id="certificate" aria-labelledby="certHomeTitle">
    <div class="vf-home-inner">
        <span class="vf-badge">OFFICIAL VERIFICATION PORTAL</span>
        <h2 id="certHomeTitle">Verify Your <span>Certificate</span></h2>
        <p class="vf-sub">Enter the Certificate Number or Verification ID printed on your NCA IT Solution certificate to instantly confirm its authenticity.</p>

        <form class="vf-form" method="get" action="verify.php#result" role="search">
            <span class="vf-ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></span>
            <label class="sr-only" for="homeCertCode">Certificate Number or Verification ID</label>
            <input id="homeCertCode" name="code" type="text" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. NCA-CERT-2026-0001 or NCA-VR-8F2C1A9D" required>
            <button type="submit">Verify</button>
        </form>

        <ul class="vf-points">
            <li>Instant result - genuine certificates show name, program &amp; dates</li>
            <li>Scan the QR code on your certificate to open it directly</li>
            <li>Download your certificate as PDF anytime, anywhere</li>
        </ul>
    </div>
</section>



<!-- ================= FOOTER ================= -->

<footer id="contact">

    <div class="footer-top">

        <?php $lg = inst_img('logo'); ?>
        <div class="footer-logo">
            <?php if ($lg): ?><img src="<?= h($lg) ?>" alt="<?= h(inst('institute_name')) ?>" style="height:44px;width:auto;max-width:64px;object-fit:contain;margin-right:8px"><?php else: ?><strong><?= h($bA) ?></strong><?php endif; ?>
            <div>
                <b><?= h($bB) ?></b>
                <small><?= h(inst('tagline')) ?></small>
            </div>
        </div>


        <div class="footer-contact">
            <h3>Get in touch</h3>
            <?php $waN = inst_digits(inst('whatsapp') ?: inst('phone')); $addr = inst('address'); ?>
            <?php if (inst('phone') !== ''): ?><a class="contact-link" href="tel:<?= h(inst_tel(inst('phone'))) ?>">&#9742; <?= h(inst('phone')) ?></a><?php endif; ?>
            <?php if (inst('alt_phone') !== ''): ?><a class="contact-link" href="tel:<?= h(inst_tel(inst('alt_phone'))) ?>">&#9742; <?= h(inst('alt_phone')) ?></a><?php endif; ?>
            <?php if (inst('email') !== ''): ?><a class="contact-link" href="mailto:<?= h(inst('email')) ?>">&#9993; <?= h(inst('email')) ?></a><?php endif; ?>
            <?php if ($waN !== ''): ?><a class="contact-link" href="https://wa.me/<?= h($waN) ?>?text=<?= rawurlencode('Hello ' . inst('institute_name') . ', I would like a free consultation.') ?>" target="_blank" rel="noopener">&#9673; WhatsApp Chat</a><?php endif; ?>
            <?php if ($addr !== ''): ?><a class="contact-link" href="https://www.google.com/maps/search/?api=1&query=<?= rawurlencode($addr) ?>" target="_blank" rel="noopener">&#128205; <?= h($addr) ?></a><?php endif; ?>
        </div>

        <a href="https://wa.me/<?= h($waN) ?>?text=<?= rawurlencode('Hello ' . inst('institute_name') . ', I would like a free consultation about your courses or services.') ?>" class="consult-btn" target="_blank" rel="noopener">
            Get Free Consultation &rarr;
        </a>

        <?php
        $socIcons = [
            'facebook'  => ['Facebook',  '<path d="M14 8h3V4h-3c-3.31 0-5 1.69-5 5v3H6v4h3v8h4v-8h3l1-4h-4V9c0-.67.33-1 1-1z"></path>'],
            'instagram' => ['Instagram', '<rect x="3" y="3" width="18" height="18" rx="5"></rect><circle cx="12" cy="12" r="4"></circle><circle cx="17.5" cy="6.5" r="1"></circle>'],
            'linkedin'  => ['LinkedIn',  '<path d="M6 9v12M6 5.5v.01M10 21V9m0 4a4 4 0 0 1 8 0v8M10 13V9"></path>'],
            'youtube'   => ['YouTube',   '<path d="M22 12s0-4-1-5-4-1-9-1-8 0-9 1-1 5-1 5 0 4 1 5 4 1 9 1 8 0 9-1 1-5 1-5z"></path><path d="m10 9 5 3-5 3z"></path>'],
            'twitter'   => ['X (Twitter)', '<path d="M4 4l16 16M20 4L4 20"></path>'],
        ];
        $socShown = array_filter(array_keys($socIcons), function ($k) { return inst($k) !== ''; });
        if ($socShown): ?>
        <div class="social" aria-label="Social media links">
            <?php foreach ($socShown as $k): ?>
            <a href="<?= h(inst($k)) ?>" target="_blank" rel="noopener" aria-label="<?= h($socIcons[$k][0]) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><?= $socIcons[$k][1] ?></svg>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div>


    <div class="footer-bottom">

        <p>
            &copy; <?= date('Y') ?> <?= h(inst('institute_name')) ?>. All Rights Reserved.
        </p>

        <div>

            <a href="verify.php">Verify Certificate</a>
            <a href="#">Terms & Conditions</a>
            <a href="#">Privacy Policy</a>
            <a href="#">Grow Your Future</a>

        </div>

    </div>

</footer>



<!-- ================= DYNAMIC HERO IMAGE ================= -->

<!-- ================= DYNAMIC HERO IMAGE (VIA PEXELS API) ================= -->
<script>
    const PEXELS_API_KEY = "uGu4BIbr92afmDfEYEJJdGGYsRdd7LgXyywrBUeSey9bAXrEOhdcFL9C";
    const API_URL = "https://api.pexels.com/v1/search?query=coding&per_page=15";

    const heroGirl = document.getElementById("heroGirl");
    let heroImages = [];
    let currentImage = 0;

    async function loadPexelsImages() {
        try {
            const response = await fetch(API_URL, {
                headers: {
                    Authorization: PEXELS_API_KEY
                }
            });

            if (!response.ok) {
                throw new Error(`API Error: ${response.status}`);
            }

            const data = await response.json();

            heroImages = data.photos.map(photo => photo.src.large);

            if (heroImages.length > 0) {
                heroGirl.src = heroImages[0];
                startImageRotation();
            }
        } catch (error) {
            console.error("Failed to load images from Pexels:", error);
        }
    }

    function startImageRotation() {
        setInterval(() => {
            heroGirl.style.opacity = "0";

            setTimeout(() => {
                currentImage = (currentImage + 1) % heroImages.length;
                heroGirl.src = heroImages[currentImage];
                heroGirl.style.opacity = "1";
            }, 800);
        }, 5000);
    }

    const menuToggle = document.querySelector(".menu-toggle");
    const navMenu = document.querySelector(".nav-menu");
    const navbar = document.querySelector(".navbar");

    const updateNavbarState = () => {
        navbar.classList.toggle("scrolled", window.scrollY > 24);
    };

    window.addEventListener("scroll", updateNavbarState, { passive: true });
    updateNavbarState();

    if (menuToggle && navMenu) {
        menuToggle.addEventListener("click", () => {
            navMenu.classList.toggle("open");
            const isOpen = navMenu.classList.contains("open");
            menuToggle.setAttribute("aria-expanded", isOpen);
        });

        navMenu.querySelectorAll("a").forEach(link => {
            link.addEventListener("click", () => {
                navMenu.classList.remove("open");
                menuToggle.setAttribute("aria-expanded", "false");
            });
        });
    }

    const testimonialTrack = document.querySelector(".testimonial-track");

    if (testimonialTrack) {
        [...testimonialTrack.children].forEach(card => {
            const duplicate = card.cloneNode(true);
            duplicate.setAttribute("aria-hidden", "true");
            testimonialTrack.appendChild(duplicate);
        });
    }

    // Menu/anchor click par section screen ke beech me aaye (agar screen me fit ho),
    // warna (bada section) navbar ke thik neeche se shuru ho.
    const scrollToSectionCentered = (target) => {
        const navH = navbar ? navbar.offsetHeight : 0;
        const available = window.innerHeight - navH;
        const rect = target.getBoundingClientRect();
        const top = rect.top + window.scrollY;

        let y = top - navH;
        if (rect.height < available) {
            y = top - navH - (available - rect.height) / 2;
        }
        window.scrollTo({ top: Math.max(0, y), behavior: "smooth" });
    };

    document.querySelectorAll('a[href^="#"]').forEach(link => {
        const hash = link.getAttribute("href");
        if (hash.length < 2) return;
        if (link.matches(".course-apply-btn, [data-enquire]")) return;

        link.addEventListener("click", event => {
            const target = document.querySelector(hash);
            if (!target) return;
            event.preventDefault();
            scrollToSectionCentered(target);
            history.replaceState(null, "", hash);
        });
    });

    const sections = document.querySelectorAll("section[id]");
    const navLinks = document.querySelectorAll('.nav-menu a[href^="#"]');

    const setActiveNavLink = (sectionId) => {
        navLinks.forEach(link => {
            link.classList.toggle("active", link.getAttribute("href") === `#${sectionId}`);
        });
    };

    const sectionObserver = new IntersectionObserver((entries) => {
        const visibleSection = entries
            .filter(entry => entry.isIntersecting)
            .sort((first, second) => first.boundingClientRect.top - second.boundingClientRect.top)[0];

        if (visibleSection) {
            setActiveNavLink(visibleSection.target.id);
        }
    }, {
        rootMargin: "-20% 0px -65% 0px",
        threshold: 0
    });

    sections.forEach(section => sectionObserver.observe(section));

    loadPexelsImages();
</script>


<!-- ================= ENQUIRY MODAL ================= -->

<?php include __DIR__ . '/config/enquiry_modal.php'; ?>

<script src="enquiry/enquiry.js?v=<?php echo filemtime(__DIR__ . '/enquiry/enquiry.js'); ?>"></script>

</body>

</html>