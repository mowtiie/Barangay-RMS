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

// PHASE 16: the three login-gated services now live behind a login-gated
// portal (no hub/dashboard page of its own — same convention as the
// staff side, see includes/resident-sidebar.php's resident_landing_url())
// — this array only feeds a READ-ONLY preview here. 'requires_login'
// (all but Verify a Document — the only one of these four that's
// actually public, see modules/verify-document.php) decides whether a
// guest gets a live link or a "Login to access" button that opens the
// login modal instead. A logged-in resident doesn't see this grid at
// all — see the $is_resident branch below, which shows a single
// "Go to your Portal" card plus Verify a Document instead.
//
// PHASE 19: Document Request's own tile now covers tracking too — the
// former "Track Your Request" tile pointed at what's now just a
// redirect stub (document-request/tracker.php), folded into that page's
// own #my-requests section, same merge as Court Reservation/My
// Reservations.
$services = [
    [
        'icon'  => '&#128196;',
        'title' => 'Document Request',
        'desc'  => 'Apply online for a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID — and track every request you\'ve filed, all on the same page.',
        'href'  => 'document-request/index.php',
        'requires_login' => true,
    ],
    [
        'icon'  => '&#128203;',
        'title' => 'Survey',
        'desc'  => 'Help us keep barangay records accurate and up to date by answering the resident survey.',
        'href'  => 'survey/index.php',
        'requires_login' => true,
    ],
    [
        'icon'  => '&#127967;',
        'title' => 'Court Reservation',
        'desc'  => 'Reserve the barangay court/hall for your event — see open dates and submit a request.',
        'href'  => 'court-reservation/index.php',
        'requires_login' => true,
    ],
    [
        'icon'  => '&#9989;',
        'title' => 'Verify a Document',
        'desc'  => 'Confirm a released barangay document is genuine using its QR code or reference code.',
        'href'  => '../verify-document.php',
        'button' => 'Verify Document',
        'requires_login' => false,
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
        opacity: 0;
        transform: translateY(24px);
        transition: opacity 0.6s ease, transform 0.6s ease;
    }

    .home-section:first-of-type {
        margin-top: 0;
    }

    .home-section.is-visible {
        opacity: 1;
        transform: translateY(0);
    }

    @media (prefers-reduced-motion: reduce) {
        .home-section {
            opacity: 1;
            transform: none;
            transition: none;
        }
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
        max-width: 760px;
    }

    .hero h1 {
        font-size: var(--font-size-2xl);
        font-weight: 800;
        letter-spacing: -0.5px;
        margin: 0 0 var(--spacing-12) 0;
        line-height: 1.15;
    }

    .hero-subtitle {
        font-size: var(--font-size-large);
        font-weight: var(--font-weight-bold);
        letter-spacing: 0.3px;
        margin: 0 0 var(--spacing-24) 0;
        opacity: 0.95;
    }

    .hero-description {
        font-size: var(--font-size-large);
        max-width: 600px;
        margin: 0 auto var(--spacing-32) auto;
        line-height: 1.6;
        opacity: 0.92;
    }

    .hero-welcome {
        font-size: var(--font-size-base);
        margin: 0 0 var(--spacing-32) 0;
        opacity: 0.9;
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
    }

    @media (min-width: 768px) {
        .hero {
            min-height: 450px;
            padding: var(--spacing-48);
            /* .resident-content's own padding-top grows from
               --spacing-24 to --spacing-32 at this same breakpoint
               (assets/css/layout.css) — this negative margin has to
               grow to match, or the cancellation is short by the
               8px difference, leaving a visible gap between the navbar
               and the hero photo. */
            margin-top: calc(-1 * var(--spacing-32));
        }

        .hero h1 {
            font-size: 48px;
            letter-spacing: -1px;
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

    </div>
</div>

<section id="services" class="home-section">
    <?php if ($is_resident): ?>
        <div class="page-header">
            <h2>Our E-Services</h2>
            <p class="text-muted">Everything you need from the barangay, in your Portal.</p>
        </div>

        <div class="grid grid-cols-2">
            <div class="card feature-card">
                <div class="card-body">
                    <div class="feature-card-icon">&#128203;</div>
                    <h3>Your Portal</h3>
                    <p>Document requests, tracking, the survey, and court reservations — all in one place.</p>
                    <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-primary">Go to your Portal</a>
                </div>
            </div>
            <div class="card feature-card">
                <div class="card-body">
                    <div class="feature-card-icon">&#9989;</div>
                    <h3>Verify a Document</h3>
                    <p>Confirm a released barangay document is genuine using its QR code or reference code.</p>
                    <a href="../verify-document.php" class="btn btn-primary">Verify Document</a>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="page-header">
            <h2>Our E-Services</h2>
            <p class="text-muted">Everything you need from the barangay, available online — log in or register to get started.</p>
        </div>

        <div class="grid grid-cols-2">
            <?php foreach ($services as $service): ?>
                <div class="card feature-card">
                    <div class="card-body">
                        <div class="feature-card-icon"><?= $service['icon'] ?></div>
                        <h3><?= esc($service['title']) ?></h3>
                        <p><?= esc($service['desc']) ?></p>
                        <?php if ($service['requires_login']): ?>
                            <button type="button" class="btn btn-primary" data-login-modal-trigger>Login to Access</button>
                        <?php else: ?>
                            <a href="<?= esc($service['href']) ?>" class="btn btn-primary"><?= esc($service['button'] ?? 'Get Started') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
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
