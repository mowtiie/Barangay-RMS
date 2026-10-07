<?php
/**
 * =====================================================================
 * FORGOT PASSWORD (resident)  modules/resident/forgot-password.php
 * =====================================================================
 * 2026-10. Public page, linked from the login form. Two steps on one URL,
 * held together by the session ($_SESSION['pw_reset']):
 *   1. enter your username or email  -> a 6-digit code is emailed
 *   2. enter the code + a new password
 * All logic is in includes/account-recovery.php (see its header for the
 * security rules: same reply for unknown accounts, lockout, devices signed
 * out, notice emailed). Every POST redirects back here (post/redirect/get)
 * with a flash message; the final success shows ?done=1 so the page can
 * offer a Log in button. Staff accounts are not handled here; the System
 * Administrator resets those.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/account-recovery.php';

$self = BASE_URL . '/modules/resident/forgot-password.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        redirect($self, 'Your session expired. Please try again.', 'error');
    }

    switch ($_POST['action'] ?? '') {
        case 'send':
            $res = recovery_reset_send($pdo, (string) ($_POST['identifier'] ?? ''));
            redirect($self, $res['ok'] ? $res['message'] : $res['error'], $res['ok'] ? 'success' : 'error');
            break;

        case 'resend':
        case 'resend_sms': // "Didn't get the email?" fallback: the same code flow, texted to the mobile number on file
            $p = recovery_reset_pending();
            if (!$p) {
                redirect($self, 'This reset timed out. Please start again.', 'error');
            }
            $res = recovery_reset_send($pdo, $p['identifier'], $_POST['action'] === 'resend_sms' ? 'sms' : 'email');
            redirect($self, $res['ok'] ? $res['message'] : $res['error'], $res['ok'] ? 'success' : 'error');
            break;

        case 'restart':
            unset($_SESSION['pw_reset']);
            redirect($self);
            break;

        case 'reset':
            $res = recovery_reset_complete(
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
$pending = $done ? null : recovery_reset_pending();
$message = get_message();

$page_title = 'Forgot Password | ' . BARANGAY_NAME;
$robots = 'noindex, nofollow'; // a utility page, not something to list in search results
require __DIR__ . '/partials/header.php';
?>

<div class="page-header login-page-header">
    <h1>Forgot your password?</h1>
    <p class="text-muted">We'll email you a code so you can choose a new one.</p>
</div>

<div class="login-page-card">
    <div class="card">
        <div class="card-body">
            <?php if ($message): ?>
                <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>" role="alert"><?= esc($message['text']) ?></div>
            <?php endif; ?>

            <?php if ($done): ?>
                <div class="alert alert-success">Your password has been changed. For your security we signed out your remembered devices and emailed you a notice.</div>
                <a href="<?= esc($portal) ?>/index.php?login=1" class="btn btn-primary" style="display:block; text-align:center; width:100%;">Log in</a>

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
                        <span class="form-help">At least <?= RECOVERY_PASSWORD_MIN ?> characters.</span>
                    </div>
                    <div class="form-group">
                        <label for="password_confirm">Confirm new password</label>
                        <input type="password" id="password_confirm" name="password_confirm" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Reset password</button>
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
                    <?php if (sms_enabled()): ?>
                        <div style="margin-top:var(--spacing-12);">
                            Didn't get the email, or can't open it?
                            <form method="post" action="<?= esc($self) ?>" style="display:inline;">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="resend_sms">
                                <button type="submit" class="btn-link">Text the code to my mobile number instead</button>
                            </form>
                        </div>
                    <?php endif; ?>
                    <p class="text-muted" style="margin-top:var(--spacing-8);">Still stuck? Visit the Barangay Hall and ask for help.</p>
                </div>

            <?php else: ?>
                <form method="post" action="<?= esc($self) ?>">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="send">
                    <div class="form-group">
                        <label for="identifier">Username or email</label>
                        <input type="text" id="identifier" name="identifier" class="form-input" autocomplete="username" maxlength="100" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Send code</button>
                </form>
                <p class="otp-links"><a href="<?= esc($portal) ?>/index.php?login=1" class="btn-link">&larr; Back to login</a></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
