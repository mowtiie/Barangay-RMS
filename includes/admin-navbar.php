<?php
/**
 * The single source of the staff top navbar (seal and barangay name like the resident bar, notification bell,
 * profile chip, log out, mobile hamburger).
 * Session-driven, so unlike render_admin_sidebar() it takes no active-page key.
 */

require_once __DIR__ . '/staff-notifications.php'; // render_staff_notification_bell()
require_once __DIR__ . '/undo.php'; // render_undo_offer()

function render_admin_navbar(): void
{
    ?>
    <header class="navbar navbar--staff">
        <a href="<?= esc(admin_landing_url()) ?>" class="resident-navbar-brand">
            <img class="navbar-logo" src="<?= esc(BASE_URL) ?>/assets/images/icons/icon-192.png" alt="" width="40" height="40">
            <span class="resident-navbar-brand-text">
                <span class="resident-navbar-brand-name"><?= esc(BARANGAY_NAME) ?></span>
                <span class="resident-navbar-brand-sub">Records Management System</span>
            </span>
        </a>
        <nav class="navbar-menu">
            <?php render_staff_notification_bell(); ?>
            <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
            <a href="<?= esc(logout_url('staff')) ?>">Log out</a>
        </nav>
        <button class="hamburger" aria-label="Toggle menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </header>
    <?php render_undo_offer(); ?>
    <?php
}
