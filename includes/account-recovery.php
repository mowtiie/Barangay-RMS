<?php
/**
 * Resident self-service: forgot password, change password, change email, all on the one-time codes in
 * includes/otp.php.
 * - Forgot password answers the same for a known and an unknown account, and a wrong code is always
 *   "incorrect or expired".
 * - Wrong codes and passwords count toward the login_attempts lockout.
 * - A successful change signs out remembered devices and emails the OLD address a notice.
 * - Change email sends the code to the NEW address. SMS is only an option for forgot password, only on
 *   request, never when SMS_ENABLED=0.
 * - Residents cannot write user_logs (its FK points at staff users), so these events go to error_log.
 * Staff accounts are not covered: the System Administrator resets those.
 */

require_once __DIR__ . '/otp.php';
require_once __DIR__ . '/sms-helper.php'; // sms_enabled()

const RECOVERY_PENDING_SECONDS = 900; // 15 minutes to finish a reset / email change
const RECOVERY_PASSWORD_MIN = INPUT_PASSWORD_MIN;

/** Why a new password is not acceptable, or null if it is. */
function recovery_password_error(string $password, string $confirm): ?string
{
    if ($problem = input_password_error($password)) {
        return $problem;
    }
    if ($password !== $confirm) {
        return 'The two passwords do not match.';
    }
    return null;
}

function recovery_lockout_message(): string
{
    return 'Too many failed attempts. Please wait ' . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.';
}

/* ---------------------------------------------------------------------
 * 1. Forgot password
 * ------------------------------------------------------------------- */

/** The reset in progress for this browser, or null (none / expired). */
function recovery_reset_pending(): ?array
{
    $p = $_SESSION['pw_reset'] ?? null;
    if (!is_array($p) || time() - (int) ($p['since'] ?? 0) > RECOVERY_PENDING_SECONDS) {
        unset($_SESSION['pw_reset']);
        return null;
    }
    return $p;
}

/**
 * Start (or resend) a reset. Always answers the same way whether or not
 * the identifier matches an account (or has a mobile number); a throttled
 * resend is silent too, since "please wait" would reveal that the account
 * exists.
 *
 * @param string $channel 'email' (default) or 'sms' (the "Didn't get the email?" fallback)
 * @return array{ok: bool, error?: string, message?: string}
 */
function recovery_reset_send(PDO $pdo, string $identifier, string $channel = 'email'): array
{
    $channel = $channel === 'sms' ? 'sms' : 'email';
    if ($channel === 'sms' && !sms_enabled()) {
        return ['ok' => false, 'error' => 'Text messages are not available right now. Please use the email code.'];
    }

    $identifier = trim($identifier);
    if ($identifier === '' || mb_strlen($identifier) > 100) {
        return ['ok' => false, 'error' => 'Enter your username or email address.'];
    }
    if (login_is_locked_out($identifier)) {
        return ['ok' => false, 'error' => recovery_lockout_message()];
    }

    $id = null;
    $account = get_resident_from_db($identifier);
    if ($account && $account['verification_status'] === VERIFICATION_VERIFIED) {
        $id = (int) $account['id'];
        $destination = $channel === 'sms' ? trim((string) $account['contact_no']) : trim((string) $account['email']);
        $usable = $channel === 'sms'
            ? preg_match('/\d{7,}/', preg_replace('/\D/', '', $destination)) === 1
            : filter_var($destination, FILTER_VALIDATE_EMAIL) !== false;
        if ($usable) {
            $res = otp_issue($pdo, 'reset', 'reset:resident:' . $id, null, $id, $channel, $destination);
            if (!$res['ok']) {
                error_log("Password reset code not sent by {$channel} (resident #{$id}): " . $res['error']);
            }
        }
    }

    $_SESSION['pw_reset'] = [
        'identifier' => $identifier,
        'id' => $id,
        'since' => time(),
        'sent_at' => time(),
        'channel' => $channel,
        'hint' => recovery_destination_hint($identifier, $channel),
    ];
    $tail = 'It expires in ' . OTP_TTL_MINUTES . ' minutes. A new code can be requested once a minute.';
    return ['ok' => true, 'message' => $channel === 'sms'
        ? "If your account has a mobile number, we texted a 6-digit code to it. {$tail}"
        : "If an account matches, we emailed a 6-digit code to its email address. Check your Spam or Promotions folder. {$tail}"];
}

/**
 * Where the code went, worded the same for a known and an unknown account. Only an address the visitor
 * typed themselves is echoed back (masked); a username never reveals the email behind it.
 */
