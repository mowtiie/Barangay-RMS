<?php
/**
 * =====================================================================
 * HOUSEHOLD ROSTER FIELDS MIGRATION  scripts/migrations/migrate-roster-fields.php
 * =====================================================================
 * 2026-10-09: the columns behind the household-roster survey and the
 * quarterly CBMR (docs/plans/CENSUS_FIELDS_PLAN.md, section 7), taken from the
 * barangay's own "Data of Household" form (docs/thesis/forms/):
 *
 *   resident_records.position_in_family   VARCHAR(20) NULL
 *       Head / Spouse / Partner / Son / Daughter / Parent / Other relative
 *       / Other. One Head per household is enforced in PHP, not here.
 *   resident_records.family_no            TINYINT UNSIGNED NOT NULL DEFAULT 1
 *       Which family inside the household (2 = a second family in the same
 *       house). The number of families is counted from this, never typed.
 *   households.toilet_type                VARCHAR(30) NULL
 *   households.water_source               VARCHAR(30) NULL
 *   households.garbage_disposal           VARCHAR(30) NULL
 *       CBMR household facts. Plain VARCHAR so the option lists (in PHP) can
 *       change without another migration.
 *   households.facilities_updated_at      DATETIME NULL
 *       When a BHW last confirmed the three facts above (shown so a stale
 *       household is visible before a quarter's CBMR is built).
 *   resident_records.educational_attainment  widened VARCHAR(30) -> (40)
 *       The refined levels ("Senior high school undergraduate") are longer
 *       than 30. Existing values are NOT rewritten: an old "High school"
 *       does not say whether the person finished, so remapping is a
 *       decision for the code change that introduces the new list.
 *
 * survey_submissions needs nothing: answers are stored as JSON.
 *
 * Not in the approved data dictionary  confirm with adviser (the user
 * reported on 2026-10-09 that the adviser approved these additions).
 *
 * Run:
 *     php scripts/migrations/migrate-roster-fields.php           # dry run
 *     php scripts/migrations/migrate-roster-fields.php --apply
 *
 * Idempotent: every change is checked first and skipped if already done.
 * Existing rows get NULL (unknown) and family 1; nothing is guessed.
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
