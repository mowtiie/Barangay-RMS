<?php
/**
 * One-time codes (docs/plans/OTP_PLAN.md): a resident confirms their email at registration, and after
 * a correct password both residents and ALL staff roles enter a code unless the browser is a
 * remembered device (includes/trusted-devices.php).
 * - The code goes by email first; SMS is a fallback the person asks for (the "Text the code" button, available at once), to
 *   save credits. Registration is email-only.
 * - 6 digits from random_int(), stored only as password_hash(), never logged; expires after
 *   OTP_TTL_MINUTES; OTP_MAX_ATTEMPTS wrong tries close it; a new code closes the previous one. Rate
 *   limits: OTP_RESEND_SECONDS between codes, OTP_HOURLY_LIMIT per account and OTP_IP_HOURLY_LIMIT per
 *   IP per hour. Wrong login codes also count toward the login_attempts lockout.
 * - Between password and code the session holds only $_SESSION['otp_pending'], never user_id /
 *   user_access, so every access check still fails. create_session() (which regenerates the id) runs
 *   only after the code is right.
 * - OTP_ENABLED=0 in .env switches it all off (blank = on), an emergency switch if mail or SMS fails
 *   during the defense. Deliberately not an admin toggle.
 * - Staff events go to the Audit Trail; residents cannot write user_logs (its FK points at staff
 *   users), so theirs go to error_log.
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/trusted-devices.php';

const OTP_TTL_MINUTES = 10;
const OTP_MAX_ATTEMPTS = 5;
const OTP_RESEND_SECONDS = 60;
const OTP_HOURLY_LIMIT = 5;
const OTP_IP_HOURLY_LIMIT = 15;
const OTP_PENDING_SECONDS = 600;
const OTP_REGISTER_CONFIRM_SECONDS = 1800; // a confirmed email stays confirmed this long while the form is filled in

/** .env OTP_ENABLED, blank/missing means ON. */
function otp_enabled(): bool
{
    global $env;
    if (function_exists('app_read_only') && app_read_only()) {
        return false; // a downtime copy is offline, so no code can be emailed
    }
    $val = strtolower(trim((string) ($env['OTP_ENABLED'] ?? '')));
    return !in_array($val, ['0', 'false', 'off', 'no'], true);
}

/** m•••@gmail.com */
function otp_mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, min(2, max(1, mb_strlen($local) - 1))) . '•••@' . $domain;
}

/** •••••••4567 */
function otp_mask_phone(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone);
    return '•••••••' . substr($digits, -4);
}

function otp_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/* ---------------------------------------------------------------------
 * Issuing and checking codes
 * ------------------------------------------------------------------- */

/** Seconds left before another code may go out on $channel (only codes that actually went out count). */
function otp_resend_wait(PDO $pdo, string $account_key, string $channel): int
{
    $stmt = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, MAX(date_added), NOW()) FROM otp_codes WHERE account_key = ? AND channel = ? AND send_failed = 0'
    );
    $stmt->execute([$account_key, $channel]);
    $since = $stmt->fetchColumn();
    return $since === null || $since === false ? 0 : max(0, OTP_RESEND_SECONDS - (int) $since);
}

/**
 * Create and send a code. $account_key groups one person's codes
 * ('user:3', 'resident:151', 'register:<email>').
 *
 * @return array{ok: bool, error?: string, retry_after?: int}
 */
