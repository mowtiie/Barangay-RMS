<?php
/**
 * =====================================================================
 * RESIDENT PORTAL HEADER — modules/resident/partials/header.php
 * =====================================================================
 * Shared <head> + top navbar for every public-facing page. Include this
 * right after includes/init.php, set $page_title first, and close the
 * page with partials/footer.php.
 *
 * Phase 15: Services and About are no longer their own pages — their
 * content now lives as <section id="services">/<section id="about">
 * on index.php (one scrolling Home page), so the nav links below point
 * at index.php#services / index.php#about instead. services.php and
 * about.php still exist as thin redirects to those anchors (in case
 * anything still links to the old URLs directly) — see those two files.
 * Announcements and Register stay separate pages as before. Login is a
 * modal (partials/login-modal.php, included by footer.php) triggered by
 * the button below instead of a link to login.php — that page still
 * exists and works standalone (it's the actual POST target for the
 * modal's form, and the fallback require_resident_login() redirects to).
 *
 * Deliberately a real PHP include (unlike the admin side, where every
 * page currently inlines its own copy of the sidebar — see the
 * "sidebar sync debt" note in CLAUDE.md / project memory). Five-plus
 * resident pages sharing one nav is exactly the case that debt warns
 * about, so this establishes the include pattern from the start here
 * instead of repeating the copy-paste.
 *
 * PUBLIC pages using this partial do NOT call require_login()/
 * require_role() — Home/Services/About/Announcements are open to
 * everyone per docs/MODULE_SPEC.md 1.1/1.3/1.4. The "logged in as
 * resident" branch below checks the session the way
 * includes/role-guard.php documents a resident session should be set
 * up (user_id + user_access = ROLE_RESIDENT) — see login.php (Phase 6B),
 * which only grants that session to a 'Verified' account.
 *
 * Expects (all optional):
 *   $page_title   string  — shown in <title>; defaults below
 * =====================================================================
 */

$page_title = $page_title ?? 'Barangay Balibago Portal';

// Absolute base for every portal link below. Was relative ("index.php",
// "services.php", ...) which only worked because every page including
// this partial lived directly in modules/resident/. Pages in a
// sub-folder (e.g. modules/resident/document-request/) need these to
// resolve from the portal root, not the current directory — so build
// them from BASE_URL instead.
$portal = BASE_URL . '/modules/resident';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

// -----------------------------------------------------------------
// Unread-announcements bell (resident, logged in, only)
// -----------------------------------------------------------------
// "Unread" = announcements posted after resident_records
// .last_seen_announcements (Phase 9A schema addition — a resident's
// "seen" state persists across devices/sessions now, unlike the earlier
// session-only timestamp this replaced). NULL last_seen = never opened
// the bell → everything counts as unread. Opening the bell POSTs to
// announcements-seen.php, which bumps the column to NOW().
$unread_count = 0;
$bell_announcements = [];
if ($is_resident) {
    $seen_stmt = $pdo->prepare(
        'SELECT last_seen_announcements FROM resident_records WHERE id = ?'
    );
    $seen_stmt->execute([(int)$_SESSION['user_id']]);
    $last_seen = $seen_stmt->fetchColumn() ?: '1970-01-01 00:00:00';

    $count_stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM announcements WHERE archive IS NULL AND date_added > ?'
    );
    $count_stmt->execute([$last_seen]);
    $unread_count = (int)$count_stmt->fetchColumn();

    $bell_stmt = $pdo->prepare(
        'SELECT id, announcement_title, date_added FROM announcements
         WHERE archive IS NULL ORDER BY date_added DESC LIMIT 5'
    );
    $bell_stmt->execute();
    $bell_announcements = $bell_stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($page_title) ?></title>
    <?php theme_boot(); // dark/light before the CSS paints — no flash on navigation ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="resident-container">
        <header class="resident-header">
            <div class="resident-navbar">
                <a href="<?= esc($portal) ?>/index.php" class="resident-navbar-brand">
                    Barangay RMS
                </a>
                <button class="hamburger" aria-label="Toggle menu">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                <nav class="resident-nav-menu">
                    <div class="resident-nav-links">
                        <a href="<?= esc($portal) ?>/index.php">Home</a>
                        <a href="<?= esc($portal) ?>/index.php#services">Services</a>
                        <a href="<?= esc($portal) ?>/announcements.php">Announcements</a>
                        <a href="<?= esc($portal) ?>/index.php#about">About</a>
                    </div>

                    <div class="resident-nav-auth">
                        <?php if ($is_resident): ?>
                            <div class="notification-bell"
                                 data-seen-url="<?= esc($portal) ?>/announcements-seen.php"
                                 data-csrf="<?= esc(generate_csrf_token()) ?>">
                                <button type="button" class="bell-toggle" aria-label="Notifications">
                                    &#128276;
                                    <?php if ($unread_count > 0): ?>
                                        <span class="badge-count"><?= $unread_count > 9 ? '9+' : (int)$unread_count ?></span>
                                    <?php endif; ?>
                                </button>
                                <div class="notification-dropdown">
                                    <div class="notification-dropdown-header">Announcements</div>
                                    <?php if (empty($bell_announcements)): ?>
                                        <p class="notification-empty">No announcements yet.</p>
                                    <?php else: ?>
                                        <?php foreach ($bell_announcements as $ann): ?>
                                            <a href="<?= esc($portal) ?>/announcements.php" class="notification-item">
                                                <div class="notification-item-title"><?= esc($ann['announcement_title']) ?></div>
                                                <div class="notification-item-date"><?= esc(format_date($ann['date_added'], 'M d, Y')) ?></div>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <a href="<?= esc($portal) ?>/announcements.php" class="notification-dropdown-footer">View all announcements</a>
                                </div>
                            </div>
                            <span class="resident-welcome">Hi, <?= esc($_SESSION['username'] ?? 'Resident') ?></span>
                            <a href="<?= esc($portal) ?>/login.php?logout=1" class="btn btn-secondary btn-sm">Log out</a>
                        <?php else: ?>
                            <a href="<?= esc($portal) ?>/register.php" class="btn btn-primary btn-sm">Register</a>
                            <button type="button" class="btn btn-secondary btn-sm" data-login-modal-trigger>Login</button>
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
