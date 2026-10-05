<?php
/**
 * =====================================================================
 * RESIDENT PORTAL HEADER  modules/resident/partials/header.php
 * =====================================================================
 * Shared <head> + top navbar for every public-facing page. Include this
 * right after includes/init.php, set $page_title first, and close the
 * page with partials/footer.php. A page that must stay out of search
 * results sets $robots = 'noindex, nofollow' before including this.
 *
 * Phase 15: Services and About are no longer their own pages  their
 * content now lives as <section id="services">/<section id="about">
 * on index.php (one scrolling Home page), so the nav links below point
 * at index.php#services / index.php#about instead. services.php and
 * about.php still exist as thin redirects to those anchors (in case
 * anything still links to the old URLs directly)  see those two files.
 * Announcements and Register stay separate pages as before. Login is a
 * modal (partials/login-modal.php, included by footer.php) triggered by
 * the button below instead of a link to login.php  that page still
 * exists and works standalone (it's the actual POST target for the
 * modal's form, and the fallback require_resident_login() redirects to).
 *
 * Deliberately a real PHP include (unlike the admin side, where every
 * page currently inlines its own copy of the sidebar  see the
 * "sidebar sync debt" note in CLAUDE.md / project memory). Five-plus
 * resident pages sharing one nav is exactly the case that debt warns
 * about, so this establishes the include pattern from the start here
 * instead of repeating the copy-paste.
 *
 * PUBLIC pages using this partial do NOT call require_login()/
 * require_role()  Home/Services/About/Announcements are open to
 * everyone per docs/MODULE_SPEC.md 1.1/1.3/1.4. The "logged in as
 * resident" branch below checks the session the way
 * includes/role-guard.php documents a resident session should be set
 * up (user_id + user_access = ROLE_RESIDENT)  see login.php (Phase 6B),
 * which only grants that session to a 'Verified' account.
 *
 * PHASE 16: the logged-in-resident branch of the auth area is now just
 * a name + icon link into the login-gated portal
 * (modules/resident/portal/)  the four e-services, the notification
 * bell, and Log out all moved there (see includes/resident-sidebar.php
 * and modules/resident/portal/partials/header.php). This public header
 * never shows Log out itself; a resident who wants to log out clicks
 * through to the portal first, same as reaching any other portal page.
 *
 * Expects (all optional):
 *   $page_title   string   shown in <title>; defaults below
 *   plus the search/share-preview settings listed in includes/seo.php
 *   ($meta_description, $meta_image, $meta_type, $canonical, $robots,
 *   $json_ld), and $preload_image (URL of a WebP to preload).
 * =====================================================================
 */

$page_title = $page_title ?? (BARANGAY_NAME . ' Portal');
require_once __DIR__ . '/../../../includes/seo.php';
$meta_description = $meta_description ?? SEO_DEFAULT_DESCRIPTION;
$meta_type = $meta_type ?? 'website';
$canonical = $canonical ?? seo_default_canonical();
$meta_img = seo_image($meta_image ?? null);

// Absolute base for every portal link below. Was relative ("index.php",
// "services.php", ...) which only worked because every page including
// this partial lived directly in modules/resident/. Pages in a
// sub-folder (e.g. modules/resident/document-request/) need these to
// resolve from the portal root, not the current directory  so build
// them from BASE_URL instead.
$portal = BASE_URL . '/modules/resident';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

