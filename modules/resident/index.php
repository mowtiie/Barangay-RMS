<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — HOME — modules/resident/index.php
 * =====================================================================
 * Public landing page (MODULE_SPEC.md 1.0/1.1/1.4). No login required to
 * view. One scrolling page (Phase 15): hero, then <section id="services">
 * (formerly its own services.php) and <section id="about"> (formerly
 * about.php) further down — the nav's Services/About links now point at
 * index.php#services / index.php#about instead of separate pages (see
 * partials/header.php's header comment for the full rationale, and
 * services.php/about.php, now thin redirects to those anchors for
 * anything still linking to the old URLs). Announcements and Register
 * stay separate pages; Login is a modal (partials/login-modal.php,
 * included by footer.php) instead of a page nav would otherwise link to.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php'; // barangay_setting() — About section's Contact Us

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

// Same $services list services.php used to render on its own page — see
// that file's former header comment (now just a redirect stub) for the
// 'flag'/'button' key meanings.
$services = [
    [
        'icon'  => '&#128196;',
        'title' => 'Document Request',
        'desc'  => 'Apply online for a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID.',
        'href'  => 'document-request/index.php',
        'flag'  => 'eservice.document_request',
    ],
    [
        'icon'  => '&#128269;',
        'title' => 'Track Your Request',
        'desc'  => 'Check the status of a document request you\'ve already filed using its reference code.',
        'href'  => 'document-request/tracker.php',
        'button' => 'Track Request',
    ],
    [
        'icon'  => '&#128203;',
        'title' => 'Survey',
        'desc'  => 'Help us keep barangay records accurate and up to date by answering the resident survey.',
        'href'  => 'survey/index.php',
        'flag'  => 'eservice.survey',
    ],
    [
        'icon'  => '&#127967;',
        'title' => 'Court Reservation',
        'desc'  => 'Reserve the barangay court/hall for your event — see open dates and submit a request.',
        'href'  => 'court-reservation/index.php',
        'flag'  => 'eservice.court_reservation',
    ],
    [
        'icon'  => '&#9989;',
        'title' => 'Verify a Document',
        'desc'  => 'Confirm a released barangay document is genuine using its QR code or reference code.',
        'href'  => '../verify-document.php',
        'button' => 'Verify Document',
    ],
];

$page_title = 'Barangay Balibago — Home';
require __DIR__ . '/partials/header.php';
?>

