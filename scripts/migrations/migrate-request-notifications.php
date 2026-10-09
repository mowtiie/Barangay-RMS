<?php
/**
 * =====================================================================
 * REQUEST NOTIFICATIONS MIGRATION  scripts/migrations/migrate-request-notifications.php
 * =====================================================================
 * Adds a lightweight per-row "has the resident seen this status change"
 * flag to document_request and court_reservations (Phase 18  the
 * resident portal's notification bell, previously Announcements-only,
 * now also flags the resident's own document requests/court
 * reservations). Deliberately NOT a separate notifications table  a
 * plain resident_seen column reset by the two staff-side notify
 * functions (modules/admin/document-requests/controller.php's
 * notify_resident_of_docreq(), modules/admin/court-reservations/
 * controller.php's notify_resident_of_reservation()) and cleared again
 * when the resident opens the relevant page. Not in the original data
 * dictionary  flagging this per CLAUDE.md's "confirm schema deviations
 * with the adviser" convention, same as the notify_* columns added to
 * resident_records for Phase 17.
 *
 * Defaults to 1 (seen) on both tables  this only ever flags a row
 * unseen going forward, from the exact moment a status actually
 * changes; it never retroactively surfaces old, already-resolved
 * requests as "new" the first time a resident opens the bell after
 * this migration runs.
 *
 * Run:
 *     php scripts/migrations/migrate-request-notifications.php            # dry run
 *     php scripts/migrations/migrate-request-notifications.php --apply    # add them
 *
 * Idempotent: checks for each column before adding it.
 * =====================================================================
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
