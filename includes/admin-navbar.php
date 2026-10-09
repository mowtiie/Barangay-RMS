<?php
/**
 * =====================================================================
 * ADMIN NAVBAR  includes/admin-navbar.php
 * =====================================================================
 * The ONE source of the Record Management System's top navbar  brand,
 * notification bell, profile identity chip, Log out, and the mobile
 * hamburger button. Every admin page calls render_admin_navbar() in
 * place of the copy-pasted <header class="navbar"> block that used to
 * be duplicated across 38 files  the same consolidation
 * includes/admin-sidebar.php already did for the sidebar (that file's
 * own header comment: "used to live in ~40 files"), just applied here
 * later. Landed together with a batch of dedicated QA test accounts
 * (a QA-accounts script, since removed) after a session where testing a
 * mobile navbar change needed a JS runtime workaround specifically
 * because this markup wasn't centralized  see that fix's own commit
 * for the story.
 *
 * Entirely session-driven, no per-page variation, so unlike
 * render_admin_sidebar('<key>') this takes no "active" parameter.
 * =====================================================================
 */

require_once __DIR__ . '/staff-notifications.php'; // render_staff_notification_bell()

function render_admin_navbar(): void
{
    ?>
    <header class="navbar">
        <div class="navbar-brand">Barangay RMS</div>
        <nav class="navbar-menu">
            <?php render_staff_notification_bell(); ?>
            <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
            <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
        </nav>
        <button class="hamburger" aria-label="Toggle menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </header>
    <?php
}
