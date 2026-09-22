<?php
/**
 * =====================================================================
 * ADD / EDIT RESIDENT  modules/admin/residents/form.php
 * =====================================================================
 * One page for both modes:
 *   - no ?id      → add a resident (blank form, POSTs action=add)
 *   - ?id=N       → edit resident N (pre-filled, POSTs action=edit&id=N)
 *
 * This page only RENDERS the form  every write goes through
 * controller.php (see its top comment for why the two are split). The
 * fields themselves live in the shared _form.php partial.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;

// Add and edit are gated separately (CLAUDE.md role table; the longer
// explanation is in role-guard.php). Barangay Health Worker has its own
// data-collection path (the survey_submissions workflow), not this CRUD.
require_permission($editing ? 'residents.edit' : 'residents.add');

if ($editing) {
    // Deliberately archive IS NULL  you can't open the edit form for an
    // already-archived resident. Un-archiving (if ever needed) is a
    // separate, explicit action, not a side effect of editing.
    $stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();
    if (!$resident) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit Resident: ' . $resident['firstname'] . ' ' . $resident['lastname'];
} else {
    $resident = []; // no DB row yet  _form.php falls back to $old, then blank
    $form_action = 'controller.php?action=add';
    $heading = 'Add Resident';
}

$households = $pdo->query(
    'SELECT id, household_number, address, sitio FROM households WHERE archive IS NULL ORDER BY household_number'
)->fetchAll();

// If we just bounced back here from controller.php after a failed
// validation, this pulls back the error list and what the user typed.
// On a normal first visit both come back empty.
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($heading) ?>  Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('residents'); ?>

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
