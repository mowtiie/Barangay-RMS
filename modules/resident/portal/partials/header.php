<?php
/**
 * =====================================================================
 * RESIDENT PORTAL HEADER — modules/resident/portal/partials/header.php
 * =====================================================================
 * The login-gated counterpart to modules/resident/partials/header.php.
 * Reuses the STAFF layout wholesale — same .admin-container / .navbar /
 * .admin-layout / .sidebar / .main-content classes and the same
 * assets/js/ui.js behaviour (initMobileMenu/initSidebarCollapse/
 * initNavGroups all target those classes generically, not admin-only —
 * see includes/resident-sidebar.php's header comment) — instead of
 * building a second dashboard layout from scratch.
 *
 * Every page requiring this MUST have already called
 * require_resident_login() (and require_feature() where relevant)
 * before requiring this file — this header does not gate access itself,
 * same convention as the admin side.
 *
 * The announcements notification bell lives here now (moved out of the
 * public modules/resident/partials/header.php — Phase 16): a resident
 * is logged in on every page that includes this file, so the "is this
 * resident logged in" branch that used to wrap the bell there is gone.
 *
 * No hub/dashboard page requires this with a blank $active — every
 * caller is one of the six service pages, each setting its own key (see
 * includes/resident-sidebar.php's resident_nav_items()). modules/resident/
 * portal/index.php itself is just a redirect to resident_landing_url()
 * now, not a page that renders this header.
 *
 * Expects (all optional):
 *   $page_title  string  — shown in <title>; defaults below
 *   $active      string  — resident_nav_items() key to highlight in the
 *                          sidebar; '' (default) highlights nothing.
 * =====================================================================
 */

$page_title = $page_title ?? 'My Portal — Barangay Balibago';
$active = $active ?? '';

$portal = BASE_URL . '/modules/resident'; // also read by chatbot/widget.php (footer.php)

// Unread-announcements bell — see modules/resident/partials/header.php's
// original comment on last_seen_announcements for the "unread" logic;
// unchanged, just relocated.
$seen_stmt = $pdo->prepare(
    'SELECT last_seen_announcements FROM resident_records WHERE id = ?'
);
$seen_stmt->execute([(int) $_SESSION['user_id']]);
$last_seen = $seen_stmt->fetchColumn() ?: '1970-01-01 00:00:00';

$count_stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM announcements WHERE archive IS NULL AND date_added > ?'
);
$count_stmt->execute([$last_seen]);
$unread_count = (int) $count_stmt->fetchColumn();

$bell_stmt = $pdo->prepare(
    'SELECT id, announcement_title, date_added FROM announcements
     WHERE archive IS NULL ORDER BY date_added DESC LIMIT 5'
);
$bell_stmt->execute();
$bell_announcements = $bell_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($page_title) ?></title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <a href="<?= esc($portal) ?>/index.php" class="navbar-brand">Barangay RMS</a>
            <nav class="navbar-menu">
                <div class="notification-bell"
                     data-seen-url="<?= esc($portal) ?>/announcements-seen.php"
                     data-csrf="<?= esc(generate_csrf_token()) ?>">
                    <button type="button" class="bell-toggle" aria-label="Notifications">
                        &#128276;
                        <?php if ($unread_count > 0): ?>
                            <span class="badge-count"><?= $unread_count > 9 ? '9+' : (int) $unread_count ?></span>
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
                <a href="<?= esc($portal) ?>/profile/index.php" class="navbar-identity"><?= esc($_SESSION['username'] ?? 'Resident') ?></a>
                <a href="<?= esc($portal) ?>/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_resident_sidebar($active); ?>

            <div class="main-content">
                <?php $portal_flash = get_message(); ?>
                <?php if ($portal_flash): ?>
                    <div class="alert alert-<?= esc($portal_flash['type'] ?? 'info') ?>">
                        <?= esc($portal_flash['text']) ?>
                    </div>
                <?php endif; ?>
