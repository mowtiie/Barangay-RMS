<?php
/**
 * Public page, three steps on one URL held together by $_SESSION['pw_reset']: find the account (a 6-digit
 * code is emailed), enter the code, choose a new password. All logic and the security rules are in
 * includes/account-recovery.php. Every POST redirects back here (post/redirect/get) with a flash
 * message; success shows ?done=1 so the page can offer a Log in button.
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

        case 'verify':
            $res = recovery_reset_verify($pdo, (string) ($_POST['code'] ?? ''));
            redirect($self, $res['ok'] ? null : $res['error'], 'error');
            break;

        case 'reset':
            $password = (string) ($_POST['password'] ?? '');
            $res = recovery_reset_complete($pdo, $password, $password);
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
$step = $done ? 4 : ($pending ? (empty($pending['verified']) ? 2 : 3) : 1);
$timers = $step === 2 ? recovery_timers($pending) : null;
$message = get_message();

$page_title = 'Forgot Password | ' . BARANGAY_NAME;
$robots = 'noindex, nofollow'; // a utility page, not something to list in search results
require __DIR__ . '/partials/header.php';

$titles = [
    1 => ['Find your account', "We'll email you a code so you can choose a new password."],
    2 => ['Enter the code', 'Type the 6-digit code we sent.'],
    3 => ['Choose a new password', 'Pick something you have not used elsewhere.'],
    4 => ['Password changed', 'All set.'],
];
[$title, $intro] = $titles[$step];
$steps = ['Find account', 'Enter code', 'New password'];
$codeError = $step === 2 && $message && $message['type'] !== 'success' ? $message['text'] : null;
?>

<div class="reset-layout">
    <aside class="reset-aside">
        <p class="reset-brand"><?= esc(BARANGAY_NAME) ?></p>
        <h1 class="reset-aside-title">Reset your password</h1>
        <ol class="reset-steps" aria-label="Progress">
            <?php foreach ($steps as $i => $label): ?>
                <li class="<?= $i + 1 < $step ? 'is-done' : ($i + 1 === $step ? 'is-current' : '') ?>"<?= $i + 1 === $step ? ' aria-current="step"' : '' ?>>
                    <span class="reset-steps-dot"><?= $i + 1 < $step ? '&#10003;' : $i + 1 ?></span>
                    <span class="reset-steps-label"><?= esc($label) ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
        <p class="reset-aside-note">We never ask for your code by phone, text or chat. Only type it on this page.</p>
    </aside>

    <div class="reset-main card">
        <div class="card-body">
            <?php if ($step < 4): ?>
                <div class="reset-progress" role="progressbar" aria-valuemin="1" aria-valuemax="3" aria-valuenow="<?= $step ?>" aria-label="Step <?= $step ?> of 3">
                    <span style="width:<?= round($step / 3 * 100) ?>%"></span>
                </div>
                <p class="reset-step-label">Step <?= $step ?> of 3</p>
            <?php endif; ?>

            <?php if ($step === 4): ?>
                <div class="reset-done" aria-hidden="true">&#10003;</div>
            <?php endif; ?>
            <h2 class="reset-title"><?= esc($title) ?></h2>
            <p class="text-muted reset-intro"><?= esc($intro) ?></p>

            <?php if ($message && !$codeError): ?>
                <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>" role="alert"><?= esc($message['text']) ?></div>
            <?php endif; ?>

            <?php if ($step === 4): ?>
                <div class="alert alert-success">Your password has been changed. For your security we signed out your remembered devices and emailed you a notice.</div>
                <a href="<?= esc($portal) ?>/index.php?login=1" class="btn btn-primary reset-btn" autofocus>Log in</a>

            <?php elseif ($step === 3): ?>
                <form method="post" action="<?= esc($self) ?>" autocomplete="off" data-pw-rules>
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="reset">
                    <div class="form-group">
                        <label for="password">New password</label>
                        <input type="password" id="password" name="password" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" enterkeyhint="go" required autofocus>
                        <ul class="pw-rules" aria-live="polite">
                            <li data-rule="length" data-min="<?= RECOVERY_PASSWORD_MIN ?>">At least <?= RECOVERY_PASSWORD_MIN ?> characters</li>
                        </ul>
                        <div class="pw-meter" hidden><span class="pw-meter-bar"></span><span class="pw-meter-label"></span></div>
                    </div>
                    <div class="reset-actions">
                        <button type="submit" class="btn btn-primary reset-btn">Reset password</button>
                    </div>
                </form>

            <?php elseif ($step === 2): ?>
                <p class="otp-sent">Sent to <strong><?= esc($pending['hint'] ?? 'your email') ?></strong>.<?= ($pending['channel'] ?? 'email') === 'email' ? ' Check your Spam or Promotions folder.' : '' ?></p>
                <form method="post" action="<?= esc($self) ?>" autocomplete="off" data-code-form>
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="verify">
                    <div class="form-group">
                        <label for="code" class="sr-only">6-digit code</label>
                        <input type="text" id="code" name="code" class="form-input otp-input" inputmode="numeric"
                               autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
                        <?php if ($codeError): ?>
                            <p class="field-error" role="alert"><?= esc($codeError) ?></p>
                        <?php endif; ?>
                    </div>
                    <p class="reset-expiry text-muted" data-expires-in="<?= (int) $timers['expires_in'] ?>">The code expires in <?= OTP_TTL_MINUTES ?> minutes.</p>
                    <div class="reset-actions">
                        <button type="submit" class="btn btn-primary reset-btn">Verify code</button>
                    </div>
                </form>

                <div class="reset-help">
                    <form method="post" action="<?= esc($self) ?>">
                        <?= csrf_input() ?>
                        <input type="hidden" name="action" value="resend">
                        <button type="submit" class="btn btn-secondary reset-btn" data-resend-in="<?= (int) $timers['resend_in'] ?>">Send a new code</button>
                    </form>
                    <details>
                        <summary>Didn't get it?</summary>
                        <div class="reset-help-body">
                            <?php if (sms_enabled()): ?>
                                <form method="post" action="<?= esc($self) ?>">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="resend_sms">
                                    <button type="submit" class="btn-link">Text the code to my mobile number instead</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= esc($self) ?>">
                                <?= csrf_input() ?>
                                <input type="hidden" name="action" value="restart">
                                <button type="submit" class="btn-link">Use a different account</button>
                            </form>
                            <p class="text-muted">Still stuck? Visit the Barangay Hall and ask for help.</p>
                        </div>
                    </details>
                </div>

            <?php else: ?>
                <form method="post" action="<?= esc($self) ?>">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="send">
                    <div class="form-group">
                        <label for="identifier">Username or email</label>
                        <input type="text" id="identifier" name="identifier" class="form-input" autocomplete="username" autocapitalize="off" autocorrect="off" spellcheck="false" enterkeyhint="send" maxlength="100" required autofocus>
                    </div>
                    <div class="reset-actions">
                        <button type="submit" class="btn btn-primary reset-btn">Send code</button>
                    </div>
                </form>
                <p class="otp-links"><a href="<?= esc($portal) ?>/index.php?login=1" class="btn-link">&larr; Back to login</a></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
