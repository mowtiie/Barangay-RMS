<?php
/**
 * Public home page (MODULE_SPEC 1.0, 1.1, 1.4), no login: one scrolling page with the hero, <section
 * id="services"> and <section id="about"> (services.php and about.php are thin redirects to those
 * anchors). Announcements and Register stay separate pages; Login is a modal
 * (partials/login-modal.php, included by footer.php).
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/public-officials.php';

$officials = public_officials($pdo);

// Used for the hero's "Welcome back" line below, and to show the
// services grid's "Login required" tags to guests only.
$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

// Same four cards regardless of login state (2026-09 revision, this used
// to branch on $is_resident: guests saw these four with "Login to Access"
// buttons on the three gated ones, a logged-in resident saw a different
// two-card layout instead ("Go to your Portal" + Verify a Document). Now
// everyone sees the same grid, every card a plain link straight to its
// page. A guest clicking a gated one just hits that page's own
// require_resident_login() and gets bounced to login.php, the same
// guard that already protects it directly, no modal needed here.
//
// PHASE 19: Document Request's own tile now covers tracking too, the
// former "Track Your Request" tile pointed at what's now just a
// redirect stub (document-request/tracker.php), folded into that page's
// own #my-requests section, same merge as Court Reservation/My
// Reservations.
// Absolute, BASE_URL-prefixed hrefs, not relative. This page is also
// require()'d straight from the site root's index.php (see that file's
// header comment) so the browser can be showing "/" while this file
// physically lives at modules/resident/index.php; a relative href like
// '../verify-document.php' would then resolve against "/" instead of
// this file's real directory and 404 (e.g. "/verify-document.php"
// instead of "/modules/verify-document.php").
//
// 'flag'  : the resident e-service flag (Role Permissions 2.8.4). When the
//           Administrator switches it off, the card stays visible but is
//           rendered as "Temporarily unavailable" with no link, instead of
//           sending people into require_feature()'s bounce. null = no flag
//           (Verify a Document is always on).
// 'login' : needs a resident account. Guests see a small "Login required"
//           tag; the page's own require_resident_login() is still the real
//           guard, this is only a heads-up.
// 'icon'  : inner SVG markup (static, trusted, never user data), drawn in
//           a 24x24 stroke-icon box by the loop below.
$services = [
    [
        'icon'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><path d="M14 2v6h6"></path><path d="M8 13h8"></path><path d="M8 17h5"></path>',
        'title' => 'Document Request',
        'desc'  => 'Get a Barangay Clearance, Certificate of Indigency, Certificate of Residency or Barangay ID online, issued right away, and print your own copies.',
        'href'  => BASE_URL . '/modules/resident/document-request/index.php',
        'button' => 'Request a document',
        'flag'  => 'eservice.document_request',
        'login' => true,
    ],
    [
        'icon'  => '<rect x="5" y="3" width="14" height="18" rx="2"></rect><path d="M9 3h6v3H9z"></path><path d="m9 13 2 2 4-4"></path>',
        'title' => 'Census',
        'desc'  => 'Help us keep barangay records accurate and up to date by answering the resident census.',
        'href'  => BASE_URL . '/modules/resident/survey/index.php',
        'button' => 'Take the census',
        'flag'  => 'eservice.survey',
        'login' => true,
    ],
    [
        'icon'  => '<rect x="3" y="4" width="18" height="18" rx="2"></rect><path d="M16 2v4"></path><path d="M8 2v4"></path><path d="M3 10h18"></path><path d="M8 15h2"></path><path d="M14 15h2"></path>',
        'title' => 'Court Reservation',
        'desc'  => 'Reserve the barangay court for your event. See the open dates and book online.',
        'href'  => BASE_URL . '/modules/resident/court-reservation/index.php',
        'button' => 'Reserve the court',
        'flag'  => 'eservice.court_reservation',
        'login' => true,
    ],
    [
        'icon'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path>',
        'title' => 'Verify a Document',
        'desc'  => 'Confirm a released barangay document is genuine, using its QR code or reference code. No account needed.',
        'href'  => BASE_URL . '/modules/verify-document.php',
        'button' => 'Verify a document',
        'flag'  => null,
        'login' => false,
    ],
];

$page_title = 'Barangay Balibago, Lian, Batangas | Online Barangay Services';
$meta_description = 'Request barangay clearance, indigency, residency and ID online, reserve the barangay court, and read announcements from Barangay Balibago, Lian, Batangas.';
require_once __DIR__ . '/../../includes/seo.php';
$json_ld = seo_office_json_ld(); // the barangay hall, from Barangay Settings
$preload_image = BASE_URL . '/assets/images/hero-photo.webp'; // the hero background
require __DIR__ . '/partials/header.php';
?>

<style>
    .hero {
        position: relative;
        /* z-index:0, not just position:relative, is what actually makes
           this establish its OWN stacking context, without an explicit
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
           .resident-content's own padding  .resident-content-inner
           (assets/css/layout.css) caps at max-width:1100px and centers
           itself, so a plain negative-margin-vs-padding trick only
           reached that 1100px column's edge, leaving a visible gray
           gutter on wide screens. The standard break-out-of-a-centered-
           container idiom: shift right by 50% of the (centered, narrow)
           containing block, then pull back left by 50% of the actual
           viewport width, the two don't cancel evenly unless the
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
       horizontal scrollbar to the whole page. Scoped to this page only 
       it's the only one using the full-bleed technique above.
       overflow-x: clip (not hidden) deliberately, setting overflow-x to
       anything but 'visible' while overflow-y is still its default
       'visible' forces the COMPUTED overflow-y to 'auto' too (CSS
       Overflow spec), silently turning body into its own independent
       scroll container. 'clip' is exempt from that coercion (it doesn't
       establish a scrollport the way hidden/auto/scroll do), so
       overflow-y stays genuinely 'visible' and the page keeps one
       single scroll context, which matters here more than most pages,
       since this is now a long scrolling page with in-page #services/
       #about anchor jumps that need a normal, single scroll position. */
    body {
        overflow-x: clip;
        overflow-y: visible;
    }

    /* Deliberately NOT `scroll-behavior: smooth` here, tried it for the
       #services/#about nav jumps, but a FRESH page load with a URL
       fragment (index.php#about clicked from a different page, the
       common case, not just same-page clicks) races the animated scroll
       against the hero photo/layout still settling, and reliably
       overshot past the target section. Plain instant jump (the
       browser default) doesn't have that race, reliability over polish. */
    /* The fade/slide-in itself is the shared .reveal-on-scroll utility
       (assets/css/base.css) now, this class only carries this page's own
       layout (the divider + spacing between sections). */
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
           transparent background at the box boundary  .hero's own
           overflow:hidden then clips it back down to the hero's exact
           size, leaving a clean edge. */
        top: -10px;
        left: -10px;
        right: -10px;
        bottom: -10px;
        background-image: url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg'); /* fallback */
        background-image: image-set(url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.webp') type('image/webp'), url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg') type('image/jpeg'));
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
        /* Even line lengths, so a narrow phone doesn't leave one word
           ("hall") alone on the last line. Ignored by older browsers. */
        text-wrap: balance;
    }

    .hero-actions {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: var(--spacing-12);
        margin-top: var(--spacing-24);
    }

    .hero-actions .btn {
        min-height: 44px;
        padding: 0 var(--spacing-24);
        font-size: var(--font-size-base);
        font-weight: 700;
    }

    .hero-actions .hero-btn-main {
        background: #10b981;
        border-color: #10b981;
        color: #052e1f;
    }

    .hero-actions .hero-btn-line {
        background: transparent;
        border: 1px solid rgba(255, 255, 255, 0.7);
        color: var(--color-white);
    }

    .hero-verify {
        display: inline-flex;
        align-items: center;
        min-height: 44px;
        margin-top: var(--spacing-8);
        color: #bcd3ff;
        font-weight: 600;
        text-decoration: underline;
        text-underline-offset: 3px;
    }

    .hero-description {
        font-size: var(--font-size-large);
        max-width: 600px;
        margin: 0 auto;
        line-height: 1.6;
        opacity: 0.92;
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

        .hero-description {
            font-size: var(--font-size-base);
        }

        .hero-actions .btn {
            width: 100%;
        }
    }

    @media (min-width: 768px) {
        .hero {
            min-height: 450px;
            padding: var(--spacing-48);
            /* .resident-content's own padding-top grows from
               --spacing-24 to --spacing-32 at this same breakpoint
               (assets/css/layout.css), this negative margin has to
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

<?php /* No barangay name here: the top bar right above already says
         "Barangay Balibago" / "Lian, Batangas". The headline says what
         the portal does instead; a logged-in resident gets a personal
         greeting as the headline. Only a guest gets the buttons. */ ?>
<div class="hero">
    <div class="hero-content">
        <?php if ($is_resident): ?>
            <h1>Welcome back, <?= esc($_SESSION['username'] ?? 'Resident') ?></h1>
        <?php else: ?>
            <h1>Barangay services, without the trip to the hall</h1>
        <?php endif; ?>
        <p class="hero-description">
            Request documents, reserve the court, and get community updates,
            online.
        </p>
        <?php if (!$is_resident): ?>
            <div class="hero-actions">
                <a href="<?= esc(BASE_URL) ?>/modules/resident/register.php" class="btn hero-btn-main">Create account</a>
                <a href="<?= esc(BASE_URL) ?>/modules/resident/login-page.php" class="btn hero-btn-line" data-login-modal-trigger>Log in</a>
            </div>
            <a href="<?= esc(BASE_URL) ?>/modules/verify-document.php" class="hero-verify">Verify a document</a>
        <?php endif; ?>
    </div>
</div>

<section id="services" class="home-section reveal-on-scroll">
    <div class="page-header">
        <h2>Our services</h2>
        <p class="text-muted">
            <?= $is_resident
                ? 'Everything you need from the barangay, in one place.'
                : 'Everything you need from the barangay, online. Log in or create an account to get started.' ?>
        </p>
    </div>

    <?php /* Same card family as the About section below (.service-card in
             assets/css/components.css). The title's link is stretched over
             the whole card (::after), so the card is one tap target but a
             screen reader hears just "Document Request, link" rather than
             the whole card's text. */ ?>
    <div class="service-grid">
        <?php foreach ($services as $service): ?>
            <?php $service_on = $service['flag'] === null || feature_enabled($service['flag']); ?>
            <article class="service-card<?= $service_on ? '' : ' service-card--disabled' ?>">
                <div class="service-card-header">
                    <span class="service-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $service['icon'] ?></svg>
                    </span>
                    <h3>
                        <?php if ($service_on): ?>
                            <a href="<?= esc($service['href']) ?>" class="service-card-link"><?= esc($service['title']) ?></a>
                        <?php else: ?>
                            <?= esc($service['title']) ?>
                        <?php endif; ?>
                    </h3>
                </div>

                <?php if (!$service_on): ?>
                    <span class="service-card-tag service-card-tag--off">Temporarily unavailable</span>
                <?php elseif ($service['login'] && !$is_resident): ?>
                    <span class="service-card-tag">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"></rect><path d="M8 11V7a4 4 0 0 1 8 0v4"></path></svg>
                        Login required
                    </span>
                <?php endif; ?>

                <p><?= esc($service['desc']) ?></p>

                <?php if ($service_on): ?>
                    <span class="service-card-cta" aria-hidden="true"><?= esc($service['button']) ?> &rarr;</span>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section id="about" class="home-section reveal-on-scroll">
    <div class="page-header">
        <h2>About <?= esc(BARANGAY_NAME) ?></h2>
        <p class="text-muted">Who we are and who serves you.</p>
    </div>

    <?php /* History, the officials (the Punong Barangay featured), then one card
             for Mission, Vision and the portal. Styles: .about-* in
             assets/css/components.css. Icons are aria-hidden; each heading
             already says what it is. */ ?>
    <div class="about-grid">
        <article class="about-card about-card--wide about-card--prose">
            <div class="about-card-header">
                <span class="about-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z"></path><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z"></path></svg>
                </span>
                <h3>Our history</h3>
            </div>
            <p>
                Barangay Balibago is one of the barangays of the Municipality of
                Lian, in the Province of Batangas. Like many barangays in the
                region, it has grown from a small farming and fishing community
                into an increasingly connected part of the municipality, while
                keeping the close-knit, community-first character that has
                always defined it.
            </p>
            <?php // TODO (content): placeholder, replace with Barangay Balibago's
                  // actual founding history and milestones. Kept out of the page
                  // so residents don't see a "(Placeholder)" note. ?>
        </article>

        <?php if ($officials):
            $featured = $officials[0]['rank'] === 1 ? array_shift($officials) : null; ?>
        <article class="about-card about-card--wide" aria-labelledby="officials-title">
            <div class="about-card-header">
                <span class="about-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                </span>
                <h3 id="officials-title">Your barangay officials</h3>
            </div>
            <?php if ($featured): ?>
                <div class="official-featured">
                    <?php if ($featured['image']): ?>
                        <img class="official-photo official-photo--large" src="<?= esc(BASE_URL . '/uploads/' . $featured['image']) ?>" alt="<?= esc($featured['name']) ?>" width="128" height="128" loading="lazy">
                    <?php else: ?>
                        <span class="official-photo official-photo--large official-photo--initials" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($featured['name'], 0, 1))) ?></span>
                    <?php endif; ?>
                    <span class="official-name official-name--featured"><?= esc($featured['name']) ?></span>
                    <span class="official-position"><?= esc($featured['position']) ?></span>
                </div>
            <?php endif; ?>
            <ul class="official-grid">
                <?php foreach ($officials as $o): ?>
                    <li class="official-card">
                        <?php if ($o['image']): ?>
                            <img class="official-photo" src="<?= esc(BASE_URL . '/uploads/' . $o['image']) ?>" alt="<?= esc($o['name']) ?>" width="96" height="96" loading="lazy">
                        <?php else: ?>
                            <span class="official-photo official-photo--initials" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($o['name'], 0, 1))) ?></span>
                        <?php endif; ?>
                        <span class="official-name"><?= esc($o['name']) ?></span>
                        <span class="official-position"><?= esc($o['position']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
        <?php endif; ?>

        <article class="about-card about-card--wide about-trio">
            <div class="about-trio-item">
                <div class="about-card-header">
                    <span class="about-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><circle cx="12" cy="12" r="6"></circle><circle cx="12" cy="12" r="2"></circle></svg>
                    </span>
                    <h3>Mission</h3>
                </div>
                <p>
                    To deliver responsive, transparent and accessible public
                    service to every resident of <?= esc(BARANGAY_NAME) ?>, safeguarding
                    the welfare of our constituents and promoting the sustainable
                    development of our community.
                </p>
            </div>

            <div class="about-trio-item">
                <div class="about-card-header">
                    <span class="about-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </span>
                    <h3>Vision</h3>
                </div>
                <p>
                    A progressive, peaceful and self-reliant barangay where every
                    resident has access to efficient government services, quality
                    education, a safe environment, and opportunities to thrive.
                </p>
            </div>

            <div class="about-trio-item">
                <div class="about-card-header">
                    <span class="about-card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"></rect><path d="M8 21h8"></path><path d="M12 17v4"></path></svg>
                    </span>
                    <h3>About this portal</h3>
                </div>
                <p>
                    This portal brings the census records and everyday transactions of <?= esc(BARANGAY_NAME) ?> online, so residents
                    can request documents, track applications, take part in the
                    census, reserve the barangay court and read announcements
                    without a trip to the barangay hall for every step.
                </p>
                <p>
                    It was developed as a capstone project by BSIT students of STI
                    College Balayan, with the officials and staff of <?= esc(BARANGAY_NAME) ?>.
                </p>
            </div>
        </article>
    </div>
</section>

<?php require __DIR__ . '/partials/footer.php'; ?>