<style>
    .hero {
        position: relative;
        /* z-index:0, not just position:relative, is what actually makes
           this establish its OWN stacking context — without an explicit
           z-index here (auto doesn't count), the ::before/::after below
           (z-index:-1) escape .hero entirely and paint behind
           .resident-content's own opaque background instead of just
           behind .hero-content, which is the "washed out, background
           barely visible" bug this fixes. */
        z-index: 0;
        padding: var(--spacing-48) var(--spacing-24);
        min-height: 400px;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        color: var(--color-white);
        overflow: hidden;
        margin-top: calc(-1 * var(--spacing-24));
        /* Full-bleed to the actual browser viewport, not just out of
           .resident-content's own padding — .resident-content-inner
           (assets/css/layout.css) caps at max-width:1100px and centers
           itself, so a plain negative-margin-vs-padding trick only
           reached that 1100px column's edge, leaving a visible gray
           gutter on wide screens. The standard break-out-of-a-centered-
           container idiom: shift right by 50% of the (centered, narrow)
           containing block, then pull back left by 50% of the actual
           viewport width — the two don't cancel evenly unless the
           container really does span the full viewport, which is
           exactly the point: the mismatch is what pushes this out to
           the true edges regardless of how the ancestor is constrained. */
        width: 100vw;
        left: 50%;
        right: 50%;
        margin-left: -50vw;
        margin-right: -50vw;
    }

    /* width:100vw can be slightly wider than the visible viewport when a
       vertical scrollbar is present (vw includes the scrollbar's own
       width in most browsers), which would otherwise add an unwanted
       horizontal scrollbar to the whole page. Scoped to this page only —
       it's the only one using the full-bleed technique above.
       overflow-x: clip (not hidden) deliberately — setting overflow-x to
       anything but 'visible' while overflow-y is still its default
       'visible' forces the COMPUTED overflow-y to 'auto' too (CSS
       Overflow spec), silently turning body into its own independent
       scroll container. 'clip' is exempt from that coercion (it doesn't
       establish a scrollport the way hidden/auto/scroll do), so
       overflow-y stays genuinely 'visible' and the page keeps one
       single scroll context — which matters here more than most pages,
       since this is now a long scrolling page with in-page #services/
       #about anchor jumps that need a normal, single scroll position. */
    body {
        overflow-x: clip;
        overflow-y: visible;
    }

    /* Deliberately NOT `scroll-behavior: smooth` here — tried it for the
       #services/#about nav jumps, but a FRESH page load with a URL
       fragment (index.php#about clicked from a different page, the
       common case, not just same-page clicks) races the animated scroll
       against the hero photo/layout still settling, and reliably
       overshot past the target section. Plain instant jump (the
       browser default) doesn't have that race — reliability over polish. */
    .home-section {
        padding-top: var(--spacing-48);
        margin-top: var(--spacing-24);
        border-top: 1px solid var(--color-border);
    }

    .home-section:first-of-type {
        margin-top: 0;
    }

    .hero::before {
        content: '';
        position: absolute;
        /* Slightly oversized + centered so the blur below (which softens
           this layer's own edges) never reveals a sliver of .hero's own
           transparent background at the box boundary — .hero's own
           overflow:hidden then clips it back down to the hero's exact
           size, leaving a clean edge. */
        top: -10px;
        left: -10px;
        right: -10px;
        bottom: -10px;
        background-image: url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg');
        background-size: cover;
        background-position: center;
        filter: blur(4px);
        z-index: -1;
    }

    .hero::after {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: linear-gradient(rgba(30, 58, 138, 0.55), rgba(30, 58, 138, 0.55));
        z-index: -1;
    }

    .hero-content {
        position: relative;
        z-index: 1;
        max-width: 700px;
    }

    .hero h1 {
        font-size: var(--font-size-2xl);
        font-weight: var(--font-weight-bold);
        margin: 0 0 var(--spacing-8) 0;
        line-height: var(--line-height-heading);
    }

    .hero-subtitle {
        font-size: var(--font-size-large);
        margin: 0 0 var(--spacing-24) 0;
        opacity: 0.95;
    }

    .hero-description {
        font-size: var(--font-size-base);
        margin: 0 0 var(--spacing-32) 0;
        line-height: var(--line-height-base);
        opacity: 0.9;
    }

    .hero-welcome {
        font-size: var(--font-size-base);
        margin: 0 0 var(--spacing-32) 0;
        opacity: 0.9;
    }

    .hero-actions {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-12);
        align-items: center;
    }

    .hero-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: var(--spacing-12) var(--spacing-24);
        border-radius: var(--border-radius-md);
        font-weight: var(--font-weight-bold);
        text-decoration: none;
        transition: all 0.2s ease;
        cursor: pointer;
        border: none;
        font-family: var(--font-family);
        font-size: var(--font-size-base);
    }

    .hero-btn-secondary {
        background-color: var(--color-white);
        color: var(--color-primary);
        border: 2px solid var(--color-white);
    }

    .hero-btn-secondary:hover {
        background-color: rgba(255, 255, 255, 0.9);
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    /* Dark mode: a touch darker overlay, same two-selector convention
       base.css itself uses (an explicit dark choice, or an unset one
       following the OS). */
    :root[data-theme="dark"] .hero::after {
        background: linear-gradient(rgba(15, 23, 42, 0.65), rgba(15, 23, 42, 0.65));
    }

    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]):not([data-theme="dark"]) .hero::after {
            background: linear-gradient(rgba(15, 23, 42, 0.65), rgba(15, 23, 42, 0.65));
        }
    }

    @media (max-width: 480px) {
        .hero {
            padding: var(--spacing-32) var(--spacing-16);
            min-height: 300px;
        }

        .hero h1 {
            font-size: var(--font-size-xl);
        }

        .hero-subtitle {
            font-size: var(--font-size-base);
        }

        .hero-description {
            font-size: var(--font-size-base);
        }

        .hero-actions {
            flex-direction: column;
        }

        .hero-btn {
            width: 100%;
        }
    }

    @media (min-width: 768px) {
        .hero {
            min-height: 450px;
            padding: var(--spacing-48);
        }

        .hero h1 {
            font-size: 42px;
        }

        .hero-actions {
            flex-direction: row;
            justify-content: center;
        }

        .hero-btn {
            width: auto;
        }
    }
