<?php
/**
 * Staff account safeguards (docs/plans/STAFF_ACCOUNTS_PLAN.md):
 * - the last-administrator count, so the system never loses its only admin;
 * - notices to the Chairman when a staff account is created, changed or archived (best effort, never blocks the action);
 * - a staff member who forgot their password resets it with an emailed code (the staff counterpart of
 *   includes/account-recovery.php); a password the administrator sets is temporary (users.must_change_password).
 */

require_once __DIR__ . '/account-recovery.php'; // otp, recovery_password_error(), recovery_lockout_message()
require_once __DIR__ . '/mail-helper.php';
require_once __DIR__ . '/trusted-devices.php';

/** Active System Administrators, optionally not counting one account. */
function staff_active_admin_count(PDO $pdo, ?int $excluding_id = null): int
{
    $sql = 'SELECT COUNT(*) FROM users u JOIN user_access a ON a.id = u.user_access WHERE u.archive IS NULL AND a.access_name = ?';
    $params = [ROLE_ADMIN];
    if ($excluding_id !== null) {
        $sql .= ' AND u.id <> ?';
        $params[] = $excluding_id;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/** "First Last (Role)" for an account row that has fname, lname and access_name. */
function staff_account_label(array $user): string
{
    return trim($user['fname'] . ' ' . $user['lname']) . ' (' . $user['access_name'] . ')';
}

/**
 * Tell every active Chairman that an account was created or changed (except the person the change is about, who is told
 * separately). Best effort: a mail failure is logged and the action that triggered it has already happened.
 */
function staff_notify_chairmen(PDO $pdo, int $actor_id, string $what, string $target, ?string $about_email = null): void
{
    try {
        $stmt = $pdo->prepare('SELECT fname, lname FROM users WHERE id = ?');
        $stmt->execute([$actor_id]);
        $actor = $stmt->fetch();
        $actor_name = $actor ? trim($actor['fname'] . ' ' . $actor['lname']) : 'A System Administrator';

        $stmt = $pdo->prepare(
            'SELECT u.id, u.fname, u.email FROM users u JOIN user_access a ON a.id = u.user_access
             WHERE a.access_name = ? AND u.archive IS NULL AND u.id <> ?'
        );
        $stmt->execute([ROLE_CHAIRMAN, $actor_id]);
        $when = date('F j, Y g:i A', strtotime((string) $pdo->query('SELECT NOW()')->fetchColumn()));
        $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $subject = 'Staff account change: ' . $what;

        foreach ($stmt->fetchAll() as $chairman) {
            if (!filter_var($chairman['email'], FILTER_VALIDATE_EMAIL) || ($about_email !== null && strcasecmp($chairman['email'], $about_email) === 0)) {
                continue;
            }
            $line = $actor_name . ' ' . $what . ': ' . $target . '.';
            $html = mail_layout('Staff account change', $line,
                '<p style="margin:0 0 4px;">Good day ' . $e($chairman['fname']) . ',</p>'
                . '<p style="margin:0;">' . $e($line) . '</p>'
                . mail_callout('<div style="font-size:13px;color:#4b5563;">' . $e($when) . '</div>')
                . mail_note('If you did not expect this change, open the Audit Trail (Reports, Audit Trail) and check it with the System Administrator.')
            );
            $text = mail_text_layout('Staff account change',
                "Good day {$chairman['fname']},\n\n{$line}\n{$when}\n\nIf you did not expect this change, open the Audit Trail (Reports, Audit Trail) and check it with the System Administrator.");
            $res = mail_send($chairman['email'], $subject, $html, $text);
            if (!$res['ok']) {
                error_log("Staff account notice to Chairman #{$chairman['id']} failed: " . $res['error']);
            }
        }
    } catch (Throwable $t) {
        error_log('staff_notify_chairmen: ' . $t->getMessage());
    }
}

/* ---------------------------------------------------------------------
 * Choose or reset your own password (no login needed)
 * ------------------------------------------------------------------- */

const STAFF_PW_PURPOSE = 'staff_pw';

function staff_pw_key(int $id): string
{
    return 'staffpw:' . $id;
}

/** The setup in progress for this browser, or null (none / expired). */
function staff_pw_pending(): ?array
{
    $p = $_SESSION['staff_pw'] ?? null;
    if (!is_array($p) || time() - (int) ($p['since'] ?? 0) > RECOVERY_PENDING_SECONDS) {
        unset($_SESSION['staff_pw']);
        return null;
    }
    return $p;
}

/**
 * Start (or resend) a code. Answers the same way whether or not the identifier matches an account.
 *
 * @return array{ok: bool, error?: string, message?: string}
 */
function staff_pw_send(PDO $pdo, string $identifier): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || mb_strlen($identifier) > 100) {
        return ['ok' => false, 'error' => 'Enter your username or email address.'];
    }
    if (login_is_locked_out($identifier)) {
        return ['ok' => false, 'error' => recovery_lockout_message()];
    }

    $id = null;
    $user = get_user_from_db($identifier);
    if ($user) {
        $id = (int) $user['id'];
        $email = trim((string) $user['email']);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $res = otp_issue($pdo, STAFF_PW_PURPOSE, staff_pw_key($id), $id, null, 'email', $email);
            if ($res['ok']) {
                log_activity($id, 'Password code sent (email)');
            } else {
                error_log("Staff password code not sent (user #{$id}): " . $res['error']);
            }
        }
    }

    $_SESSION['staff_pw'] = ['identifier' => $identifier, 'id' => $id, 'since' => time()];
    return ['ok' => true, 'message' => 'If an account matches, we emailed a 6-digit code to its email address. It expires in '
        . OTP_TTL_MINUTES . ' minutes. A new code can be requested once a minute.'];
}