// Which nav link is "you are here" (highlighted + aria-current="page").
// Services and About are anchors on the Home page, so the Home page
// itself only ever marks Home. SCRIPT_NAME, not __FILE__: the site
// root's index.php require()s modules/resident/index.php, and both are
// named index.php anyway.
$nav_script  = basename($_SERVER['SCRIPT_NAME'] ?? '');
$nav_current = match ($nav_script) {
    'index.php'                                    => 'home',
    'announcements.php', 'announcements-view.php' => 'announcements',
    default                                        => '',
};
$nav_attr = static fn (string $key): string =>
    $key === $nav_current ? ' class="is-current" aria-current="page"' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($page_title) ?></title>
    <meta name="description" content="<?= esc($meta_description) ?>">
    <?php if (!empty($robots)): // e.g. 'noindex, nofollow' for a page that shows personal data ?>
    <meta name="robots" content="<?= esc($robots) ?>">
    <?php else: ?>
    <link rel="canonical" href="<?= esc($canonical) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="<?= esc(SEO_SITE_NAME) ?>">
    <meta property="og:locale" content="en_PH">
    <meta property="og:type" content="<?= esc($meta_type) ?>">
    <meta property="og:title" content="<?= esc($page_title) ?>">
    <meta property="og:description" content="<?= esc($meta_description) ?>">
    <meta property="og:url" content="<?= esc($canonical) ?>">
    <meta property="og:image" content="<?= esc($meta_img['url']) ?>">
    <?php if ($meta_img['size']): ?>
    <meta property="og:image:width" content="<?= (int) $meta_img['size'][0] ?>">
    <meta property="og:image:height" content="<?= (int) $meta_img['size'][1] ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <?php if ($gsv = seo_google_verification()): ?>
    <meta name="google-site-verification" content="<?= esc($gsv) ?>">
    <?php endif; ?>
    <?php if (!empty($json_ld) && empty($robots)) { echo seo_json_ld_tag($json_ld), "\n"; } ?>
    <link rel="alternate" type="application/rss+xml" title="<?= esc(BARANGAY_NAME) ?> Announcements" href="<?= esc(BASE_URL) ?>/modules/resident/announcements-feed.php">
    <?php if (!empty($preload_image)): // the page's big above-the-fold picture ?>
    <link rel="preload" as="image" href="<?= esc($preload_image) ?>" type="image/webp" fetchpriority="high">
    <?php endif; ?>
    <link rel="manifest" href="<?= esc(BASE_URL) ?>/manifest.php">
    <meta name="theme-color" content="#1e3a8a">
    <link rel="icon" type="image/png" href="<?= esc(BASE_URL) ?>/assets/images/icons/icon-192.png">
    <link rel="apple-touch-icon" href="<?= esc(BASE_URL) ?>/assets/images/icons/icon-192.png">
    <?php theme_boot(); // dark/light before the CSS paints  no flash on navigation ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="resident-container">
        <header class="resident-header">
            <div class="resident-navbar">
                <?php /* The barangay's name (with Lian), not "Barangay RMS": RMS is
                         the staff-side system name and means nothing to a
                         resident. The "Province of Batangas" line shows from
                         tablet up only (components.css). */ ?>
                <a href="<?= esc($portal) ?>/index.php" class="resident-navbar-brand">
                    <span class="resident-navbar-brand-name"><?= esc(BARANGAY_NAME) ?></span>
                    <span class="resident-navbar-brand-sub">Province of Batangas</span>
                </a>
                <button type="button" class="hamburger" aria-label="Menu" aria-expanded="false" aria-controls="resident-nav-menu">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                <nav class="resident-nav-menu" id="resident-nav-menu" aria-label="Main">
                    <div class="resident-nav-links">
                        <a href="<?= esc($portal) ?>/index.php"<?= $nav_attr('home') ?>>Home</a>
                        <a href="<?= esc($portal) ?>/index.php#services">Services</a>
                        <a href="<?= esc($portal) ?>/announcements.php"<?= $nav_attr('announcements') ?>>Announcements</a>
                        <a href="<?= esc($portal) ?>/index.php#about">About</a>
                    </div>

                    <div class="resident-nav-auth">
                        <?php if ($is_resident): ?>
                            <div class="profile-menu">
                                <?php /* A real link now (was a <button>): on mobile it just
                                         navigates to Profile directly (see initProfileMenu()
                                         in ui.js, which skips preventDefault below the mobile
                                         breakpoint)  the dropdown's own "Profile" link below
                                         is redundant there and hidden by CSS, same route,
                                         one tap instead of two. Desktop is unchanged: the
                                         click is still prevented there and toggles the
                                         dropdown open/closed as before, which is why the
                                         dropdown keeps its "Profile" link for that case. */ ?>
                                <a href="<?= esc($portal) ?>/profile/index.php" class="resident-profile-link profile-menu-toggle" aria-haspopup="true" aria-expanded="false">
                                    <span class="resident-profile-link__icon" aria-hidden="true"></span>
                                    <?= esc($_SESSION['username'] ?? 'Resident') ?>
                                </a>
                                <div class="profile-dropdown">
                                    <a href="<?= esc($portal) ?>/profile/index.php">Profile</a>
                                    <a href="<?= esc($portal) ?>/login.php?logout=1">Log out</a>
                                </div>
                            </div>
                        <?php else: ?>
                            <a href="<?= esc($portal) ?>/register.php" class="btn btn-primary btn-sm">Register</a>
                            <a href="<?= esc($portal) ?>/login-page.php" class="btn btn-secondary btn-sm" data-login-modal-trigger>Login</a>
                        <?php endif; ?>
                    </div>
                </nav>
            </div>
        </header>

        <main class="resident-content">
            <div class="resident-content-inner">
                <?php $portal_flash = get_message(); ?>
                <?php if ($portal_flash): ?>
                    <div class="alert alert-<?= esc($portal_flash['type'] ?? 'info') ?>">
                        <?= esc($portal_flash['text']) ?>
                    </div>
                <?php endif; ?>
