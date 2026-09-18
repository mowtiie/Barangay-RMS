<?php
/**
 * =====================================================================
 * NEW / EDIT ANNOUNCEMENT — modules/admin/announcements/form.php
 * =====================================================================
 * One page for both: no ?id → new announcement; ?id=N → edit N. Only
 * displays the form; every write goes through controller.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

require_permission($editing ? 'announcements.edit' : 'announcements.add');

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $announcement = $stmt->fetch();
    if (!$announcement) {
        redirect(BASE_URL . '/modules/admin/announcements/index.php', 'Announcement not found or archived.', 'error');
    }
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Announcement';
} else {
    $announcement = [];
    $form_action = 'controller.php?action=add';
    $heading = 'New Announcement';
}

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($heading) ?> — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <!-- Rich-text editor for announcement_desc (docs/ANNOUNCEMENTS_FORMATTING_PLAN.md) — self-hosted, no CDN, so it still works if the venue's internet drops. -->
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/vendor/quill.snow.min.css">
</head>
<body>
    <div class="admin-container">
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

        <div class="admin-layout">
            <?php render_admin_sidebar('announcements'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to list</a></p>

                <div class="page-header">
                    <h1><?= esc($heading) ?></h1>
                </div>

                <?php require __DIR__ . '/_form.php'; ?>
            </div>
        </div>
    </div>

    <!-- Loaded before ui.js so window.Quill exists when initAnnouncementEditor() (called from initUI()) runs. -->
    <script src="<?= esc(BASE_URL) ?>/assets/js/vendor/quill.min.js"></script>
    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
