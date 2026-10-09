<?php
/**
 * Adds to resident_records (includes/census-fields.php): employment_status VARCHAR(20) NULL,
 * educational_attainment VARCHAR(30) NULL, and is_pwd / is_solo_parent / is_ofw / is_osy TINYINT(1)
 * NOT NULL DEFAULT 0. Not in the approved data dictionary; confirm with the adviser.
 * Idempotent (each column is checked first). Existing rows get NULL / 0; nothing is guessed from the
 * free-text occupation.
 * Run: php scripts/migrations/migrate-census-fields.php [--apply].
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
    ['employment_status',      'ALTER TABLE resident_records ADD COLUMN employment_status VARCHAR(20) NULL AFTER occupation'],
    ['educational_attainment', 'ALTER TABLE resident_records ADD COLUMN educational_attainment VARCHAR(30) NULL AFTER employment_status'],
    ['is_pwd',                 'ALTER TABLE resident_records ADD COLUMN is_pwd TINYINT(1) NOT NULL DEFAULT 0 AFTER educational_attainment'],
    ['is_solo_parent',         'ALTER TABLE resident_records ADD COLUMN is_solo_parent TINYINT(1) NOT NULL DEFAULT 0 AFTER is_pwd'],
    ['is_ofw',                 'ALTER TABLE resident_records ADD COLUMN is_ofw TINYINT(1) NOT NULL DEFAULT 0 AFTER is_solo_parent'],
    ['is_osy',                 'ALTER TABLE resident_records ADD COLUMN is_osy TINYINT(1) NOT NULL DEFAULT 0 AFTER is_ofw'],
];

echo $apply ? "Applying census fields migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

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
echo "\nDone.\n";
