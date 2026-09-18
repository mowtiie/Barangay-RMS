<?php
/**
 * =====================================================================
 * ADD WALK-IN / EDIT DOCUMENT REQUEST — modules/admin/document-requests/form.php
 * =====================================================================
 * One page for both:
 *   - no ?id → add a walk-in request (staff-entered, for a resident with
 *     no portal account — MODULE_SPEC.md 2.3)
 *   - ?id=N  → fix applicant details / purpose / payment on request N,
 *     as long as it hasn't been released yet (a Completed request has a
 *     QR-verified document issued against its data, so editing is
 *     blocked — the controller re-checks; this page just hides the form).
 *
 * Renders only; the INSERT/UPDATE happens in controller.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

require_permission($editing ? 'document_requests.edit' : 'document_requests.add');

$is_completed = false;
if ($editing) {
    $stmt = $pdo->prepare(
        'SELECT dr.*, drs.status_name
         FROM document_request dr
         JOIN document_request_status drs ON dr.docreq_status = drs.id
         WHERE dr.id = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$id]);
    $request = $stmt->fetch();
    if (!$request) {
        http_response_code(404);
        die('Document request not found or archived.');
    }
    $is_completed = $request['status_name'] === DOCREQ_STATUS_COMPLETED;
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Request ' . $request['ref_code'];
    $back = ['href' => 'view.php?id=' . $id, 'label' => '&larr; Back to request'];
} else {
    $request = [];
    $form_action = 'controller.php?action=add';
    $heading = 'Add Walk-in Request';
    $back = ['href' => 'index.php', 'label' => '&larr; Back to queue'];
}

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

// docs/WALKIN_DOCUMENT_FEE_PLAN.md — true for a brand-new walk-in (this
// form's own add mode never creates an online request) and for editing
// an EXISTING walk-in; false only when editing a request a resident
// submitted through the portal (resident_id is permanent once set,
// handle_edit() in controller.php never touches it).
$is_walkin = !$editing || $request['resident_id'] === null;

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
            <?php render_admin_sidebar('document_requests'); ?>

            <div class="main-content">
                <p><a href="<?= esc($back['href']) ?>" class="back-link"><?= $back['label'] ?></a></p>

                <div class="page-header">
                    <h1><?= esc($heading) ?></h1>
                </div>

                <?php if ($is_completed): ?>
                    <div class="alert alert-error">
                        This request is already <strong>Completed</strong> — a verified document has been
                        issued against these details, so they can no longer be edited. Archive it and create
                        a corrected request if something is wrong.
                    </div>
                <?php else: ?>
                    <?php require __DIR__ . '/_form.php'; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