function otp_issue(PDO $pdo, string $purpose, string $account_key, ?int $user_id, ?int $resident_id, string $channel, string $destination): array
{
    // The resend wait is per channel, so switching email <-> SMS is immediate; the hourly caps below still bound the total.
    $wait = otp_resend_wait($pdo, $account_key, $channel);
    if ($wait > 0) {
        return ['ok' => false, 'error' => "Please wait {$wait} seconds before requesting a new code.", 'retry_after' => $wait];
    }

    // Hourly caps, per account and per IP.
    foreach ([
        ['SELECT COUNT(*), TIMESTAMPDIFF(SECOND, MIN(date_added), NOW()) FROM otp_codes WHERE account_key = ? AND send_failed = 0 AND date_added > NOW() - INTERVAL 1 HOUR', $account_key, OTP_HOURLY_LIMIT],
        ['SELECT COUNT(*), TIMESTAMPDIFF(SECOND, MIN(date_added), NOW()) FROM otp_codes WHERE ip_address = ? AND date_added > NOW() - INTERVAL 1 HOUR', otp_ip(), OTP_IP_HOURLY_LIMIT],
    ] as [$sql, $param, $limit]) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$param]);
        [$count, $age] = $stmt->fetch(PDO::FETCH_NUM);
        if ((int) $count >= $limit) {
            $minutes = max(1, (int) ceil((3600 - (int) $age) / 60));
            return ['ok' => false, 'error' => "Too many codes requested. Please try again in {$minutes} minute" . ($minutes === 1 ? '' : 's') . '.', 'retry_after' => $minutes * 60];
        }
    }

    // A new code replaces any earlier open one.
    $pdo->prepare('UPDATE otp_codes SET expires_at = NOW() WHERE account_key = ? AND purpose = ? AND consumed_at IS NULL AND expires_at > NOW()')
        ->execute([$account_key, $purpose]);

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare(
        'INSERT INTO otp_codes (purpose, account_key, user_id, resident_id, channel, destination, code_hash, expires_at, ip_address, date_added)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL ? MINUTE, ?, NOW())'
    )->execute([$purpose, $account_key, $user_id, $resident_id, $channel, $destination, password_hash($code, PASSWORD_DEFAULT), OTP_TTL_MINUTES, otp_ip()]);
    $otp_id = (int) $pdo->lastInsertId();

    $sent = otp_deliver($channel, $destination, $code, $purpose);
    if (!$sent['ok']) {
        $pdo->prepare('UPDATE otp_codes SET send_failed = 1, expires_at = NOW() WHERE id = ?')->execute([$otp_id]);
        error_log("OTP {$channel} send failed ({$account_key}): " . $sent['error']);
        return ['ok' => false, 'error' => $channel === 'sms'
            ? 'We couldn\'t send the text message right now. Please try again in a moment.'
            : 'We couldn\'t send the email right now. Please try again in a moment.'];
    }
    return ['ok' => true];
}

/**
 * Check a code against the account's newest open code.
 *
 * @return array{ok: bool, error?: string, wrong?: bool, expired?: bool, channel?: string}
 */
function otp_check(PDO $pdo, string $purpose, string $account_key, string $code): array
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        return ['ok' => false, 'error' => 'Enter the 6-digit code.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, code_hash, attempts, channel FROM otp_codes
         WHERE account_key = ? AND purpose = ? AND consumed_at IS NULL AND send_failed = 0 AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$account_key, $purpose]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || (int) $row['attempts'] >= OTP_MAX_ATTEMPTS) {
        return ['ok' => false, 'expired' => true, 'error' => 'This code has expired. Please send a new one.'];
    }

    if (!password_verify($code, $row['code_hash'])) {
        $left = OTP_MAX_ATTEMPTS - (int) $row['attempts'] - 1;
        $pdo->prepare($left > 0
            ? 'UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?'
            : 'UPDATE otp_codes SET attempts = attempts + 1, expires_at = NOW() WHERE id = ?')
            ->execute([$row['id']]);
        return $left > 0
            ? ['ok' => false, 'wrong' => true, 'error' => "That code is incorrect. {$left} " . ($left === 1 ? 'try' : 'tries') . ' left.']
            : ['ok' => false, 'wrong' => true, 'expired' => true, 'error' => 'That code is incorrect, and it has been cancelled after too many tries. Please send a new one.'];
    }

    // Single use: only the request that flips consumed_at wins.
    $use = $pdo->prepare('UPDATE otp_codes SET consumed_at = NOW() WHERE id = ? AND consumed_at IS NULL');
    $use->execute([$row['id']]);
    if ($use->rowCount() !== 1) {
        return ['ok' => false, 'expired' => true, 'error' => 'This code was already used. Please send a new one.'];
    }
    return ['ok' => true, 'channel' => $row['channel']];
}

