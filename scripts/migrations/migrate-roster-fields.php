<?php
/**
 * Adds the columns behind the household roster survey and the quarterly CBMR
 * (docs/plans/CENSUS_FIELDS_PLAN.md section 7), taken from the barangay's "Data of Household" form.
 * Not in the approved data dictionary; confirm with the adviser (the user reported the adviser
 * approved these on 2026-10-09).
 * - resident_records.position_in_family VARCHAR(20) NULL (Head, Spouse, Partner, Son, Daughter,
 *   Parent, Other relative, Other; one Head per household is enforced in PHP, not here) and family_no
 *   TINYINT UNSIGNED DEFAULT 1 (2 = a second family in the same house; the number of families is counted
 *   from it).
 * - households.toilet_type, water_source and garbage_disposal VARCHAR(30) NULL: the CBMR facts, plain
 *   VARCHAR so the option lists in PHP can change without another migration. facilities_updated_at
 *   DATETIME NULL shows when a BHW last confirmed them, so a stale household is visible before a
 *   quarter's CBMR is built.
 * - resident_records.educational_attainment widened from VARCHAR(30) to (40) for the refined levels.
 *   Existing values are NOT rewritten: an old "High school" does not say whether the person finished, so
 *   remapping is a decision for the code that introduces the new list.
 * survey_submissions needs nothing (its answers are JSON). Existing rows get NULL and family 1;
 * nothing is guessed.
 * Run: php scripts/migrations/migrate-roster-fields.php [--apply]. Idempotent.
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

function column_max_length(PDO $pdo, string $table, string $column): ?int
{
    $stmt = $pdo->prepare(
        'SELECT character_maximum_length FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    $len = $stmt->fetchColumn();
    return $len === false || $len === null ? null : (int) $len;
}

// Same definitions as docs/DATABASE_SCHEMA.sql.
$columns = [
    ['resident_records', 'position_in_family',
        'ALTER TABLE resident_records ADD COLUMN position_in_family VARCHAR(20) NULL AFTER is_osy'],
    ['resident_records', 'family_no',
        'ALTER TABLE resident_records ADD COLUMN family_no TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER position_in_family'],
    ['households', 'toilet_type',
        'ALTER TABLE households ADD COLUMN toilet_type VARCHAR(30) NULL AFTER sitio'],
    ['households', 'water_source',
        'ALTER TABLE households ADD COLUMN water_source VARCHAR(30) NULL AFTER toilet_type'],
    ['households', 'garbage_disposal',
        'ALTER TABLE households ADD COLUMN garbage_disposal VARCHAR(30) NULL AFTER water_source'],
    ['households', 'facilities_updated_at',
        'ALTER TABLE households ADD COLUMN facilities_updated_at DATETIME NULL AFTER garbage_disposal'],
];

echo $apply ? "Applying roster fields migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($columns as [$table, $column, $sql]) {
    if (column_exists($pdo, $table, $column)) {
        echo "  {$table}.{$column}: already migrated, skipping.\n";
        continue;
    }
    echo "  {$table}.{$column}: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  {$table}.{$column}: added.\n";
    }
}

// Widen the education column (never narrows; skipped if already >= 40).
$len = column_max_length($pdo, 'resident_records', 'educational_attainment');
if ($len === null) {
    echo "  resident_records.educational_attainment: column missing, run scripts/migrations/migrate-census-fields.php first.\n";
} elseif ($len >= 40) {
    echo "  resident_records.educational_attainment: already VARCHAR({$len}), skipping.\n";
} else {
    echo "  resident_records.educational_attainment: VARCHAR({$len}) would be widened to VARCHAR(40).\n";
    if ($apply) {
        $pdo->exec('ALTER TABLE resident_records MODIFY COLUMN educational_attainment VARCHAR(40) NULL');
        echo "  resident_records.educational_attainment: widened.\n";
    }
}

echo "\nDone.\n";
