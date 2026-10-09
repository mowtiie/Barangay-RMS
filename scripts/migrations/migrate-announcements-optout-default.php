<?php
/**
 * ONE-TIME. Flips resident_records.notify_announcements from opt-IN (DEFAULT 1) to opt-OUT (DEFAULT 0)
 * to cut SMS spend, since an announcement broadcasts to every opted-in resident (the other two
 * notify_* flags stay opt-in). It alters the column default AND back-fills every current resident to
 * 0, because a default change alone does not touch existing rows.
 * Idempotency is keyed on the column default alone: once it is 0 the whole migration, including the
 * back-fill, counts as done, so re-running never undoes a resident's own choice to turn it back on.
 * Run: php scripts/migrations/migrate-announcements-optout-default.php [--apply].
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function column_default(PDO $pdo, string $table, string $column): ?string
{
    $stmt = $pdo->prepare(
        'SELECT COLUMN_DEFAULT FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    $row = $stmt->fetch();
    return $row === false ? null : $row['COLUMN_DEFAULT'];
}

echo $apply ? "Applying announcement SMS opt-out default migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$default = column_default($pdo, 'resident_records', 'notify_announcements');

if ($default === null) {
    echo "  resident_records.notify_announcements: column not found -- run\n";
    echo "  scripts/migrations/migrate-notification-preferences.php --apply first.\n";
    exit(1);
}

if ((int) $default === 0) {
    echo "  resident_records.notify_announcements: already migrated (DEFAULT 0) -- skipping.\n";
    echo "  Residents who've since turned this back on for themselves are left alone.\n";
    exit(0);
}

$opted_in = (int) $pdo->query('SELECT COUNT(*) FROM resident_records WHERE notify_announcements = 1')->fetchColumn();
$total = (int) $pdo->query('SELECT COUNT(*) FROM resident_records')->fetchColumn();

echo "  resident_records.notify_announcements: DEFAULT is currently {$default}.\n";
echo "  {$opted_in} of {$total} resident(s) are currently opted in -- they will be switched to opted out.\n";
echo "  notify_document_requests / notify_court_reservations are NOT affected (stay DEFAULT 1).\n";

if (!$apply) {
    echo "\n  Run with --apply to change the default and back-fill existing residents.\n";
    exit(0);
}

$pdo->exec(
    "ALTER TABLE resident_records MODIFY COLUMN notify_announcements TINYINT(1) NOT NULL DEFAULT 0
     COMMENT 'SMS opt-in: new announcement broadcasts'"
);
echo "  Changed resident_records.notify_announcements DEFAULT to 0.\n";

$changed = $pdo->exec('UPDATE resident_records SET notify_announcements = 0 WHERE notify_announcements = 1');
echo "  Back-filled {$changed} existing resident(s) to opted out.\n";

echo "\n  Done.\n";
