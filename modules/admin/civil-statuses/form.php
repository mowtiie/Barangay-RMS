<?php
/**
 * Add (no ?id) or edit (?id=N) a civil status. Writes go through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('civil_statuses.edit');

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM civil_statuses WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $reason = $stmt->fetch();
    if (!$reason) {
        http_response_code(404);
        die('Civil status not found or already archived.');
    }
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Civil Status';
} else {
    $reason = [];
    $form_action = 'controller.php?action=add';
    $heading = 'Add Civil Status';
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
    <title><?= esc($heading) ?> | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('civil_statuses'); ?>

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
