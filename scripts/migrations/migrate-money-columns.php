<?php
/**
 * Adds the amount frozen at filing time: document_request.fee_charged and court_reservations.fee_charged
 * (the fee when the request or booking was made, so a later change on the Fees page cannot change what a
 * pending payment is checked against), and court_reservations.refund_amount (what a staff member refunded).
 * Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-money-columns.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
echo $apply ? "Applying money columns migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$columns = [
    ['document_request', 'fee_charged', 'DECIMAL(10,2) NULL'],
    ['court_reservations', 'fee_charged', 'DECIMAL(10,2) NULL'],
    ['court_reservations', 'refund_amount', 'DECIMAL(10,2) NULL'],
];

$exists = $pdo->prepare(
    'SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
);
foreach ($columns as [$table, $column, $type]) {
    $exists->execute([$table, $column]);
    if ($exists->fetchColumn()) {
        echo "  $table.$column: already migrated, skipping.\n";
        continue;
    }
    echo "  $table.$column: missing.\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $type");
        echo "  Added $table.$column.\n";
    }
}
echo $apply ? "\n  Done. Existing rows keep NULL and are checked against the current fee.\n" : "\n  Run with --apply to add them.\n";
