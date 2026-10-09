<?php
/**
 * Adds a per-row "has the resident seen this status change" flag (resident_seen) to document_request
 * and court_reservations, for the portal notification bell. Deliberately NOT a notifications table:
 * the staff-side notify_resident_of_docreq() / notify_resident_of_reservation() reset the flag and the
 * resident opening the page clears it. Not in the original data dictionary; confirm with the adviser.
 * It defaults to 1 (seen), so it only flags a row unseen from the moment a status actually changes and
 * never resurfaces old, already-resolved requests as "new".
 * Run: php scripts/migrations/migrate-request-notifications.php [--apply]. Idempotent per column.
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

const TABLES = ['document_request', 'court_reservations'];
const COLUMN_DEF = "TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'resident portal bell: has the resident seen this status change'";

echo $apply ? "Applying request notifications migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$missing = [];
foreach (TABLES as $table) {
    if (column_exists($pdo, $table, 'resident_seen')) {
        echo "  $table.resident_seen: already migrated  skipping.\n";
        continue;
    }
    $missing[] = $table;
}

if (!$missing) {
    exit(0);
}

foreach ($missing as $table) {
    echo "  $table.resident_seen: missing.\n";
}

if (!$apply) {
    echo "\n  Run with --apply to add the missing column(s).\n";
    exit(0);
}

foreach ($missing as $table) {
    $pdo->exec("ALTER TABLE $table ADD COLUMN resident_seen " . COLUMN_DEF);
    echo "  Added $table.resident_seen.\n";
}

echo "\n  Done.\n";
