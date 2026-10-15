<?php
/**
 * "Check my registration" (public). Same credentials and lockout as the login, so the answer only goes
 * to the person who owns the account; a wrong username and a wrong password get one message (no account
 * enumeration). Shows Pending / Verified / Rejected (with the staff's reason) and what to do next. Never
 * creates a session.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$result = null;
$error = null;
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    $identifier = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $not_found = 'User not found or incorrect password.';

    if ($identifier === '' || $password === '') {
        $error = $not_found;
    } elseif (login_is_locked_out($identifier)) {
        $error = 'Too many failed attempts. Please wait ' . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.';
    } else {
        $resident = get_resident_from_db($identifier);
        if ($resident && verify_password($password, (string) $resident['password'])) {
            clear_login_attempts($identifier);
            $result = [
                'status'    => $resident['verification_status'] ?: VERIFICATION_PENDING,
                'submitted' => $resident['date_added'],
                'reviewed'  => $resident['verified_date'] ?? null,
                'reason'    => (string) ($resident['rejection_reason'] ?? ''),
            ];
        } else {
            record_failed_login($identifier);
            $error = $not_found;
        }
    }
}

$page_title = 'Check My Registration | Barangay Balibago, Lian, Batangas';
$robots = 'noindex, nofollow';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Check My Registration</h1>
    <p class="text-muted">See whether the barangay has approved your account. Use the same username (or email) and password you registered with.</p>
</div>

<div class="reg-status-wrap">
<?php if ($result): ?>
    <?php if ($result['status'] === VERIFICATION_VERIFIED): ?>
        <div class="alert alert-success" role="status">
            <strong>Approved.</strong> Your account is active. You can log in and use every service.
        </div>
        <p><a href="<?= esc($portal) ?>/login-page.php" class="btn btn-primary" data-login-modal-trigger>Log in</a></p>
    <?php elseif ($result['status'] === VERIFICATION_REJECTED): ?>
        <div class="alert alert-error" role="alert">
            <strong>Not approved.</strong>
            <?= $result['reason'] !== '' ? 'Reason: ' . esc($result['reason']) : 'The barangay did not give a reason.' ?>
        </div>
        <p>Please visit the barangay hall for assistance (<?= esc(barangay_setting("office_hours")) ?>). Your username and email stay tied to this registration, so staff will sort it out with you there.</p>
    <?php else: ?>
        <div class="alert alert-info" role="status">
            <strong>Waiting for review.</strong>
            Submitted on <?= esc(date('F j, Y', strtotime((string) $result['submitted']))) ?>.
            The Chairman or Secretary is reviewing registrations, so please check back later. You do not need to register again.
        </div>
    <?php endif; ?>
<?php else: ?>
    <?php if ($error): ?>
        <div class="alert alert-error" role="alert"><?= esc($error) ?></div>
    <?php endif; ?>
    <form method="post" action="registration-status.php" autocomplete="on">
        <?= csrf_input() ?>
        <div class="form-group">
            <label for="rs-username">Username or Email</label>
            <input type="text" id="rs-username" name="username" class="form-input" autocomplete="username" value="<?= esc($identifier) ?>" required>
        </div>
        <div class="form-group">
            <label for="rs-password">Password</label>
            <input type="password" id="rs-password" name="password" class="form-input" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary">Check status</button>
    </form>
    <p class="text-muted">No account yet? <a href="<?= esc($portal) ?>/register.php">Register here</a>.</p>
<?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
