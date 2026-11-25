<?php
/**
 * POST-only, CSRF-checked. The Security tab of My Profile posts here: change_password, phone_change, email_send, email_verify
 * and email_cancel, each redirecting back with a message (logic in includes/staff-self-service.php). Remembered devices post to
 * controller.php.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/staff-self-service.php';

require_login();

$profile = BASE_URL . '/modules/admin/profile/index.php?tab=signin';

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
        $res = staff_change_password($pdo, $id, (string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_password'] ?? ''), (string) ($_POST['new_password_confirm'] ?? ''));
        redirect($profile . '#change-password', $res['ok'] ? 'Your password was changed. Your remembered devices were signed out, and we emailed you a notice.' : $res['error'], $res['ok'] ? 'success' : 'error');
        break;

    case 'email_send':
        $res = staff_email_send($pdo, $id, (string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_email'] ?? ''));
        redirect($profile . '#change-email', $res['ok'] ? $res['message'] : $res['error'], $res['ok'] ? 'success' : 'error');
        break;

    case 'email_verify':
        $res = staff_email_verify($pdo, $id, (string) ($_POST['code'] ?? ''));
        redirect($profile . '#change-email', $res['ok'] ? 'Your email address was changed. We emailed a notice to your old address.' : $res['error'], $res['ok'] ? 'success' : 'error');
        break;

    case 'phone_change':
        $res = staff_phone_change($pdo, $id, (string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_phone'] ?? ''));
        redirect($profile . '#change-phone', $res['ok'] ? 'Your phone number was changed. Your remembered devices were signed out, and we emailed you a notice.' : $res['error'], $res['ok'] ? 'success' : 'error');
        break;

    case 'email_cancel':
        unset($_SESSION['email_change']);
        redirect($profile . '#change-email');
        break;

    default:
        http_response_code(400);
        die('Unknown action.');
}
