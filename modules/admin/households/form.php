<?php
/**
 * =====================================================================
 * ADD / EDIT HOUSEHOLD — modules/admin/households/form.php
 * =====================================================================
 * One page for both: no ?id → add; ?id=N → edit household N. Only
 * displays the form; every write goes through controller.php. Same
 * pattern as Resident Records (see residents/controller.php).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

require_permission($editing ? 'households.edit' : 'households.add');

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $household = $stmt->fetch();
    if (!$household) {
        http_response_code(404);
        die('Household not found or already archived.');
    }
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Household: ' . $household['household_number'];
} else {
    $household = [];
    $form_action = 'controller.php?action=add';
    $heading = 'Add Household';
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
            <?php render_admin_sidebar('households'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to list</a></p>

                <div class="page-header">
                    <h1><?= esc($heading) ?></h1>
                </div>

                <?php require __DIR__ . '/_form.php'; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
