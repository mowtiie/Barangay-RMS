<?php
/**
 * First login (docs/plans/STAFF_ACCOUNTS_PLAN.md): before any page opens, a staff member agrees to the responsibilities notice
 * (includes/staff-notice.php) and, if the System Administrator set a temporary password, chooses their own. require_login() sends
 * staff here while $_SESSION['staff_notice_pending'] is set (create_session() sets it at login). The agreement and the password
 * change are written to the Audit Trail.
 */

define('STAFF_NOTICE_PAGE', true);

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/staff-notice.php';
require_once __DIR__ . '/../../includes/account-recovery.php'; // recovery_password_error(), RECOVERY_PASSWORD_MIN

require_login();

$self = BASE_URL . '/modules/admin/first-login.php';
$logout = BASE_URL . '/modules/admin/login.php?logout=1';
$uid = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id, password, must_change_password, notice_version FROM users WHERE id = ? AND archive IS NULL');
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user || ($_SESSION['user_access'] ?? '') === ROLE_RESIDENT) {
    redirect(BASE_URL . '/modules/admin/login.php');
}

$must_change = (int) $user['must_change_password'] === 1;
$needs_notice = (int) $user['notice_version'] < STAFF_NOTICE_VERSION;
if (!$must_change && !$needs_notice) {
    $_SESSION['staff_notice_pending'] = false;
    redirect(admin_landing_url());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        redirect($self, 'Your session expired. Please try again.', 'error');
    }

    $password = (string) ($_POST['password'] ?? '');
    $error = null;
    if ($needs_notice && empty($_POST['agree'])) {
        $error = 'Please tick the box to confirm you have read and agree.';
    } elseif ($must_change) {
        $error = recovery_password_error($password, (string) ($_POST['password_confirm'] ?? ''));
        if ($error === null && verify_password($password, $user['password'])) {
            $error = 'Choose a password different from the temporary one.';
        }
    }
    if ($error !== null) {
        redirect($self, $error, 'error');
    }

    $pdo->beginTransaction();
    try {
        if ($must_change) {
            $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, date_modified = NOW() WHERE id = ?')
                ->execute([hash_password($password), $uid]);
        }
        if ($needs_notice) {
            $pdo->prepare('UPDATE users SET notice_version = ?, notice_acknowledged_at = NOW(), date_modified = NOW() WHERE id = ?')
                ->execute([STAFF_NOTICE_VERSION, $uid]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('First login save failed: ' . $e->getMessage());
        redirect($self, 'Something went wrong while saving. Please try again.', 'error');
    }

    if ($must_change) {
        trusted_devices_revoke_all($pdo, 'staff', $uid);
        log_activity($uid, 'Changed the temporary password at first login');
    }
    if ($needs_notice) {
        log_activity($uid, 'Agreed to the staff responsibilities notice (version ' . STAFF_NOTICE_VERSION . ')');
    }
    $_SESSION['staff_notice_pending'] = false;
    redirect(admin_landing_url());
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Before You Continue | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
    <style>
        .login-card { max-width: 560px; }
        .notice-list { margin: 0 0 var(--spacing-16); padding-left: 1.25rem; }
        .notice-list li { margin-bottom: var(--spacing-8); }
        .notice-agree { display: flex; gap: var(--spacing-8); align-items: flex-start; margin: var(--spacing-16) 0; }
    </style>
</head>
<body>
    <div class="login-card">
        <h1 style="font-size:24px;">Before you continue</h1>
        <?php if ($must_change): ?>
            <p class="text-muted" style="text-align:center;">The System Administrator set a temporary password for you. Choose your own now.</p>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>" role="alert"><?= esc($message['text']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= esc($self) ?>" autocomplete="off">
            <?= csrf_input() ?>

            <?php if ($must_change): ?>
                <div class="form-group">
                    <label for="password">New password</label>
                    <input type="password" id="password" name="password" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required autofocus>
                    <span class="form-help"><?= INPUT_PASSWORD_MIN ?> to <?= INPUT_PASSWORD_MAX ?> characters, with an uppercase letter, a lowercase letter, a number and a symbol. It must not be the temporary one.</span>
                </div>
                <div class="form-group">
                    <label for="password_confirm">Confirm new password</label>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-input" minlength="<?= RECOVERY_PASSWORD_MIN ?>" autocomplete="new-password" required>
                </div>
            <?php endif; ?>

            <?php if ($needs_notice): ?>
                <h2 style="font-size:18px;">Your responsibilities as <?= esc(BARANGAY_NAME) ?> staff</h2>
                <ol class="notice-list">
                    <?php foreach (staff_notice_items() as $item): ?>
                        <li><?= esc($item) ?></li>
                    <?php endforeach; ?>
                </ol>
                <label class="notice-agree">
                    <input type="checkbox" name="agree" value="1" required>
                    <span>I have read and agree to these responsibilities.</span>
                </label>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
        <p class="otp-links" style="margin-top:var(--spacing-16); text-align:center;"><a href="<?= esc($logout) ?>" class="btn-link">Log out</a></p>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>