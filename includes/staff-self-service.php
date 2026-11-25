<?php
/**
 * A staff member changes their own password, email and phone from My Profile, the same steps and safeguards as the resident's
 * (includes/account-recovery.php): the current password is asked, a wrong one counts toward the login lockout, a changed password
 * or email signs out the remembered devices and emails the old address a notice, and the new email is proven by a code first.
 * Every change goes to the Audit Trail, and the Chairman is told when the email or phone changes (staff_notify_chairmen()).
 */

require_once __DIR__ . '/account-recovery.php';
require_once __DIR__ . '/staff-accounts.php';

/** @return array{ok: bool, error?: string} */
function staff_change_password(PDO $pdo, int $id, string $current, string $new, string $confirm): array
{
    $account = otp_load_account($pdo, 'staff', $id);
    if (!$account) {
        return ['ok' => false, 'error' => 'We could not load your account. Please log in again.'];
    }
    if (login_is_locked_out($account['username'])) {
        return ['ok' => false, 'error' => recovery_lockout_message()];
    }
    if (!verify_password($current, (string) $account['password'])) {
        record_failed_login($account['username']);
        return ['ok' => false, 'error' => 'Your current password is incorrect.'];
    }
    if ($err = recovery_password_error($new, $confirm)) {
        return ['ok' => false, 'error' => $err];
    }
    if (verify_password($new, (string) $account['password'])) {
        return ['ok' => false, 'error' => 'Your new password must be different from your current one.'];
    }

    $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, date_modified = NOW(), modified_by = ? WHERE id = ? AND archive IS NULL')
        ->execute([hash_password($new), $id, $id]);
    otp_login_details_changed($pdo, 'staff', $id, (string) $account['email'], false, ['password'], 'you, from My Profile');

    clear_login_attempts($account['username']);
    session_regenerate_id(true);
    log_activity($id, 'Changed own password from My Profile');
    return ['ok' => true];
}

/** Step 1 of an email change: current password and the new address; emails a code to the NEW one. @return array{ok: bool, error?: string, message?: string} */
function staff_email_send(PDO $pdo, int $id, string $password, string $new_email): array
{
    $account = otp_load_account($pdo, 'staff', $id);
    if (!$account) {
        return ['ok' => false, 'error' => 'We could not load your account. Please log in again.'];
    }
    if (login_is_locked_out($account['username'])) {
        return ['ok' => false, 'error' => recovery_lockout_message()];
    }
    if (!verify_password($password, (string) $account['password'])) {
        record_failed_login($account['username']);
        return ['ok' => false, 'error' => 'Your current password is incorrect.'];
    }

    $new_email = trim($new_email);
    if ($problem = input_email_error($new_email)) {
        return ['ok' => false, 'error' => $problem];
    }
    if (mb_strtolower($new_email) === mb_strtolower(trim((string) $account['email']))) {
        return ['ok' => false, 'error' => 'That is already your email address.'];
    }
    $taken = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
    $taken->execute([$new_email, $id]);
    if ($taken->fetchColumn()) {
        return ['ok' => false, 'error' => 'That email address is already used by another account.'];
    }

    $res = otp_issue($pdo, 'email', 'email:staff:' . $id, $id, null, 'email', $new_email);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error']];
    }
    $_SESSION['email_change'] = ['id' => $id, 'email' => $new_email, 'since' => time()];
    return ['ok' => true, 'message' => 'We emailed a 6-digit code to ' . otp_mask_email($new_email) . '. Enter it below to confirm the change.'];
}

/** Step 2: the code from the new address. Only now does the email change. @return array{ok: bool, error?: string, restart?: bool} */
function staff_email_verify(PDO $pdo, int $id, string $code): array
{
    $p = recovery_email_pending($id);
    $account = $p ? otp_load_account($pdo, 'staff', $id) : null;
    if (!$account) {
        return ['ok' => false, 'restart' => true, 'error' => 'This change timed out. Please start again.'];
    }
    if (login_is_locked_out($account['username'])) {
        unset($_SESSION['email_change']);
        return ['ok' => false, 'restart' => true, 'error' => recovery_lockout_message()];
    }

    $res = otp_check($pdo, 'email', 'email:staff:' . $id, $code);
    if (!$res['ok']) {
        if (!empty($res['wrong'])) {
            record_failed_login($account['username']);
        }
        return ['ok' => false, 'error' => $res['error'], 'restart' => !empty($res['expired'])];
    }

    $old_email = (string) $account['email'];
    try {
        $pdo->prepare('UPDATE users SET email = ?, email_verified_at = NOW(), date_modified = NOW(), modified_by = ? WHERE id = ? AND archive IS NULL')
            ->execute([$p['email'], $id, $id]);
    } catch (PDOException $e) {
        unset($_SESSION['email_change']);
        if ($e->getCode() === '23000') {
            return ['ok' => false, 'restart' => true, 'error' => 'That email address was just taken by another account. Please choose a different one.'];
        }
        error_log('staff_email_verify: ' . $e->getMessage());
        return ['ok' => false, 'restart' => true, 'error' => 'Something went wrong while saving. Please try again.'];
    }

    otp_login_details_changed($pdo, 'staff', $id, $old_email, false, ['email address'], 'you, from My Profile');
    staff_notify_chairmen($pdo, $id, 'changed their own email address', staff_account_label($account), $p['email']);

    clear_login_attempts($account['username']);
    unset($_SESSION['email_change']);
    log_activity($id, 'Changed own email address from My Profile');
    return ['ok' => true];
}

/** Current password and the new number. No code is sent; the old email gets the notice. @return array{ok: bool, error?: string} */
function staff_phone_change(PDO $pdo, int $id, string $password, string $new_phone): array
{
    $account = otp_load_account($pdo, 'staff', $id);
    if (!$account) {
        return ['ok' => false, 'error' => 'We could not load your account. Please log in again.'];
    }
    if (login_is_locked_out($account['username'])) {
        return ['ok' => false, 'error' => recovery_lockout_message()];
    }
    if (!verify_password($password, (string) $account['password'])) {
        record_failed_login($account['username']);
        return ['ok' => false, 'error' => 'Your current password is incorrect.'];
    }

    [$problem, $phone] = input_contact_check($new_phone, true);
    if ($problem) {
        return ['ok' => false, 'error' => $problem];
    }
    if ($phone === trim((string) $account['contact_no'])) {
        return ['ok' => false, 'error' => 'That is already your phone number.'];
    }

    $pdo->prepare('UPDATE users SET contact_no = ?, date_modified = NOW(), modified_by = ? WHERE id = ? AND archive IS NULL')
        ->execute([$phone, $id, $id]);
    otp_login_details_changed($pdo, 'staff', $id, (string) $account['email'], false, ['phone number'], 'you, from My Profile');
    staff_notify_chairmen($pdo, $id, 'changed their own phone number', staff_account_label($account), (string) $account['email']);

    clear_login_attempts($account['username']);
    log_activity($id, 'Changed own phone number from My Profile');
    return ['ok' => true];
}
