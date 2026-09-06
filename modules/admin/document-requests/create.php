<?php
/**
 * =====================================================================
 * ADD WALK-IN DOCUMENT REQUEST — modules/admin/document-requests/create.php
 * =====================================================================
 * Staff-entered request for a resident who came to the barangay hall in
 * person and has no portal account (MODULE_SPEC.md 2.3). Renders the
 * form; the actual INSERT happens in controller.php?action=add.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_permission('document_requests.add');

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$form_action = 'controller.php?action=add';

$doc_types = [];
foreach ($pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id') as $row) {
    $doc_types[(int) $row['id']] = $row['doctype_name'];
}
$payment_types = [];
foreach ($pdo->query('SELECT id, type_name FROM payment_type ORDER BY id') as $row) {
    $payment_types[(int) $row['id']] = $row['type_name'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Walk-in Request — Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('document_requests'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Add Walk-in Request</h1>
                </div>
                <p><a href="index.php">&larr; Back to queue</a></p>

                <?php require __DIR__ . '/_form.php'; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
