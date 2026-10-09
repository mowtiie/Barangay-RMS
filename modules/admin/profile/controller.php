<?php
/**
 * =====================================================================
 * MY PROFILE (staff)  modules/admin/profile/controller.php
 * =====================================================================
 * Remembered devices (docs/plans/OTP_PLAN.md, 2026-10): a staff member signs
 * out their own remembered browsers.
 *   action=revoke_device (device_id) / action=revoke_all_devices
 * require_login() only, like index.php: every staff role manages their
 * own; the query is scoped to the session's own users.id.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/profile/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$user_id = (int) $_SESSION['user_id'];
$back = BASE_URL . '/modules/admin/profile/index.php#remembered-devices';

switch ($_POST['action'] ?? '') {
    case 'revoke_device':
        $n = (int) trusted_device_revoke($pdo, 'staff', $user_id, (int) ($_POST['device_id'] ?? 0));
        break;
    case 'revoke_all_devices':
        $n = trusted_devices_revoke_all($pdo, 'staff', $user_id);
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

log_activity($user_id, "Signed out {$n} of own remembered device(s)");
redirect($back, $n > 0 ? 'Signed out. That device will ask for a login code next time.' : 'That device was already signed out.', 'success');