/**
 * Send the code by email or SMS. Never throws.
 *
 * @return array{ok: bool, error: ?string}
 */
function otp_deliver(string $channel, string $destination, string $code, string $purpose): array
{
    $why = match ($purpose) {
        'register' => 'to confirm your email and finish registering',
        'reset'    => 'to reset your password',
        'email'    => 'to confirm your new email address',
        'staff_pw' => 'to reset your staff password',
        default    => 'to log in',
    };

    if ($channel === 'sms') {
        require_once __DIR__ . '/sms-helper.php';
        // Straight to Semaphore, NOT send_sms_notification(): that one
        // writes the message to sms_log, and a code must never be stored.
        $res = semaphore_send_sms($destination, BARANGAY_NAME . ": {$code} is your code {$why}. Valid " . OTP_TTL_MINUTES . ' minutes. Never share it.');
        return ['ok' => $res['ok'], 'error' => $res['error']];
    }

    [$subject, $html, $text] = otp_email_message($code, $purpose);
    $res = mail_send($destination, $subject, $html, $text);
    return ['ok' => $res['ok'], 'error' => $res['error']];
}

/** @return array{0: string, 1: string, 2: string} [subject, html, text] */
function otp_email_message(string $code, string $purpose): array
{
    require_once __DIR__ . '/mail-helper.php';
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    // The code is in the subject so it can be read from the phone's
    // notification without opening the email (docs/plans/OTP_PLAN.md §8b).
    $subject = "{$code} is your " . BARANGAY_NAME . " verification code";
    [$title, $intro] = match ($purpose) {
        'register' => ['Confirm your email address',
            'Thank you for registering with the ' . BARANGAY_NAME . ' Residents Portal. Enter the code below on the registration page to confirm your email address.'],
        'reset'    => ['Reset your password',
            'We received a request to reset the password of your ' . BARANGAY_NAME . ' Residents Portal account. Enter the code below on the reset page to choose a new password.'],
        'email'    => ['Confirm your new email address',
            'Someone asked to use this email address for a ' . BARANGAY_NAME . ' Residents Portal account. Enter the code below on the My Profile page to confirm it.'],
        'staff_pw' => ['Reset your staff password',
            'We received a request to reset the password of your ' . BARANGAY_NAME . ' staff account. Enter the code below on the staff password page to choose a new password.'],
        default    => ['Your login verification code',
            'We received a request to sign in to your ' . BARANGAY_NAME . ' account. Enter the code below to finish logging in.'],
    };
    $minutes = OTP_TTL_MINUTES;

    $html = mail_layout($title, "Your code is {$code}. It expires in {$minutes} minutes.",
        '<p style="margin:0 0 4px;">Good day,</p>'
        . '<p style="margin:0;">' . $e($intro) . '</p>'
        . mail_callout(
            '<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#1e3a8a;font-weight:600;">Verification code</div>'
            . '<div style="font-size:34px;font-weight:700;letter-spacing:8px;color:#111827;margin:6px 0 4px;font-family:Consolas,Menlo,monospace;">' . $e($code) . '</div>'
            . '<div style="font-size:13px;color:#4b5563;">Valid for ' . $minutes . ' minutes</div>'
        )
        . mail_note('<strong style="color:#374151;">Keep this code private.</strong> Barangay staff will never ask for it. '
            . 'If you did not request this code, you can safely ignore this email; your account stays secure, '
            . 'and someone may have entered your email address by mistake.')
    );
    $text = mail_text_layout($title,
        "Good day,\n\n{$intro}\n\nVerification code: {$code}\nValid for {$minutes} minutes.\n\n"
        . "Keep this code private. Barangay staff will never ask for it. If you did not request this code, "
        . "you can safely ignore this email.");

    return [$subject, $html, $text];
}