function recovery_destination_hint(string $identifier, string $channel): string
{
    if ($channel === 'sms') {
        return 'the mobile number on your account';
    }
    if (filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false) {
        [$local, $domain] = explode('@', $identifier, 2);
        return mb_substr($local, 0, 1) . str_repeat('*', max(2, min(6, mb_strlen($local) - 1))) . '@' . $domain;
    }
    return 'the email address on your account';
}

/** Seconds left on the resend wait and on the code, for the page's timers. */
function recovery_timers(array $pending): array
{
    $age = time() - (int) ($pending['sent_at'] ?? $pending['since']);
    return [
        'resend_in' => max(0, OTP_RESEND_SECONDS - $age),
        'expires_in' => max(0, OTP_TTL_MINUTES * 60 - $age),
    ];
}

/**
 * The 6-digit code was submitted. A right code unlocks the new-password step; a wrong one counts toward
 * the login_attempts lockout.
 *
 * @return array{ok: bool, error?: string, restart?: bool}
 */
function recovery_reset_verify(PDO $pdo, string $code): array
{
    $p = recovery_reset_pending();
    if (!$p) {
        return ['ok' => false, 'restart' => true, 'error' => 'This reset timed out. Please start again.'];
    }
    if (login_is_locked_out($p['identifier'])) {
        unset($_SESSION['pw_reset']);
        return ['ok' => false, 'restart' => true, 'error' => recovery_lockout_message()];
    }

    $generic = ['ok' => false, 'error' => 'That code is incorrect or has expired. Check the code, or request a new one.'];

    if ($p['id'] === null) { // no such account: behave exactly like a wrong code
        record_failed_login($p['identifier']);
        return $generic;
    }

    $res = otp_check($pdo, 'reset', 'reset:resident:' . (int) $p['id'], $code);
    if (!$res['ok']) {
        if (!empty($res['wrong'])) {
            record_failed_login($p['identifier']);
        }
        return $generic;
    }

    $_SESSION['pw_reset']['verified'] = true;
    $_SESSION['pw_reset']['since'] = time(); // a fresh window for choosing the password
    return ['ok' => true];
}

/**
 * The new password was submitted, after the code was verified.
 *
 * @return array{ok: bool, error?: string, restart?: bool}
 */
function recovery_reset_complete(PDO $pdo, string $password, string $confirm): array
{
    $p = recovery_reset_pending();
    if (!$p || empty($p['verified']) || $p['id'] === null) {
        return ['ok' => false, 'restart' => true, 'error' => 'This reset timed out. Please start again.'];
    }
    if ($err = recovery_password_error($password, $confirm)) {
        return ['ok' => false, 'error' => $err];
    }
    $id = (int) $p['id'];

    $account = otp_load_account($pdo, 'resident', $id);
    if (!$account) {
        unset($_SESSION['pw_reset']);
        return ['ok' => false, 'restart' => true, 'error' => 'This account can no longer sign in. Please visit the Barangay Hall.'];
    }

    // The code reached the account's email, so that address is proven too.
    $pdo->prepare('UPDATE resident_records SET password = ?, email_verified_at = COALESCE(email_verified_at, NOW()), date_modified = NOW() WHERE id = ? AND archive IS NULL')
        ->execute([hash_password($password), $id]);
    otp_login_details_changed($pdo, 'resident', $id, (string) $account['email'], false, ['password'], 'a password reset from the Residents Portal');

    clear_login_attempts($p['identifier']);
    unset($_SESSION['pw_reset']);
    error_log("Resident password reset: resident_records.id={$id}");
    return ['ok' => true];
}

/* ---------------------------------------------------------------------
 * 2. Change password (logged in)
 * ------------------------------------------------------------------- */

/** @return array{ok: bool, error?: string} */
function recovery_change_password(PDO $pdo, int $id, string $current, string $new, string $confirm): array
{
    $account = otp_load_account($pdo, 'resident', $id);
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

    $pdo->prepare('UPDATE resident_records SET password = ?, date_modified = NOW() WHERE id = ? AND archive IS NULL')
        ->execute([hash_password($new), $id]);
    otp_login_details_changed($pdo, 'resident', $id, (string) $account['email'], false, ['password'], 'you, from My Profile');

    clear_login_attempts($account['username']);
    session_regenerate_id(true);
    error_log("Resident changed password: resident_records.id={$id}");
    return ['ok' => true];
}

/* ---------------------------------------------------------------------
 * 3. Change email (logged in)
 * ------------------------------------------------------------------- */

