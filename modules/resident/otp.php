<?php
/**
 * JSON, POST-only, CSRF-checked. The login code step (after login.php accepts the password):
 * action=verify (code, remember) and action=resend (channel=email|sms). The registration confirm page
 * (register-confirm.php): action=register_confirm (code) and action=register_resend. The logic is in
 * includes/otp.php and includes/resident-registration.php.
 */

require_once __DIR__ . '/../../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST only.']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'register_confirm' || $action === 'register_resend') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        echo json_encode(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.']);
        exit;
    }
    echo json_encode($action === 'register_confirm'
        ? register_pending_confirm($pdo, (string) ($_POST['code'] ?? ''))
        : register_pending_send_code($pdo));
    exit;
}

echo json_encode(otp_handle_login_post($pdo, 'resident'));
