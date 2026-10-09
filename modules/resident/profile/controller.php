<?php
/**
 * =====================================================================
 * PROFILE CONTROLLER (resident side)  modules/resident/profile/controller.php
 * =====================================================================
 * One action only: save the "Notification Preferences" checkboxes
 * (resident_records.notify_document_requests / notify_court_reservations
 * / notify_announcements  Phase 17, see includes/sms-helper.php's
 * resident_wants_sms()). Profile info itself (name/DOB/etc.) is
 * READ-ONLY on this page  it's the verified identity behind the
 * account, not something to self-edit here; see index.php's header
 * comment.
 *
 * GOTCHA  no log_activity() here: same wall every other resident-side
 * controller hits (see modules/resident/survey/controller.php's
 * comment)  user_logs.user_id is NOT NULL, FK'd to the STAFF `users`
 * table, and a resident has no row there.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_resident_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/resident/profile/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

// Remembered devices (docs/plans/OTP_PLAN.md): the resident signs out their own.
$action = $_POST['action'] ?? '';
if ($action === 'revoke_device' || $action === 'revoke_all_devices') {
    $resident_id = (int) $_SESSION['user_id'];
    $n = $action === 'revoke_device'
        ? (int) trusted_device_revoke($pdo, 'resident', $resident_id, (int) ($_POST['device_id'] ?? 0))
        : trusted_devices_revoke_all($pdo, 'resident', $resident_id);
    error_log("Resident #{$resident_id} signed out {$n} remembered device(s)");
    redirect(
        BASE_URL . '/modules/resident/profile/index.php#remembered-devices',
        $n > 0 ? 'Signed out. That device will ask for a login code next time.' : 'That device was already signed out.',
        'success'
    );
}

// Checkbox convention: present in $_POST (any value) = checked = 1;
// absent (an unchecked checkbox never posts) = 0.
$notify_document_requests  = isset($_POST['notify_document_requests']) ? 1 : 0;
$notify_court_reservations = isset($_POST['notify_court_reservations']) ? 1 : 0;
$notify_announcements      = isset($_POST['notify_announcements']) ? 1 : 0;       // SMS
$notify_announcements_email = isset($_POST['notify_announcements_email']) ? 1 : 0;

$stmt = $pdo->prepare(
    'UPDATE resident_records
        SET notify_document_requests = ?, notify_court_reservations = ?, notify_announcements = ?,
            notify_announcements_email = ?
      WHERE id = ? AND archive IS NULL'
);
$stmt->execute([
    $notify_document_requests,
    $notify_court_reservations,
    $notify_announcements,
    $notify_announcements_email,
    (int) $_SESSION['user_id'],
]);

redirect(
    BASE_URL . '/modules/resident/profile/index.php',
    'Notification preferences updated.',
    'success'
);
