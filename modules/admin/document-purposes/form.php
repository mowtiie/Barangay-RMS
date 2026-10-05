<?php
/**
 * =====================================================================
 * ADD / EDIT DOCUMENT PURPOSE  modules/admin/document-purposes/form.php
 * =====================================================================
 * One page for both modes, same as Resident Records:
 *   - no ?id   → add a purpose (POSTs action=add); ?doc=N preselects
 *                the document (the list's Document filter passes it)
 *   - ?id=N    → edit purpose N (POSTs action=edit&id=N)
 *
 * Renders only; every write goes through controller.php. Fields live in
 * _form.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('document_settings.edit');

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM document_purpose WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $purpose = $stmt->fetch();
    if (!$purpose) {
        http_response_code(404);
        die('Purpose not found or already archived.');
    }
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Purpose';
} else {
    $preselect = (int) ($_GET['doc'] ?? 0);
    $purpose = isset($doc_types[$preselect]) ? ['doc_type' => $preselect] : [];
    $form_action = 'controller.php?action=add';
    $heading = 'Add Purpose';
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
            <?php render_admin_sidebar('document_purposes'); ?>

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
