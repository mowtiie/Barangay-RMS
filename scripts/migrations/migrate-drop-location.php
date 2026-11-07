<?php
/**
 * Removes the registration location check (defense panel, 2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md A4): drops
 * resident_records.gps_lat, gps_lng, gps_accuracy_m and gps_in_boundary. DESTRUCTIVE: the stored coordinates are erased for good.
 * Run: php scripts/migrations/migrate-drop-location.php [--apply]. Idempotent per column.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

echo $apply ? "Dropping the location columns...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$has = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
foreach (['gps_lat', 'gps_lng', 'gps_accuracy_m', 'gps_in_boundary'] as $column) {
    $has->execute(['resident_records', $column]);
    if (!$has->fetchColumn()) {
        echo "  resident_records.$column: already gone, skipping.\n";
        continue;
    }
    echo "  resident_records.$column: would be dropped.\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE resident_records DROP COLUMN $column");
        echo "  resident_records.$column: dropped.\n";
    }
}
echo "\nDone.\n";
