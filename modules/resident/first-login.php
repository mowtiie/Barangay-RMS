<?php
/**
 * First login after being registered in person at the Barangay Hall (DEFENSE_FEEDBACK_PLAN.md G7): the resident replaces the
 * temporary password before any portal page opens. require_resident_login() sends them here while
 * $_SESSION['resident_password_pending'] is set (create_session()).
 */

define('RESIDENT_FIRST_LOGIN_PAGE', true);

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/account-recovery.php';

require_resident_login();

$self = BASE_URL . '/modules/resident/first-login.php';
$uid = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT password, must_change_password FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([$uid]);
$account = $stmt->fetch();
if (!$account || (int) $account['must_change_password'] !== 1) {
    $_SESSION['resident_password_pending'] = false;
    redirect(resident_landing_url());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        redirect($self, 'Your session expired. Please try again.', 'error');
    }

    $password = (string) ($_POST['password'] ?? '');
    $error = recovery_password_error($password, (string) ($_POST['password_confirm'] ?? ''));
    if ($error === null && verify_password($password, (string) $account['password'])) {
        $error = 'Choose a password different from the temporary one.';
    }
    if ($error !== null) {
        redirect($self, $error, 'error');
    }

    $pdo->prepare('UPDATE resident_records SET password = ?, must_change_password = 0, date_modified = NOW() WHERE id = ?')
        ->execute([hash_password($password), $uid]);
    trusted_devices_revoke_all($pdo, 'resident', $uid);
    log_resident_activity($uid, 'Changed the temporary password at first login');
    $_SESSION['resident_password_pending'] = false;
    redirect(resident_landing_url(), 'Your password was changed. Welcome!', 'success');
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Choose Your Password | <?= esc(BARANGAY_NAME) ?></title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        body { display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .login-card { background: var(--color-surface); padding: 32px; border-radius: 8px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2); width: 100%; max-width: 440px; }
        @media (max-width: 767.98px) { .login-card { max-width: none; border-radius: 0; padding: var(--spacing-24); } }
    </style>
</head>
<body>
    <div class="login-card">
        <h1 style="font-size:24px;">Choose your own password</h1>
        <p class="text-muted">The Barangay Hall gave you a temporary password. Replace it now to continue.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>" role="alert"><?= esc($message['text']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= esc($self) ?>" autocomplete="off">
            <?= csrf_input() ?>
            <div class="form-group">
                <label for="password">New password</label>
                <input type="password" id="password" name="password" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required autofocus>
                <span class="form-help"><?= INPUT_PASSWORD_MIN ?> to <?= INPUT_PASSWORD_MAX ?> characters, with an uppercase letter, a lowercase letter, a number and a symbol. It must not be the temporary one.</span>
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirm new password</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
        <p style="margin-top:var(--spacing-16); text-align:center;"><a href="<?= esc(logout_url('resident')) ?>" class="btn-link">Log out</a></p>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
