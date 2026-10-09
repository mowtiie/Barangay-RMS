<?php
/**
 * =====================================================================
 * SCHEDULED BACKUP (CRON ENTRY POINT)  scripts/cron/run-scheduled-backup.php
 * =====================================================================
 * The primary trigger for automatic backups (module 2.8.3), meant to be
 * run on a real schedule via the host's cron  e.g. Namecheap Stellar /
 * Stellar Plus expose this as cPanel's Cron Jobs UI. See
 * docs/guides/DEPLOYMENT_GUIDE.md for the exact setup. Typical cPanel command:
 *
 *     php /home/USERNAME/public_html/scripts/cron/run-scheduled-backup.php
 *
 * Run it daily (or however often makes sense); it's a cheap no-op if a
 * backup isn't due yet. It shares its due-check/run/log/prune logic
 * with the login-piggyback fallback (maybe_run_automatic_backup() in
 * includes/backup-helper.php, called from require_login() for hosts
 * where cron isn't set up)  both call run_scheduled_backup_if_due(),
 * so running this AND leaving the login fallback active is safe and
 * never produces duplicate backups.
 *
 * Does nothing unless .env's BACKUP_AUTO_INTERVAL_HOURS is set (same
 * "blank = off" switch the login fallback uses)  set that first.
 *
 * user_logs.user_id and backup_logs.created_by are both NOT NULL with a
 * foreign key to `users` (docs/DATABASE_SCHEMA.sql)  there's no logged-
 * in staff member during a cron run to attribute the action to, so this
 * script attributes it to the lowest-id active (archive IS NULL) System
 * Administrator account. If none exists, it refuses to run rather than
 * guess  see find_backup_actor_user_id() below.
 *
 * Exit codes: 0 = ran successfully, or nothing was due (the common
 * case); 1 = automatic backups aren't configured / no actor account
 * found / the backup itself failed. cPanel cron emails stdout+stderr on
 * most setups regardless of exit code unless output is redirected in
 * the cron command, so keep this script's output short.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php';           // $pdo, $env
require_once __DIR__ . '/../../includes/constants.php';  // ROLE_*
require_once __DIR__ . '/../../includes/activity-logger.php'; // log_activity()
require_once __DIR__ . '/../../includes/backup-helper.php';   // run_scheduled_backup_if_due()
require_once __DIR__ . '/../../includes/system-actor.php';    // system_actor_user_id()

/**
 * The lowest-id active System Administrator account, to attribute an
 * unattended cron-triggered backup to (see the file header above).
 */
function find_backup_actor_user_id(PDO $pdo): ?int
{
    $stmt = $pdo->prepare(
        'SELECT u.id FROM users u
         JOIN user_access ua ON u.user_access = ua.id
         WHERE ua.access_name = ? AND u.archive IS NULL
         ORDER BY u.id ASC LIMIT 1'
    );
    $stmt->execute([ROLE_ADMIN]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

// Prefer the System account (includes/system-actor.php) so the Audit
// Trail doesn't show a person doing an unattended backup; fall back to
// the lowest-id active Administrator if it can't be found/created.
$actor_user_id = system_actor_user_id($pdo) ?? find_backup_actor_user_id($pdo);
if ($actor_user_id === null) {
    fwrite(STDERR, "No active System Administrator account found  cannot attribute a cron backup. Nothing was done.\n");
    exit(1);
}

$result = run_scheduled_backup_if_due($pdo, $actor_user_id, 'scheduled cron job');

if (!$result['ran']) {
    echo ($result['reason'] ?? 'Skipped.') . "\n";
    exit($result['ok'] ? 0 : 1);
}

if (!$result['ok']) {
    fwrite(STDERR, 'Scheduled backup FAILED: ' . ($result['reason'] ?? 'unknown error') . "\n");
    exit(1);
}

echo "Scheduled backup created: {$result['file_name']} (method: {$result['method']}).\n";
exit(0);
