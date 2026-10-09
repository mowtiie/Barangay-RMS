<?php
/**
 * =====================================================================
 * RESIDENT ONE-TIME CODES  modules/resident/otp.php   (JSON, POST only)
 * =====================================================================
 * 2026-10 (docs/plans/OTP_PLAN.md). Two jobs, both CSRF-checked:
 *   - LOGIN code step (after login.php accepted the password):
 *       action=verify  code, remember   -> {ok, redirect} | {ok:false, error, ...}
 *       action=resend  channel=email|sms -> {ok, message, resend_in} | {ok:false, error}
 *   - REGISTRATION "Confirm your email" box (register.php):
 *       action=register_send    email       -> {ok, message, resend_in} | {ok:false, error}
 *       action=register_verify  email, code -> {ok} | {ok:false, error, expired?}
 * All the logic lives in includes/otp.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST only.']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'register_send' || $action === 'register_verify') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        echo json_encode(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.']);
        exit;
    }
    $email = (string) ($_POST['email'] ?? '');
    echo json_encode($action === 'register_send'
        ? otp_register_send($pdo, $email)
        : otp_register_verify($pdo, $email, (string) ($_POST['code'] ?? '')));
    exit;
}

echo json_encode(otp_handle_login_post($pdo, 'resident'));
