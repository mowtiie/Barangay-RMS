<?php
/**
 * =====================================================================
 * LOCATION CHECK MIGRATION  scripts/migrations/migrate-location-check.php
 * =====================================================================
 * 2026-10: registration location check (includes/location-check.php).
 *
 *   - resident_records.gps_accuracy_m   the device's reported accuracy (metres)
 *   - resident_records.gps_in_boundary  1 inside the Balibago boundary,
 *                                       0 outside, NULL not checked
 *
 * Not in the approved data dictionary  confirm with the adviser.
 *
 * Run:
 *     php scripts/migrations/migrate-location-check.php           # dry run
 *     php scripts/migrations/migrate-location-check.php --apply
 *
 * Idempotent: each column is checked first and skipped if already there.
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
        'SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

// Same definitions as docs/DATABASE_SCHEMA.sql.
$columns = [
    ['gps_accuracy_m', 'ALTER TABLE resident_records ADD COLUMN gps_accuracy_m INT UNSIGNED NULL AFTER gps_lng'],
    ['gps_in_boundary', 'ALTER TABLE resident_records ADD COLUMN gps_in_boundary TINYINT(1) NULL AFTER gps_accuracy_m'],
];

echo $apply ? "Applying location check migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($columns as [$column, $sql]) {
    if (column_exists($pdo, 'resident_records', $column)) {
        echo "  resident_records.{$column}: already migrated, skipping.\n";
        continue;
    }
    echo "  resident_records.{$column}: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  resident_records.{$column}: added.\n";
    }
}
