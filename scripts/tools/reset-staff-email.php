<?php
/**
 * =====================================================================
 * RESET A STAFF ACCOUNT'S EMAIL  scripts/tools/reset-staff-email.php
 * =====================================================================
 * Recovery path for a staff member who can't receive login codes and
 * can't be fixed from System Users, above all the System Administrator,
 * since nobody in the app is above them (docs/plans/OTP_PLAN.md §8a). Needs
 * server access (cPanel Terminal / SSH), which is the point: it can't
 * be done from a browser.
 *
 * Sets the new email, clears email_verified_at, signs out every
 * remembered device, emails the OLD address (same notice as System
 * Users), and writes an Audit Trail row under the `system` account.
 *
 * USAGE
 *   php scripts/tools/reset-staff-email.php --username=admin --email=new@yourdomain.com
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/activity-logger.php';
require_once __DIR__ . '/../../includes/system-actor.php';
require_once __DIR__ . '/../../includes/otp.php';

$opts = getopt('', ['username:', 'email:']);
$username = trim((string) ($opts['username'] ?? ''));
$email = trim((string) ($opts['email'] ?? ''));

if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/tools/reset-staff-email.php --username=<staff username> --email=<new email>\n");
    exit(1);
}

$stmt = $pdo->prepare('SELECT id, email FROM users WHERE username = ? AND archive IS NULL');
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    fwrite(STDERR, "No active staff account with username '{$username}'.\n");
    exit(1);
}

$stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
$stmt->execute([$email, $user['id']]);
if ($stmt->fetchColumn()) {
    fwrite(STDERR, "That email is already used by another staff account.\n");
    exit(1);
}

$pdo->prepare('UPDATE users SET email = ?, date_modified = NOW() WHERE id = ?')->execute([$email, $user['id']]);
otp_login_details_changed($pdo, 'staff', (int) $user['id'], $user['email'], true, ['email address'], 'a server administrator (command line)');

$actor = system_actor_user_id($pdo);
if ($actor !== null) {
    log_activity($actor, "Reset login email of user #{$user['id']} from the command line; remembered devices signed out", $pdo);
}

echo "Done. {$username}'s email is now {$email}; their next login code goes there.\n";
