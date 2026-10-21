<?php
/**
 * A staff member who forgot their password resets it (docs/plans/STAFF_ACCOUNTS_PLAN.md), no login needed. Two steps on one URL
 * held together by $_SESSION['staff_pw']: enter username or email (a 6-digit code is emailed), then the code and a new password.
 * All logic and the security rules are in includes/staff-accounts.php. Every POST redirects back here with a flash message.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/staff-accounts.php';

$self = BASE_URL . '/modules/admin/forgot-password.php';
$login = BASE_URL . '/modules/admin/login.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        redirect($self, 'Your session expired. Please try again.', 'error');
    }

    switch ($_POST['action'] ?? '') {
        case 'send':
            $res = staff_pw_send($pdo, (string) ($_POST['identifier'] ?? ''));
            redirect($self, $res['ok'] ? $res['message'] : $res['error'], $res['ok'] ? 'success' : 'error');
            break;

        case 'resend':
            $p = staff_pw_pending();
            if (!$p) {
                redirect($self, 'This took too long. Please start again.', 'error');
            }
            $res = staff_pw_send($pdo, $p['identifier']);
            redirect($self, $res['ok'] ? $res['message'] : $res['error'], $res['ok'] ? 'success' : 'error');
            break;

        case 'restart':
            unset($_SESSION['staff_pw']);
            redirect($self);
            break;

        case 'reset':
            $res = staff_pw_complete(
                $pdo,
                (string) ($_POST['code'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['password_confirm'] ?? '')
            );
            if ($res['ok']) {
                redirect($self . '?done=1');
            }
            redirect($self, $res['error'], 'error');
            break;

        default:
            redirect($self);
    }
}

$done = isset($_GET['done']);
$pending = $done ? null : staff_pw_pending();
$prefill = '';
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Reset Your Password | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
        <h1 style="font-size:24px;">Reset your password</h1>
        <p class="text-muted" style="text-align:center;">We email you a code so you can choose a new password.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>" role="alert"><?= esc($message['text']) ?></div>
        <?php endif; ?>

        <?php if ($done): ?>
            <div class="alert alert-success">Your password is changed. For your security we signed out your remembered devices.</div>
            <a href="<?= esc($login) ?>" class="btn btn-primary" style="display:block; text-align:center;">Log in</a>

        <?php elseif ($pending): ?>
            <form method="post" action="<?= esc($self) ?>" autocomplete="off">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="reset">
                <div class="form-group">
                    <label for="code">6-digit code</label>
                    <input type="text" id="code" name="code" class="form-input otp-input" inputmode="numeric"
                           autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
                    <span class="form-help">From the email we sent. It expires in <?= OTP_TTL_MINUTES ?> minutes.</span>
                </div>
                <div class="form-group">
                    <label for="password">New password</label>
                    <input type="password" id="password" name="password" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required>
                    <span class="form-help"><?= INPUT_PASSWORD_MIN ?> to <?= INPUT_PASSWORD_MAX ?> characters, with an uppercase letter, a lowercase letter, a number and a symbol.</span>
                </div>
                <div class="form-group">
                    <label for="password_confirm">Confirm new password</label>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-primary">Save password</button>
            </form>

            <div class="otp-links">
                <form method="post" action="<?= esc($self) ?>" style="display:inline;">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="resend">
                    <button type="submit" class="btn-link">Send a new code</button>
                </form>
                &middot;
                <form method="post" action="<?= esc($self) ?>" style="display:inline;">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="restart">
                    <button type="submit" class="btn-link">Use a different account</button>
                </form>
            </div>

        <?php else: ?>
            <form method="post" action="<?= esc($self) ?>">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="send">
                <div class="form-group">
                    <label for="identifier">Username or email</label>
                    <input type="text" id="identifier" name="identifier" class="form-input" autocomplete="username" maxlength="100" value="<?= esc($prefill) ?>" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary">Send code</button>
            </form>
            <p class="otp-links"><a href="<?= esc($login) ?>" class="btn-link">&larr; Back to login</a></p>
        <?php endif; ?>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>