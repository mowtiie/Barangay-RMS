<?php
/**
 * Cron entry point for the daily data-retention cleanup (includes/data-retention.php; the schedule is
 * published in the Privacy Policy). Set it up like run-scheduled-backup.php, as a daily cPanel Cron
 * Job: php /home/USERNAME/public_html/scripts/cron/run-data-retention.php
 * A cheap no-op if it ran in the last 24h (cron and the staff-login fallback share that check).
 * Everything is written to the Audit Trail under the `system` account.
 *   --dry-run, only COUNT what each rule would affect; changes nothing
 *   --force    run even if it already ran in the last 24h (e.g. right after restoring an old backup,
 * which brings erased data back)
 * Does nothing if .env has DATA_RETENTION_ENABLED=0. Exit 0 = ran OK or nothing due; 1 = off or
 * failed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php';                 // $pdo, $env
require_once __DIR__ . '/../../includes/data-retention.php';

$dry_run = in_array('--dry-run', $argv, true);
$force   = in_array('--force', $argv, true);

$result = run_data_retention($pdo, 'scheduled cron job', $dry_run, null, $force);

if (!$result['ran']) {
    echo ($result['reason'] ?? 'Skipped.') . "\n";
    exit($result['ok'] ? 0 : 1);
}
if (!$result['ok']) {
    fwrite(STDERR, 'Data retention run FAILED: ' . ($result['reason'] ?? 'unknown error') . "\n");
    exit(1);
}

$rules = retention_rules();
echo ($dry_run ? "DRY RUN: nothing was changed. Would affect:\n" : "Data retention run complete:\n");
foreach ($result['counts'] as $key => $n) {
    printf("  %4d  %s (after %d days)\n", $n, $rules[$key]['short'], $rules[$key]['days']);
}
exit(0);
