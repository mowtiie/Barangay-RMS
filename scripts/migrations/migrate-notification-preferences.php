<?php
/**
 * Adds three per-resident SMS flags to resident_records (Notification Preferences on My Profile;
 * resident_wants_sms() in includes/sms-helper.php). Not in the original data dictionary; confirm with
 * the adviser.
 * notify_document_requests and notify_court_reservations default to 1 (opted in), so every existing
 * resident keeps getting notified exactly as before: this only adds an opt-OUT. notify_announcements
 * defaults to 0 (opt-IN, an SMS-credit instruction), because an announcement broadcasts to every
 * opted-in resident at once. That default only matters on a database from before this phase; one that
 * already has the old DEFAULT 1 needs scripts/migrations/migrate-announcements-optout-default.php
 * --apply instead, which also back-fills existing residents.
 * Run: php scripts/migrations/migrate-notification-preferences.php [--apply]. Idempotent per column.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

const COLUMNS = [
    'notify_document_requests'  => "TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'SMS opt-in: document request status changes'",
    'notify_court_reservations' => "TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'SMS opt-in: court reservation approve/reject'",
    'notify_announcements'      => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'SMS opt-in: new announcement broadcasts'",
];

echo $apply ? "Applying notification preferences migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$missing = [];
foreach (COLUMNS as $column => $def) {
    if (column_exists($pdo, 'resident_records', $column)) {
        echo "  resident_records.$column: already migrated  skipping.\n";
        continue;
    }
    $missing[$column] = $def;
}

if (!$missing) {
    exit(0);
}

foreach (array_keys($missing) as $column) {
    echo "  resident_records.$column: missing.\n";
}

if (!$apply) {
    echo "\n  Run with --apply to add the missing column(s).\n";
    exit(0);
}

foreach ($missing as $column => $def) {
    $pdo->exec("ALTER TABLE resident_records ADD COLUMN $column $def");
    echo "  Added resident_records.$column.\n";
}

echo "\n  Done.\n";
