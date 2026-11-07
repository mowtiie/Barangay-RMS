<?php
/**
 * Defense panel (2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md G4): a Postal Code on the resident record and the census.
 * Adds resident_records.postal_code and document_request.postal_code (the code printed on a Barangay ID, frozen at issue
 * like the address). Existing residents get the barangay's code, 4216 (Lian, Batangas). Not in the approved data
 * dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-postal-code.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
const POSTAL_DEFAULT = '4216';

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ([
    ['resident_records', 'ALTER TABLE resident_records ADD COLUMN postal_code VARCHAR(10) NULL AFTER house_no'],
    ['document_request', 'ALTER TABLE document_request ADD COLUMN postal_code VARCHAR(10) NULL AFTER address'],
] as [$table, $sql]) {
    if (column_exists($pdo, $table, 'postal_code')) {
        echo "  $table.postal_code: already exists, skipping.\n";
        continue;
    }
    echo "  $table.postal_code: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  $table.postal_code: added.\n";
    }
}

if (column_exists($pdo, 'resident_records', 'postal_code')) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM resident_records WHERE postal_code IS NULL AND archive IS NULL")->fetchColumn();
    echo "  resident_records: $n active resident(s) without a postal code.\n";
    if ($apply && $n > 0) {
        $pdo->prepare('UPDATE resident_records SET postal_code = ? WHERE postal_code IS NULL')->execute([POSTAL_DEFAULT]);
        echo "  resident_records: set to " . POSTAL_DEFAULT . ".\n";
    }
}
echo "\nDone.\n";
