<?php
/**
 * =====================================================================
 * SIGN-IN DETAILS CONTROLLER (resident)  modules/resident/profile/account.php
 * =====================================================================
 * 2026-10. POST-only, CSRF-checked, resident-only. The "Sign-in details"
 * section of My Profile posts here:
 *   change_password   current password + new password
 *   email_send        current password + new email  -> code emailed to the NEW address
 *   email_verify      the code                      -> the email changes
 *   email_cancel      drop a half-finished email change
 * Every action redirects back to My Profile with a message; the logic and
 * its security rules are in includes/account-recovery.php. (Separate from
 * controller.php, which only saves notification preferences.)
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/account-recovery.php';

require_resident_login();

$profile = BASE_URL . '/modules/resident/profile/index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $profile);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$id = (int) $_SESSION['user_id'];

switch ($_POST['action'] ?? '') {
    case 'change_password':
        $res = recovery_change_password(
            $pdo, $id,
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['new_password_confirm'] ?? '')
        );
        redirect(
            $profile . '#change-password',
            $res['ok'] ? 'Your password was changed. Your other remembered devices were signed out, and we emailed you a notice.' : $res['error'],
            $res['ok'] ? 'success' : 'error'
        );
        break;

    case 'email_send':
        $res = recovery_email_send($pdo, $id, (string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_email'] ?? ''));
        redirect($profile . '#change-email', $res['ok'] ? $res['message'] : $res['error'], $res['ok'] ? 'success' : 'error');
        break;

    case 'email_verify':
        $res = recovery_email_verify($pdo, $id, (string) ($_POST['code'] ?? ''));
        redirect(
            $profile . '#change-email',
            $res['ok'] ? 'Your email address was changed. We emailed a notice to your old address.' : $res['error'],
            $res['ok'] ? 'success' : 'error'
        );
        break;

    case 'email_cancel':
        unset($_SESSION['email_change']);
        redirect($profile . '#change-email');
        break;

    default:
        http_response_code(400);
        die('Unknown action.');
}
