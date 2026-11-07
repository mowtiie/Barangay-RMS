<?php
/**
 * Adds blotters.fee_amount and blotters.fee_paid_at, the filing fee the complainant paid (defense panel G10). Not in
 * the approved data dictionary; confirm with the adviser. Run: php scripts/migrations/migrate-blotter-fee.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
$has = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'blotters' AND column_name = ?");

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach (['fee_amount' => 'DECIMAL(10,2) NULL AFTER date_filed', 'fee_paid_at' => 'DATETIME NULL AFTER fee_amount'] as $column => $definition) {
    $has->execute([$column]);
    if ($has->fetchColumn()) {
        echo "  blotters.$column: already there, skipping.\n";
        continue;
    }
    echo "  blotters.$column: would be added.\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE blotters ADD COLUMN $column $definition");
        echo "  blotters.$column: added.\n";
    }
}