</style>

<div class="hero">
    <div class="hero-content">
        <h1>Barangay Balibago</h1>
        <p class="hero-subtitle">Lian, Batangas</p>
        <p class="hero-description">
            Welcome to the Barangay Balibago E-Services Portal — request
            documents, track your applications, reserve the barangay court,
            and stay updated on community announcements, all in one place.
        </p>

        <?php if ($is_resident): ?>
            <p class="hero-welcome">
                Welcome back, <strong><?= esc($_SESSION['username'] ?? 'Resident') ?></strong>!
            </p>
        <?php endif; ?>

        <?php if (!$is_resident): ?>
            <div class="hero-actions">
                <a href="<?= esc(BASE_URL) ?>/modules/resident/register.php" class="hero-btn hero-btn-secondary">
                    Create an Account
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<section id="services" class="home-section">
    <div class="page-header">
        <h2>Our E-Services</h2>
        <p class="text-muted">Everything you need from the barangay, available online.</p>
    </div>

    <div class="grid grid-cols-2">
        <?php foreach ($services as $service): ?>
            <?php $available = empty($service['flag']) || feature_enabled($service['flag']); ?>
            <div class="card feature-card">
                <div class="card-body">
                    <div class="feature-card-icon"><?= $service['icon'] ?></div>
                    <h3><?= esc($service['title']) ?></h3>
                    <p><?= esc($service['desc']) ?></p>
                    <?php if ($available): ?>
                        <a href="<?= esc($service['href']) ?>" class="btn btn-primary"><?= esc($service['button'] ?? 'Get Started') ?></a>
                    <?php else: ?>
                        <button class="btn btn-secondary" disabled>Temporarily unavailable</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section id="about" class="home-section">
    <div class="page-header">
        <h2>About Barangay Balibago</h2>
        <p class="text-muted">Lian, Batangas</p>
    </div>

    <div class="section">
        <h3>Our History</h3>
        <p>
            Barangay Balibago is one of the barangays of the Municipality of
            Lian, in the Province of Batangas. Like many barangays in the
            region, it has grown from a small farming and fishing community
            into an increasingly connected part of the municipality, while
            keeping the close-knit, community-first character that has
            always defined it.
        </p>
        <p>
            <em>(Placeholder — replace with Barangay Balibago's actual
            founding history and milestones.)</em>
        </p>
    </div>

    <div class="section">
        <h3>Mission</h3>
        <p>
            To deliver responsive, transparent, and accessible public
            service to every resident of Barangay Balibago — safeguarding
            the welfare of our constituents and promoting the sustainable
            development of our community.
        </p>
    </div>

    <div class="section">
        <h3>Vision</h3>
        <p>
            A progressive, peaceful, and self-reliant barangay where every
            resident has access to efficient government services, quality
            education, a safe environment, and opportunities to thrive.
        </p>
    </div>

    <div class="section">
        <h3>About This Portal</h3>
        <p>
            This E-Services Portal was built to bring Barangay Balibago's
            census records and everyday transactions online — so residents
            can request documents, track applications, take part in the
            community survey, reserve the barangay court, and stay informed
            through announcements, without needing to make a trip to the
            barangay hall for every step.
        </p>
        <p>
            It was developed as a capstone project by BSIT students of STI
            College Balayan, in partnership with the officials and staff of
            Barangay Balibago.
        </p>
    </div>

    <div class="section">
        <h3>Contact Us</h3>
        <p><?= esc(barangay_setting('contact_address')) ?></p>
        <p>Phone: <?= esc(barangay_setting('contact_phone')) ?></p>
        <p>Email: <?= esc(barangay_setting('contact_email')) ?></p>
    </div>
</section>

<?php require __DIR__ . '/partials/footer.php'; ?>
