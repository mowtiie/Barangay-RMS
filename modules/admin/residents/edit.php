<?php
/**
 * =====================================================================
 * EDIT RESIDENT — modules/admin/residents/edit.php
 * =====================================================================
 * Same form as create.php (both render via the shared _form.php
 * partial), pre-filled with the resident's current data. Submits to
 * controller.php?action=edit&id=... instead of action=add — see
 * controller.php for the actual UPDATE logic.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing resident id.');
}

// Deliberately requires archive IS NULL — you can't open the edit form
// for an already-archived resident. Un-archiving (if ever needed) is a
// separate, explicit action, not a side effect of editing.
$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$resident = $stmt->fetch();

if (!$resident) {
    http_response_code(404);
    die('Resident not found or already archived.');
}

$households = $pdo->query(
    'SELECT id, household_number, address FROM households WHERE archive IS NULL ORDER BY household_number'
)->fetchAll();

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old']; // empty on first load, so _form.php falls back to $resident's real values
$form_action = 'controller.php?action=edit&id=' . $id;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Resident — Barangay Balibago RMS</title>
</head>
<body>
    <h1>Edit Resident: <?= esc($resident['firstname'] . ' ' . $resident['lastname']) ?></h1>
    <p><a href="index.php">&larr; Back to list</a></p>

    <?php require __DIR__ . '/_form.php'; ?>
</body>
</html>
