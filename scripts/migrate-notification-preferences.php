<?php
/**
 * =====================================================================
 * NOTIFICATION PREFERENCES MIGRATION — scripts/migrate-notification-preferences.php
 * =====================================================================
 * Adds three per-resident SMS opt-out flags to resident_records (Phase
 * 17 — the new resident Profile page's "Notification Preferences"
 * section, includes/sms-helper.php's resident_wants_sms()). Not in the
 * original data dictionary — flagging this per CLAUDE.md's "confirm
 * schema deviations with the adviser" convention, same as
 * households/survey_submissions/the email UNIQUE migration.
 *
 * All three default to 1 (opted in) so every EXISTING resident keeps
 * getting notified exactly as before this migration ran — this only
 * adds an opt-OUT, it never silently opts anyone out.
 *
 * Run:
 *     php scripts/migrate-notification-preferences.php            # dry run
 *     php scripts/migrate-notification-preferences.php --apply    # add them
 *
 * Idempotent: checks for each column before adding it, so re-running
 * after a successful --apply is a no-op (reports "already migrated").
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../config/db.php'; // $pdo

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
    'notify_announcements'      => "TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'SMS opt-in: new announcement broadcasts'",
];

echo $apply ? "Applying notification preferences migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$missing = [];
foreach (COLUMNS as $column => $def) {
    if (column_exists($pdo, 'resident_records', $column)) {
        echo "  resident_records.$column: already migrated — skipping.\n";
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