/**
 * The code and the new password were submitted.
 *
 * @return array{ok: bool, error?: string, restart?: bool}
 */
function staff_pw_complete(PDO $pdo, string $code, string $password, string $confirm): array
{
    $p = staff_pw_pending();
    if (!$p) {
        return ['ok' => false, 'restart' => true, 'error' => 'This took too long. Please start again.'];
    }
    if (login_is_locked_out($p['identifier'])) {
        unset($_SESSION['staff_pw']);
        return ['ok' => false, 'restart' => true, 'error' => recovery_lockout_message()];
    }
    // Password rules first: a code is single-use, so do not burn it on a typo.
    if ($err = recovery_password_error($password, $confirm)) {
        return ['ok' => false, 'error' => $err];
    }

    $generic = ['ok' => false, 'error' => 'That code is incorrect or has expired. Check the code, or request a new one.'];
    if ($p['id'] === null) {
        record_failed_login($p['identifier']);
        return $generic;
    }
    $id = (int) $p['id'];

    $res = otp_check($pdo, STAFF_PW_PURPOSE, staff_pw_key($id), $code);
    if (!$res['ok']) {
        if (!empty($res['wrong'])) {
            record_failed_login($p['identifier']);
        }
        return $generic;
    }

    $account = otp_load_account($pdo, 'staff', $id);
    if (!$account) {
        unset($_SESSION['staff_pw']);
        return ['ok' => false, 'restart' => true, 'error' => 'This account can no longer sign in. Please ask the System Administrator.'];
    }

    $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, email_verified_at = COALESCE(email_verified_at, NOW()), date_modified = NOW() WHERE id = ? AND archive IS NULL')
        ->execute([hash_password($password), $id]);
    otp_login_details_changed($pdo, 'staff', $id, (string) $account['email'], false, ['password'], 'a password code from the staff login page');
    log_activity($id, 'Password reset by emailed code');

    clear_login_attempts($p['identifier']);
    unset($_SESSION['staff_pw']);
    return ['ok' => true];
}
