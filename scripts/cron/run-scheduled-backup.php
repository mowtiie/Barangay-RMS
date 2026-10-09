<?php
/**
 * Cron entry point for automatic backups (module 2.8.3; docs/guides/DEPLOYMENT_GUIDE.md). Typical
 * cPanel command: php /home/USERNAME/public_html/scripts/cron/run-scheduled-backup.php
 * Run it daily; it is a cheap no-op if no backup is due. It shares its due-check, run, log and prune
 * logic with the login-piggyback fallback (maybe_run_automatic_backup() in includes/backup-helper.php,
 * called from require_login()), so running both never produces duplicate backups. Does nothing unless
 * .env's BACKUP_AUTO_INTERVAL_HOURS is set.
 * user_logs.user_id and backup_logs.created_by are NOT NULL FKs to `users`, and no staff member is
 * logged in during a cron run, so the action is attributed to the lowest-id active System
 * Administrator; with none, it refuses to run rather than guess (find_backup_actor_user_id()).
 * Exit 0 = ran, or nothing due; 1 = not configured, no actor account, or the backup failed. Keep the
 * output short: cPanel emails cron output.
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
