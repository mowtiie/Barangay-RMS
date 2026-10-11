<?php
/**
 * Loads a downloaded backup onto the laptop that serves as the downtime copy (docs/guides/DOWNTIME_COPY.md).
 * Run: php scripts/tools/downtime-restore.php <backup-file.sql.enc> [--yes]
 * Safety: it refuses to run unless .env has READ_ONLY_MODE=1 and the database is on this computer, so it cannot overwrite the
 * live database by mistake. A backup made with the app key uses BACKUP_ENCRYPTION_KEY from this laptop's .env; one made with
 * a typed passphrase asks for it. Photos are not in a backup, so they are not on the copy.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo, $env
require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../includes/backup-helper.php';
require_once __DIR__ . '/../../includes/read-only.php';

function stop(string $message): void
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$args = array_slice($argv, 1);
$yes = in_array('--yes', $args, true);
$files = array_values(array_filter($args, fn ($a) => !str_starts_with($a, '--')));
if (count($files) !== 1) {
    stop("Usage: php scripts/tools/downtime-restore.php <backup-file.sql.enc> [--yes]");
}
$path = $files[0];
if (!is_file($path)) {
    stop("File not found: $path");
}

if (!app_read_only()) {
    stop("Refusing to run: set READ_ONLY_MODE=1 in this laptop's .env first. This script replaces the whole database.");
}
$host = strtolower((string) ($env['DB_HOST'] ?? ''));
if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
    stop("Refusing to run: DB_HOST is '$host', not this computer. The downtime copy must use a local database.");
}

$mode = backup_peek_encryption_mode($path);
if ($mode === null) {
    stop("That does not look like a backup made by this system (.sql.enc).");
}
if ($mode === BACKUP_ENC_MODE_APP_KEY) {
    $passphrase = backup_encryption_key();
    if ($passphrase === null) {
        stop("This backup uses the app key. Put the live system's BACKUP_ENCRYPTION_KEY in this laptop's .env, then run again.");
    }
} else {
    echo "This backup was locked with a typed passphrase. Passphrase: ";
    $passphrase = rtrim((string) fgets(STDIN), "\r\n");
    if ($passphrase === '') {
        stop("No passphrase given.");
    }
}

$backup_date = null;
if (preg_match('/-(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})-[0-9a-f]{8}\.sql\.enc$/', basename($path), $m)) {
    $backup_date = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}";
} else {
    $backup_date = date('Y-m-d H:i:s', (int) filemtime($path));
}

echo "Database: {$env['DB_NAME']} on $host\nBackup:   " . basename($path) . " (data as of $backup_date)\n";
echo "This REPLACES everything in that database with the backup.\n";
if (!$yes) {
    echo "Type RESTORE to continue: ";
    if (rtrim((string) fgets(STDIN), "\r\n") !== 'RESTORE') {
        stop('Cancelled.');
    }
}

$result = backup_restore($pdo, $path, $passphrase);
if (!$result['ok']) {
    stop('Restore failed: ' . $result['error']);
}

$counts = [];
foreach (['users' => 'staff accounts', 'resident_records' => 'residents', 'households' => 'households', 'document_request' => 'document requests'] as $table => $label) {
    $counts[] = $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() . " $label";
}

file_put_contents(
    __DIR__ . '/../../config/downtime.json',
    json_encode(['backup_file' => basename($path), 'backup_date' => $backup_date, 'restored_at' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT)
);

echo "Restored (" . ($result['statements_run'] ?? '?') . " statements): " . implode(', ', $counts) . ".\n";
echo "The staff login now shows the downtime banner with the backup's date. Photos are not part of a backup and will not appear.\n";
