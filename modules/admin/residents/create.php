<?php
/**
 * =====================================================================
 * ADD RESIDENT — modules/admin/residents/create.php
 * =====================================================================
 * Renders the "add a resident" form. This page never writes to the
 * database itself — it only displays the form and hands the submitted
 * data to controller.php (action=add), which does the actual insert.
 * See controller.php's top comment for why the form and the handler
 * are split into separate files like this.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

// Only System Administrator, Barangay Chairman, and Barangay Secretary
// reach Resident Records — see the role table in CLAUDE.md and the
// longer explanation in role-guard.php. Barangay Health Worker has its
// own, separate data-collection path (Phase 7's survey_submissions
// workflow) rather than direct access to this CRUD module.
require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$households = $pdo->query(
    'SELECT id, household_number, address FROM households WHERE archive IS NULL ORDER BY household_number'
)->fetchAll();

// If we just bounced back here from controller.php after a failed
// validation, this pulls back the error list and what the user typed.
// On a normal first visit both come back empty.
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$resident = []; // no existing DB row yet — _form.php falls back to $old, then blank
$form_action = 'controller.php?action=add';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add Resident — Barangay Balibago RMS</title>
</head>
<body>
    <h1>Add Resident</h1>
    <p><a href="index.php">&larr; Back to list</a></p>

    <?php require __DIR__ . '/_form.php'; ?>
</body>
</html>
