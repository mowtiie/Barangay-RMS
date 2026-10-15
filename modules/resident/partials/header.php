<?php
/**
 * Shared <head> and top navbar for every public page. Include it right after init.php with $page_title
 * set (and $robots = 'noindex, nofollow' on a page that must stay out of search results), and close
 * with partials/footer.php. Optional: $page_title, the share-preview settings listed in
 * includes/seo.php, and $preload_image (URL of a WebP to preload).
 * Public pages do not call require_login(). The logged-in branch is only a name + icon link into the
 * login-gated portal (modules/resident/portal/); Log out lives there. Services and About are sections
 * of index.php (#services, #about); Login is a modal (partials/login-modal.php).
 */

$page_title = $page_title ?? (BARANGAY_NAME . ' Portal');
require_once __DIR__ . '/../../../includes/seo.php';
$meta_description = $meta_description ?? SEO_DEFAULT_DESCRIPTION;
$meta_type = $meta_type ?? 'website';
$canonical = $canonical ?? seo_default_canonical();
$meta_img = seo_image($meta_image ?? null, $meta_image_file ?? null);
$meta_image_alt = $meta_image_alt ?? $page_title;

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
    'faq.php', 'document-guide.php'                => 'faq',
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
    <meta property="og:image:alt" content="<?= esc($meta_image_alt) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= esc($page_title) ?>">
    <meta name="twitter:description" content="<?= esc($meta_description) ?>">
    <meta name="twitter:image" content="<?= esc($meta_img['url']) ?>">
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
    <link rel="apple-touch-icon" href="<?= esc(BASE_URL) ?>/assets/images/icons/icon-192-maskable.png">
    <?php theme_boot(); // dark/light before the CSS paints  no flash on navigation ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="resident-container">
        <header class="resident-header">
            <div class="resident-navbar">
                <?php /* The barangay's name (with Lian), not "Barangay RMS": RMS is
                         the staff-side system name and means nothing to a
                         resident. The "Province of Batangas" line shows from
                         tablet up only (components.css). */ ?>
                <a href="<?= esc($portal) ?>/index.php" class="resident-navbar-brand">
                    <img class="navbar-logo" src="<?= esc(BASE_URL) ?>/assets/images/icons/icon-192.png" alt="" width="40" height="40">
                    <span class="resident-navbar-brand-text">
                        <span class="resident-navbar-brand-name"><?= esc(BARANGAY_NAME) ?></span>
                        <span class="resident-navbar-brand-sub">Province of Batangas</span>
                    </span>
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
                        <a href="<?= esc($portal) ?>/faq.php"<?= $nav_attr('faq') ?>>FAQ</a>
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

        <main class="resident-content" id="main-content" tabindex="-1">
            <div class="resident-content-inner">
                <?php $portal_flash = get_message(); ?>
                <?php if ($portal_flash): ?>
                    <div class="alert alert-<?= esc($portal_flash['type'] ?? 'info') ?>" role="<?= ($portal_flash['type'] ?? '') === 'error' ? 'alert' : 'status' ?>">
                        <?= esc($portal_flash['text']) ?>
                    </div>
                <?php endif; ?>
