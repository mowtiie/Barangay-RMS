<?php
/**
 * =====================================================================
 * STAFF LOGIN CODE  modules/admin/verify-otp.php
 * =====================================================================
 * Step 2 of staff login (docs/plans/OTP_PLAN.md, 2026-10): login.php checked
 * the password and emailed a code; this page takes the code. Every staff
 * role, System Administrator included.
 *
 *   GET   the code screen (render_otp_step()), or back to login.php if
 *         there's no pending login (expired, or never started).
 *   POST  JSON for the screen's script (assets/js/ui.js showOtpStep()):
 *         action=verify (code, remember) / action=resend (channel).
 *
 * The pending login lives in $_SESSION['otp_pending'] only, never as a
 * real session, so nothing behind require_login() opens until the code
 * is right. All logic: includes/otp.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    echo json_encode(otp_handle_login_post($pdo, 'staff'));
    exit;
}

$pending = otp_login_pending('staff');
$account = $pending ? otp_load_account($pdo, 'staff', (int) $pending['id']) : null;
if (!$account) {
    unset($_SESSION['otp_pending']);
    header('Location: ' . BASE_URL . '/modules/admin/login.php');
    exit;
}

// The state login.php saved (it may carry an error, e.g. the first email
// failed); a reload shows the plain screen again with the resend wait
// counted from the last code.
$state = $_SESSION['otp_pending']['state'] ?? otp_login_state($account);
unset($_SESSION['otp_pending']['state']);
if (empty($state['error'])) {
    $stmt = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, MAX(date_added), NOW()) FROM otp_codes WHERE account_key = ? AND send_failed = 0');
    $stmt->execute([otp_account_key('staff', (int) $account['id'])]);
    $since = $stmt->fetchColumn();
    $state['resend_in'] = $since === null ? 0 : max(0, OTP_RESEND_SECONDS - (int) $since);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Login Code | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        /* Same backdrop + card as login.php. */
        body { display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        body::before { content: ''; position: fixed; inset: 0; background-image: url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg'); background-image: image-set(url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.webp') type('image/webp'), url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg') type('image/jpeg')); background-size: cover; background-position: center; filter: blur(4px); z-index: -1; }
        body::after { content: ''; position: fixed; inset: 0; background: linear-gradient(135deg, rgba(30, 58, 138, 0.75) 0%, rgba(59, 130, 246, 0.75) 100%); z-index: -1; }
        .login-card { background: var(--color-surface); padding: 32px; border-radius: 8px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.35); width: 100%; max-width: 420px; }
        @media (max-width: 767.98px) {
            .login-card { max-width: none; border-radius: 0; padding: var(--spacing-24); }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <?php render_otp_step('staff', BASE_URL . '/modules/admin/verify-otp.php', $state, BASE_URL . '/modules/admin/login.php'); ?>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