/** The email change this resident has started and not finished, or null. */
function recovery_email_pending(int $id): ?array
{
    $p = $_SESSION['email_change'] ?? null;
    if (!is_array($p) || (int) ($p['id'] ?? 0) !== $id || time() - (int) ($p['since'] ?? 0) > RECOVERY_PENDING_SECONDS) {
        unset($_SESSION['email_change']);
        return null;
    }
    return $p;
}

/**
 * Step 1: current password + the new address; emails a code to the NEW one.
 *
 * @return array{ok: bool, error?: string, message?: string}
 */
function recovery_email_send(PDO $pdo, int $id, string $password, string $new_email): array
{
    $account = otp_load_account($pdo, 'resident', $id);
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
    if ($problem = input_email_error($new_email)) { // valid, and short enough for resident_records.email
        return ['ok' => false, 'error' => $problem];
    }
    if (mb_strtolower($new_email) === mb_strtolower(trim((string) $account['email']))) {
        return ['ok' => false, 'error' => 'That is already your email address.'];
    }
    $taken = $pdo->prepare('SELECT 1 FROM resident_records WHERE email = ? AND id <> ?');
    $taken->execute([$new_email, $id]);
    if ($taken->fetchColumn()) {
        return ['ok' => false, 'error' => 'That email address is already used by another account.'];
    }

    $res = otp_issue($pdo, 'email', 'email:resident:' . $id, null, $id, 'email', $new_email);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error']];
    }
    $_SESSION['email_change'] = ['id' => $id, 'email' => $new_email, 'since' => time()];
    return ['ok' => true, 'message' => 'We emailed a 6-digit code to ' . otp_mask_email($new_email) . '. Enter it below to confirm the change.'];
}

/**
 * Phone number (logged in): current password + the new number. No code is sent (SMS codes are only a login
 * fallback); the old email gets the usual notice and remembered devices are signed out.
 *
 * @return array{ok: bool, error?: string}
 */
function recovery_phone_change(PDO $pdo, int $id, string $password, string $new_phone): array
{
    $account = otp_load_account($pdo, 'resident', $id);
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

    $pdo->prepare('UPDATE resident_records SET contact_no = ?, date_modified = NOW() WHERE id = ? AND archive IS NULL')
        ->execute([$phone, $id]);
    otp_login_details_changed($pdo, 'resident', $id, (string) $account['email'], false, ['phone number'], 'you, from My Profile');

    clear_login_attempts($account['username']);
    error_log("Resident changed phone number: resident_records.id={$id}");
    return ['ok' => true];
}

/**
 * Step 2: the code from the new address. Only now does the email change.
 *
 * @return array{ok: bool, error?: string, restart?: bool}
 */
function recovery_email_verify(PDO $pdo, int $id, string $code): array
{
    $p = recovery_email_pending($id);
    $account = $p ? otp_load_account($pdo, 'resident', $id) : null;
    if (!$account) {
        return ['ok' => false, 'restart' => true, 'error' => 'This change timed out. Please start again.'];
    }
    if (login_is_locked_out($account['username'])) {
        unset($_SESSION['email_change']);
        return ['ok' => false, 'restart' => true, 'error' => recovery_lockout_message()];
    }

    $res = otp_check($pdo, 'email', 'email:resident:' . $id, $code);
    if (!$res['ok']) {
        if (!empty($res['wrong'])) {
            record_failed_login($account['username']);
        }
        return ['ok' => false, 'error' => $res['error'], 'restart' => !empty($res['expired'])];
    }

    $old_email = (string) $account['email'];
    try {
        $pdo->prepare('UPDATE resident_records SET email = ?, email_verified_at = NOW(), date_modified = NOW() WHERE id = ? AND archive IS NULL')
            ->execute([$p['email'], $id]);
    } catch (PDOException $e) {
        unset($_SESSION['email_change']);
        if ($e->getCode() === '23000') { // someone registered it in the meantime (UNIQUE email)
            return ['ok' => false, 'restart' => true, 'error' => 'That email address was just taken by another account. Please choose a different one.'];
        }
        error_log('recovery_email_verify: ' . $e->getMessage());
        return ['ok' => false, 'restart' => true, 'error' => 'Something went wrong while saving. Please try again.'];
    }

    // email_changed=false: the new address was just proven by the code, so
    // don't clear email_verified_at; the notice still goes to the OLD one.
    otp_login_details_changed($pdo, 'resident', $id, $old_email, false, ['email address'], 'you, from My Profile');

    clear_login_attempts($account['username']);
    unset($_SESSION['email_change']);
    error_log("Resident changed email: resident_records.id={$id}");
    return ['ok' => true];
}
