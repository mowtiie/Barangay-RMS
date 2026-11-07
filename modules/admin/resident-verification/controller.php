<?php
/**
 * Approve / Reject from review.php. No page renders here: every path ends in a redirect. A rejection
 * emails the resident the reason; either decision also shows on their next login attempt
 * (modules/resident/login.php reads verification_status).
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/sms-helper.php';

// Single action (approve/reject a registration), module 2.8.4 key.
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
//  protects against two staff members opening the same review.php tab
// and both submitting a decision: only the first UPDATE actually matches
// a Pending row; the second's WHERE clause matches nothing.
$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, email, verification_status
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
        log_activity($staff_id, "Approved resident registration #$id");
        sms_notify_resident($pdo, $id, 'Your registration is approved. You can now log in to the resident portal.');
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
    log_activity($staff_id, "Rejected resident registration #$id, reason: $reason");
    sms_notify_resident($pdo, $id, 'Your registration was not approved. Reason: ' . $reason . ' Visit the Barangay Hall if you need help.');
    $emailed = rejection_notify_email(['email' => $resident['email'], 'firstname' => $resident['firstname']], $reason);
    redirect('index.php', "$full_name's registration has been rejected." . ($emailed ? ' The reason was emailed to them.' : ''), 'success');
}

redirect('index.php', 'This registration was already decided by someone else.', 'error');
