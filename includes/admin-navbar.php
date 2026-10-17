<?php
/**
 * The single source of the staff top navbar (brand, notification bell, profile chip, log out, mobile
 * hamburger).
 * Session-driven, so unlike render_admin_sidebar() it takes no active-page key.
 */

require_once __DIR__ . '/staff-notifications.php'; // render_staff_notification_bell()
require_once __DIR__ . '/undo.php'; // render_undo_offer()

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
    <?php render_read_only_banner(); ?>
    <?php render_undo_offer(); ?>
    <?php
}
