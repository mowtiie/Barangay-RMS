<?php
/**
 * =====================================================================
 * RESIDENT VERIFICATION CONTROLLER — modules/admin/resident-verification/controller.php
 * =====================================================================
 * Handles Approve/Reject from review.php. No page renders here — every
 * path ends in a redirect (back to review.php on a validation problem,
 * back to index.php once the decision is recorded).
 *
 * "Notify resident" (per the phase spec): no email/SMS infrastructure
 * exists yet, so for now this is just the flash message shown to the
 * STAFF member confirming the decision was recorded — the resident
 * finds out by trying to log in (modules/resident/login.php reads
 * verification_status directly and gives a specific message either way).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

// Single action (approve/reject a registration) — module 2.8.4 key.
require_permission('resident_verification.decide');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$id = (int)($_POST['id'] ?? 0);
$decision = $_POST['decision'] ?? '';

if ($id <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
    redirect('index.php', 'Invalid request.', 'error');
}

// Re-fetch and re-check status here (not just trust the hidden id field)
// — protects against two staff members opening the same review.php tab
// and both submitting a decision: only the first UPDATE actually matches
// a Pending row; the second's WHERE clause matches nothing.
$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, verification_status
     FROM resident_records WHERE id = ? AND username IS NOT NULL"
);
$stmt->execute([$id]);
$resident = $stmt->fetch();

if (!$resident) {
    redirect('index.php', 'Resident registration not found.', 'error');
}

if ($resident['verification_status'] !== VERIFICATION_PENDING) {
    redirect('index.php', 'This registration was already decided.', 'error');
}

$full_name = trim($resident['firstname'] . ' ' . ($resident['midname'] ?? '') . ' ' . $resident['lastname']);
$staff_id = (int)$_SESSION['user_id'];

if ($decision === 'approve') {
    $update = $pdo->prepare(
        "UPDATE resident_records
         SET verification_status = ?, verified_by = ?, verified_date = NOW()
         WHERE id = ? AND verification_status = 'Pending'"
    );
    $update->execute([VERIFICATION_VERIFIED, $staff_id, $id]);

    if ($update->rowCount() > 0) {
        log_activity($staff_id, "Approved resident registration: $full_name (#$id)");
        redirect('index.php', "$full_name has been verified and can now log in.", 'success');
    }

    redirect('index.php', 'This registration was already decided by someone else.', 'error');
}

// --- decision === 'reject' -------------------------------------------
$reason = trim($_POST['rejection_reason'] ?? '');
if ($reason === '') {
    redirect('review.php?id=' . $id, 'Please provide a reason for rejecting this registration.', 'error');
}

$update = $pdo->prepare(
    "UPDATE resident_records
     SET verification_status = ?, verified_by = ?, verified_date = NOW(), rejection_reason = ?
     WHERE id = ? AND verification_status = 'Pending'"
);
$update->execute([VERIFICATION_REJECTED, $staff_id, $reason, $id]);

if ($update->rowCount() > 0) {
    log_activity($staff_id, "Rejected resident registration: $full_name (#$id) — reason: $reason");
    redirect('index.php', "$full_name's registration has been rejected.", 'success');
}

redirect('index.php', 'This registration was already decided by someone else.', 'error');
