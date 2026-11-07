<?php
/**
 * Defense panel (2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md G5): the date and brand of a resident's latest vaccine dose, next to
 * the existing vaccination status. Adds resident_records.vaccine_date (DATE) and vaccine_brand (VARCHAR 50), both NULL.
 * Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-vaccine-details.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$has = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
foreach ([
    ['vaccine_date', 'ALTER TABLE resident_records ADD COLUMN vaccine_date DATE NULL AFTER vaccination_status'],
    ['vaccine_brand', 'ALTER TABLE resident_records ADD COLUMN vaccine_brand VARCHAR(50) NULL AFTER vaccine_date'],
] as [$column, $sql]) {
    $has->execute(['resident_records', $column]);
    if ($has->fetchColumn()) {
        echo "  resident_records.$column: already exists, skipping.\n";
        continue;
    }
    echo "  resident_records.$column: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  resident_records.$column: added.\n";
    }
}
echo "\nDone.\n";
