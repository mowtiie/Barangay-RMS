<?php
require_once __DIR__ . '/../../../includes/init.php';
require_permission('announcements.edit');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect(BASE_URL . '/modules/admin/announcements/index.php', 'Invalid announcement.', 'error');
}

$stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$announcement = $stmt->fetch();

if (!$announcement) {
    redirect(BASE_URL . '/modules/admin/announcements/index.php', 'Announcement not found or archived.', 'error');
}

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$form_action = 'controller.php?action=edit&id=' . $id;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Announcement — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <span><?= esc($_SESSION['username']) ?></span>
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
                <div class="page-header">
                    <h1>Edit Announcement</h1>
                </div>
                <p><a href="index.php">&larr; Back to list</a></p>

                <?php require __DIR__ . '/_form.php'; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