/* ---------------------------------------------------------------------
 * Login (residents and staff)
 * ------------------------------------------------------------------- */

/** account_key for an account, e.g. 'user:3' / 'resident:151'. */
function otp_account_key(string $type, int $id): string
{
    return ($type === 'staff' ? 'user:' : 'resident:') . $id;
}

/**
 * Reload the account behind a login; null if it can no longer log in
 * (archived, demoted to Pending, weeded, ...). Staff rows carry
 * access_name, like get_user_from_db().
 */
function otp_load_account(PDO $pdo, string $type, int $id): ?array
{
    $stmt = $type === 'staff'
        ? $pdo->prepare('SELECT u.*, ua.access_name FROM users u JOIN user_access ua ON u.user_access = ua.id WHERE u.id = ? AND u.archive IS NULL')
        : $pdo->prepare("SELECT * FROM resident_records WHERE id = ? AND username IS NOT NULL AND archive IS NULL
                           AND residency_status = 'Active' AND verification_status = ?");
    $stmt->execute($type === 'staff' ? [$id] : [$id, VERIFICATION_VERIFIED]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** The pending login for $type, or null if there is none / it expired. */
function otp_login_pending(string $type): ?array
{
    $p = $_SESSION['otp_pending'] ?? null;
    if (!is_array($p) || ($p['type'] ?? null) !== $type) {
        return null;
    }
    if (time() - (int) $p['since'] > OTP_PENDING_SECONDS) {
        unset($_SESSION['otp_pending']);
        return null;
    }
    return $p;
}

/**
 * Called by a login page once the password is right. Either finishes the
 * login straight away (OTP off, or a remembered device) or starts the
 * code step and emails the first code.
 *
 * @param string $identifier what was typed in the login field (the lockout key)
 * @return array{done: bool, redirect?: string, otp?: array}
 *         done = logged in; otherwise 'otp' is the code-step state for the UI
 */
function otp_login_begin(PDO $pdo, string $type, array $account, string $identifier): array
{
    $id = (int) $account['id'];

    if (!otp_enabled()) {
        return ['done' => true, 'redirect' => otp_login_complete($pdo, $type, $account, 'login code step is switched off')];
    }
    if (trusted_device_check($pdo, $type, $id)) {
        return ['done' => true, 'redirect' => otp_login_complete($pdo, $type, $account, 'remembered device')];
    }

    $_SESSION['otp_pending'] = ['type' => $type, 'id' => $id, 'identifier' => $identifier, 'since' => time()];

    $email = trim((string) ($account['email'] ?? ''));
    $state = otp_login_state($account);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $state['error'] = $state['can_sms']
            ? 'There\'s no email address on your account. Use the text message option below.'
            : 'There\'s no email address or mobile number on your account. Please visit the Barangay Hall to update your details.';
        return ['done' => false, 'otp' => $state];
    }

    $res = otp_issue($pdo, 'login', otp_account_key($type, $id), $type === 'staff' ? $id : null, $type === 'resident' ? $id : null, 'email', $email);
    if (!$res['ok']) {
        $state['error'] = $res['error'] . ($state['can_sms'] ? ' You can also get the code by text message.' : '');
        $state['resend_in'] = $res['retry_after'] ?? 0;
    } elseif ($type === 'staff') {
        log_activity($id, 'Login code sent (email)');
    }
    return ['done' => false, 'otp' => $state];
}

/** What the code screen needs to show: masked destinations, buttons. */
function otp_login_state(array $account): array
{
    $email = trim((string) ($account['email'] ?? ''));
    $phone = trim((string) ($account['contact_no'] ?? ''));
    require_once __DIR__ . '/sms-helper.php';
    return [
        'destination' => filter_var($email, FILTER_VALIDATE_EMAIL) ? otp_mask_email($email) : null,
        'can_sms'     => sms_enabled() && $phone !== '' && preg_match('/\d{7,}/', preg_replace('/\D/', '', $phone)) === 1,
        'sms_to'      => $phone !== '' ? otp_mask_phone($phone) : null,
        'channel'     => 'email',
        'resend_in'   => OTP_RESEND_SECONDS,
        'sms_in'      => 0,
        'error'       => null,
    ];
}

/**
 * "Resend" / the email <-> SMS switch on the code screen.
 *
 * @return array{ok: bool, error?: string, message?: string, restart?: bool, resend_in?: int}
 */
function otp_login_resend(PDO $pdo, string $type, string $channel): array
{
    $p = otp_login_pending($type);
    $account = $p ? otp_load_account($pdo, $type, (int) $p['id']) : null;
    if (!$account) {
        unset($_SESSION['otp_pending']);
        return ['ok' => false, 'restart' => true, 'error' => 'Your login timed out. Please log in again.'];
    }

    $id = (int) $account['id'];
    $destination = $channel === 'sms' ? trim((string) $account['contact_no']) : trim((string) $account['email']);
    if ($channel === 'sms' ? !otp_login_state($account)['can_sms'] : !filter_var($destination, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => $channel === 'sms' ? 'There\'s no mobile number on your account.' : 'There\'s no email address on your account.'];
    }

    $res = otp_issue($pdo, 'login', otp_account_key($type, $id), $type === 'staff' ? $id : null, $type === 'resident' ? $id : null, $channel, $destination);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error'], 'channel' => $channel, 'resend_in' => $res['retry_after'] ?? 0];
    }
    if ($type === 'staff') {
        log_activity($id, 'Login code sent (' . $channel . ')');
    }
    return [
        'ok' => true,
        'channel' => $channel,
        'destination' => $channel === 'sms' ? otp_mask_phone($destination) : otp_mask_email($destination),
        'resend_in' => OTP_RESEND_SECONDS,
        'message' => $channel === 'sms'
            ? 'We texted a new code to ' . otp_mask_phone($destination) . '.'
            : 'We emailed a new code to ' . otp_mask_email($destination) . '.',
    ];
}

/**
 * The code was submitted on the login code screen.
 *
 * @return array{ok: bool, redirect?: string, error?: string, restart?: bool, expired?: bool}
 */
function otp_login_verify(PDO $pdo, string $type, string $code, bool $remember): array
{
    $p = otp_login_pending($type);
    $account = $p ? otp_load_account($pdo, $type, (int) $p['id']) : null;
    if (!$account) {
        unset($_SESSION['otp_pending']);
        return ['ok' => false, 'restart' => true, 'error' => 'Your login timed out. Please log in again.'];
    }

    $id = (int) $account['id'];
    if (login_is_locked_out($p['identifier'])) {
        unset($_SESSION['otp_pending']);
        return ['ok' => false, 'restart' => true, 'error' => 'Too many failed attempts. Please wait ' . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.'];
    }

    $res = otp_check($pdo, 'login', otp_account_key($type, $id), $code);
    if (!$res['ok']) {
        if (!empty($res['wrong'])) { // a real wrong guess (not "expired" / "enter 6 digits")
            record_failed_login($p['identifier']);
            if ($type === 'staff') {
                log_activity($id, 'Failed login code attempt');
            } else {
                error_log("Failed login code attempt: resident_records.id={$id}");
            }
        }
        return $res;
    }

    unset($_SESSION['otp_pending']);
    clear_login_attempts($p['identifier']);
    if ($res['channel'] === 'email' && empty($account['email_verified_at'])) {
        // An emailed login code proves the address too (existing accounts).
        $pdo->prepare($type === 'staff'
            ? 'UPDATE users SET email_verified_at = NOW() WHERE id = ?'
            : 'UPDATE resident_records SET email_verified_at = NOW() WHERE id = ?')->execute([$id]);
    }
    $redirect = otp_login_complete($pdo, $type, $account, 'login code verified');
    if ($remember) {
        trusted_device_remember($pdo, $type, $id);
        if ($type === 'staff') {
            log_activity($id, 'Remembered this device for ' . TRUSTED_DEVICE_DAYS . ' days');
        }
    }
    return ['ok' => true, 'redirect' => $redirect];
}

/** Creates the real session and returns where to send the browser. */
function otp_login_complete(PDO $pdo, string $type, array $account, string $how): string
{
    $id = (int) $account['id'];
    unset($_SESSION['otp_pending']);

    if ($type === 'staff') {
        create_session($id, $account['username'], $account['access_name'], $account['profile_pic']);
        log_activity($id, "Logged in ({$how})");
        return admin_landing_url();
    }

    create_session($id, $account['username'], ROLE_RESIDENT);
    // No log_activity(): user_logs.user_id is FK'd to staff `users`.
    error_log("Resident login ({$how}): resident_records.id={$id}");
    return resident_landing_url();
}

/* ---------------------------------------------------------------------
 * Registration (residents): confirm the email before submitting
 * ------------------------------------------------------------------- */

function otp_register_key(string $email): string
{
    return 'register:' . mb_strtolower(trim($email));
}

/** @return array{ok: bool, error?: string, message?: string, resend_in?: int} */
function otp_register_send(PDO $pdo, string $email): array
{
    $email = trim($email);
    if ($problem = input_email_error($email)) { // valid, and short enough for resident_records.email
        return ['ok' => false, 'error' => $problem];
    }
    // Registration already says this on submit; saying it before sending a
    // code avoids emailing someone who already has an account.
    $stmt = $pdo->prepare('SELECT 1 FROM resident_records WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'That email is already registered. Log in instead, or use a different email.'];
    }

    $res = otp_issue($pdo, 'register', otp_register_key($email), null, null, 'email', $email);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error'], 'resend_in' => $res['retry_after'] ?? 0];
    }
    unset($_SESSION['otp_register_email']);
    return ['ok' => true, 'resend_in' => OTP_RESEND_SECONDS,
            'message' => 'We emailed a 6-digit code to ' . otp_mask_email($email) . '. Check your Spam or Promotions folder if you don\'t see it.'];
}

/** @return array{ok: bool, error?: string, expired?: bool} */
function otp_register_verify(PDO $pdo, string $email, string $code): array
{
    $res = otp_check($pdo, 'register', otp_register_key($email), $code);
    if ($res['ok']) {
        $_SESSION['otp_register_email'] = ['email' => mb_strtolower(trim($email)), 'at' => time()];
    }
    return $res;
}

/** The email this session confirmed recently, or null (lets register.php restore it after a refresh). */
function otp_register_confirmed_email(): ?string
{
    $c = $_SESSION['otp_register_email'] ?? null;
    if (is_array($c) && time() - (int) $c['at'] <= OTP_REGISTER_CONFIRM_SECONDS) {
        return (string) $c['email'];
    }
    return null;
}

/** True when this session confirmed $email recently (register.php's submit check). */
function otp_register_email_confirmed(string $email): bool
{
    $c = $_SESSION['otp_register_email'] ?? null;
    return is_array($c)
        && $c['email'] === mb_strtolower(trim($email))
        && time() - (int) $c['at'] <= OTP_REGISTER_CONFIRM_SECONDS;
}

/* ---------------------------------------------------------------------
 * Changed login details (docs/plans/OTP_PLAN.md §8a)
 * ------------------------------------------------------------------- */

/**
 * Someone (the System Administrator for staff, the Secretary/Chairman for
 * residents) changed an account's email, mobile number or password.
 * Signs out its remembered devices, clears email_verified_at if the email
 * changed, and emails the OLD address so the owner finds out even if the
 * new address isn't theirs. Never throws.
 *
 * @param string[] $changed human labels, e.g. ['email address', 'password']
 */
function otp_login_details_changed(PDO $pdo, string $type, int $id, ?string $old_email, bool $email_changed, array $changed, string $changed_by): void
{
    if (!$changed) {
        return;
    }
    try {
        trusted_devices_revoke_all($pdo, $type, $id);
        if ($email_changed) {
            $pdo->prepare($type === 'staff'
                ? 'UPDATE users SET email_verified_at = NULL WHERE id = ?'
                : 'UPDATE resident_records SET email_verified_at = NULL WHERE id = ?')->execute([$id]);
        }
    } catch (PDOException $e) {
        error_log('otp_login_details_changed: ' . $e->getMessage());
    }

    if (!$old_email || !filter_var($old_email, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    require_once __DIR__ . '/mail-helper.php';
    require_once __DIR__ . '/barangay-settings.php';

    $what = count($changed) > 1 ? implode(', ', array_slice($changed, 0, -1)) . ' and ' . end($changed) : $changed[0];
    $verb = count($changed) > 1 ? 'were' : 'was';
    // The database's clock, like every stored timestamp (PHP's own
    // timezone setting can differ from it).
    $when = date('F j, Y g:i A', strtotime((string) $pdo->query('SELECT NOW()')->fetchColumn()));

    [$subject, $html, $text] = otp_details_changed_message($type, $what, $verb, $changed_by, $when);
    $res = mail_send($old_email, $subject, $html, $text);
    if (!$res['ok']) {
        error_log("Login-details-changed notice to {$type} #{$id} failed: " . $res['error']);
    }
}

/** @return array{0: string, 1: string, 2: string} [subject, html, text] */
function otp_details_changed_message(string $type, string $what, string $verb, string $changed_by, string $when): array
{
    require_once __DIR__ . '/mail-helper.php';
    $who = $type === 'staff' ? 'the Barangay Chairman' : 'the Barangay Hall';
    $account = $type === 'staff' ? 'staff account' : 'Residents Portal account';
    $contact = implode(' · ', array_filter([barangay_setting('contact_phone'), barangay_setting('contact_email')]));
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $title = 'Your login details were changed';
    $summary = "The {$what} on your {$account} {$verb} changed.";

    $detail_row = fn($label, $value) => '<tr>'
        . '<td style="padding:8px 0;border-bottom:1px solid #e5e7eb;color:#6b7280;width:38%;vertical-align:top;font-size:14px;">' . $e($label) . '</td>'
        . '<td style="padding:8px 0;border-bottom:1px solid #e5e7eb;vertical-align:top;font-size:14px;color:#111827;">' . $e($value) . '</td></tr>';

    $html = mail_layout($title, $summary,
        '<p style="margin:0 0 4px;">Good day,</p>'
        . '<p style="margin:0 0 16px;">This is a security notice. ' . $e($summary) . '</p>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:0 0 18px;">'
        . $detail_row('What changed', ucfirst($what))
        . $detail_row('Changed by', ucfirst($changed_by))
        . $detail_row('Date and time', $when)
        . '</table>'
        . '<p style="margin:0;">For your protection, every device that was remembered on your account has been signed out. '
        . 'You will need to enter a verification code the next time you log in.</p>'
        . '<div style="margin:20px 0 0;padding:14px 16px;background:#fef2f2;border-left:4px solid #dc2626;border-radius:4px;font-size:14px;color:#7f1d1d;">'
        . '<strong>Did not request this change?</strong> Contact ' . $e($who) . ' right away'
        . ($contact !== '' ? ': ' . $e($contact) : '') . '.</div>'
    );
    $text = mail_text_layout($title,
        "Good day,\n\nThis is a security notice. {$summary}\n\n"
        . 'What changed:   ' . ucfirst($what) . "\n"
        . "Changed by:     {$changed_by}\n"
        . "Date and time:  {$when}\n\n"
        . "For your protection, every device that was remembered on your account has been signed out.\n\n"
        . "Did not request this change? Contact {$who} right away" . ($contact !== '' ? ": {$contact}" : '') . '.');

    return ['Security notice: your ' . BARANGAY_NAME . ' login details were changed', $html, $text];
}

/* ---------------------------------------------------------------------
 * The code-entry screen (shared markup; behaviour in assets/js/ui.js
 * initOtpSteps()). Used by the resident login modal, the mobile login
 * page and the staff verify-otp.php page.
 * ------------------------------------------------------------------- */

/**
 * @param string     $prefix   unique id prefix on the page
 * @param string     $endpoint where the code / resend requests POST (JSON)
 * @param array|null $state    otp_login_state() output to show right away
 *                             (staff page), or null for "hidden until the
 *                             password step succeeds" (resident modal)
 * @param string     $back_url staff: back to the login page; '' = the JS
 *                             "back" button returns to the password form
 */
function render_otp_step(string $prefix, string $endpoint, ?array $state, string $back_url = ''): void
{
    $p = htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8');
    ?>
    <div class="otp-step" id="<?= $p ?>-otp" data-otp-step data-endpoint="<?= esc($endpoint) ?>"
         data-state="<?= esc(json_encode($state)) ?>"<?= $state === null ? ' hidden' : '' ?>>
        <h2 class="otp-title">Enter your login code</h2>
        <p class="otp-sent" data-otp-sent>
            We <span data-otp-verb>emailed</span> a 6-digit code to <strong data-otp-dest></strong>.
            It expires in <?= OTP_TTL_MINUTES ?> minutes. Check your Spam or Promotions folder if you don't see it.
        </p>
        <div class="alert alert-error" data-otp-error hidden></div>
        <div class="alert alert-success" data-otp-info hidden></div>

        <form data-otp-form novalidate>
            <?= csrf_input() ?>
            <div class="form-group">
                <label for="<?= $p ?>-otp-code">6-digit code</label>
                <input type="text" id="<?= $p ?>-otp-code" name="code" class="form-input otp-input"
                       inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
            </div>
            <div class="form-group">
                <label class="otp-remember">
                    <input type="checkbox" name="remember" value="1">
                    Remember this device for <?= TRUSTED_DEVICE_DAYS ?> days
                </label>
                <span class="form-help">Don't tick this on a shared or public computer.</span>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Verify</button>
        </form>

        <div class="otp-links">
            <p data-otp-resend-row>
                <button type="button" class="btn-link" data-otp-resend disabled>Resend code</button>
                <span class="text-muted" data-otp-countdown></span>
            </p>
            <div class="otp-switch" data-otp-switch hidden>
                <p class="text-muted" data-otp-switch-label>Can't get the email?</p>
                <button type="button" class="btn btn-secondary" style="width:100%;" data-otp-switch-btn></button>
                <span class="text-muted" data-otp-switch-countdown></span>
            </div>
            <p class="text-muted" data-otp-help hidden>No mobile number on your account. Visit the Barangay Hall to update your details.</p>
            <p>
                <?php if ($back_url !== ''): ?>
                    <a href="<?= esc($back_url) ?>" class="btn-link">&larr; Back to login</a>
                <?php else: ?>
                    <button type="button" class="btn-link" data-otp-back>&larr; Back to login</button>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php
}

/**
 * Handles a POST from the code screen ($_POST action=verify|resend) for a
 * pending $type login and returns the JSON-ready response. Used by
 * modules/resident/otp.php and modules/admin/verify-otp.php.
 */
function otp_handle_login_post(PDO $pdo, string $type): array
{
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        return ['ok' => false, 'error' => 'Your session expired. Please refresh the page and log in again.', 'restart' => true];
    }
    return match ($_POST['action'] ?? '') {
        'verify' => otp_login_verify($pdo, $type, (string) ($_POST['code'] ?? ''), !empty($_POST['remember'])),
        'resend' => otp_login_resend($pdo, $type, ($_POST['channel'] ?? '') === 'sms' ? 'sms' : 'email'),
        default  => ['ok' => false, 'error' => 'Unknown action.'],
    };
}
