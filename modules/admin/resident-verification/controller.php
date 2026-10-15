<?php
/**
 * Approve / Reject / Recommend from review.php. No page renders here: every path ends in a redirect. The
 * resident is not notified; they find out when they try to log in (modules/resident/login.php reads
 * verification_status). "recommend" is the BHW's check (includes/registration-check.php) and never changes
 * the status.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/registration-check.php';

require_permission('resident_verification.view');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$id = (int)($_POST['id'] ?? 0);
$decision = $_POST['decision'] ?? '';

// "Approve & review next" (2026-10): the same single approval, then straight
// to the next waiting registration. Deliberately NOT a bulk approve: each
// government ID photo still has to be opened and looked at by a person.
$go_next = $decision === 'approve_next';
if ($go_next) {
    $decision = 'approve';
}

if ($id <= 0 || !in_array($decision, ['approve', 'reject', 'recommend'], true)) {
    redirect('index.php', 'Invalid request.', 'error');
}

require_permission($decision === 'recommend' ? 'resident_verification.recommend' : 'resident_verification.decide');

/** Where to go after a decision: the oldest registration still waiting, or the queue. */
$after_approve = static function (string $message) use ($pdo, $go_next): void {
    if ($go_next) {
        $next = $pdo->query(
            "SELECT id FROM resident_records
             WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL
             ORDER BY date_added ASC, id ASC LIMIT 1"
        )->fetchColumn();
        if ($next) {
            redirect('review.php?id=' . (int) $next, $message, 'success');
        }
        redirect('index.php', $message . ' No more registrations are waiting.', 'success');
    }
    redirect('index.php', $message, 'success');
};

// Re-fetch and re-check status here (not just trust the hidden id field)
//  protects against two staff members opening the same review.php tab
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

if ($decision === 'recommend') {
    $result = $_POST['recommendation'] ?? '';
    $note = trim($_POST['check_note'] ?? '');
    if (!in_array($result, [BHW_CHECK_APPROVE, BHW_CHECK_REJECT], true)) {
        redirect('review.php?id=' . $id, 'Please choose whether the registration looks fine or you recommend rejecting it.', 'error');
    }
    if ($result === BHW_CHECK_REJECT && $note === '') {
        redirect('review.php?id=' . $id, 'Please add a short note saying why you recommend rejecting it.', 'error');
    }
    if (mb_strlen($note) > BHW_CHECK_NOTE_MAX) {
        redirect('review.php?id=' . $id, 'The note can be at most ' . BHW_CHECK_NOTE_MAX . ' characters.', 'error');
    }

    $update = $pdo->prepare(
        "UPDATE resident_records
         SET bhw_check_by = ?, bhw_check_result = ?, bhw_check_note = ?, bhw_check_date = NOW()
         WHERE id = ? AND verification_status = 'Pending'"
    );
    $update->execute([$staff_id, $result, $note !== '' ? $note : null, $id]);

    if ($update->rowCount() > 0) {
        log_activity($staff_id, "Checked resident registration #$id, recommends " . ($result === BHW_CHECK_APPROVE ? 'approval' : 'rejection'));
        redirect('index.php', 'Your check was saved. The Secretary or Chairman makes the final decision.', 'success');
    }
    redirect('index.php', 'This registration was already decided.', 'error');
}

if ($decision === 'approve') {
    $update = $pdo->prepare(
        "UPDATE resident_records
         SET verification_status = ?, verified_by = ?, verified_date = NOW()
         WHERE id = ? AND verification_status = 'Pending'"
    );
    $update->execute([VERIFICATION_VERIFIED, $staff_id, $id]);

    if ($update->rowCount() > 0) {
        log_activity($staff_id, "Approved resident registration #$id");
        $after_approve("$full_name has been verified and can now log in.");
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
    log_activity($staff_id, "Rejected resident registration #$id  reason: $reason");
    redirect('index.php', "$full_name's registration has been rejected.", 'success');
}

redirect('index.php', 'This registration was already decided by someone else.', 'error');
