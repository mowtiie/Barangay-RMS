<?php
/**
 * Add (no ?id) or edit (?id=N) a religion. Writes go through controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('religions.edit');

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM religions WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $reason = $stmt->fetch();
    if (!$reason) {
        http_response_code(404);
        die('Religion not found or already archived.');
    }
    $uses_stmt = $pdo->prepare(
        "SELECT (SELECT COUNT(*) FROM resident_records WHERE religion = :r AND archive IS NULL)
              + (SELECT COUNT(*) FROM officials_staffs WHERE religion = :r2 AND archive IS NULL)
              + (SELECT COUNT(*) FROM survey_submissions WHERE verification_status = 'Pending'
                  AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.religion')) = :r3)"
    );
    $uses_stmt->execute(['r' => $reason['label'], 'r2' => $reason['label'], 'r3' => $reason['label']]);
    $uses = (int) $uses_stmt->fetchColumn();
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Religion';
} else {
    $reason = [];
    $form_action = 'controller.php?action=add';
    $heading = 'Add Religion';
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
            <?php render_admin_sidebar('religions'); ?>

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
