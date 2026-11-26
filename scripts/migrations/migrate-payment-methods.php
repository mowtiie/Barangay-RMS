<?php
/**
 * Adds the 'Credit/Debit Card' payment type (and 'E-Wallet' on a database that lacks it) so an online
 * checkout is recorded under the method the resident really used. Plan: docs/plans/PAYMONGO_CHECKOUT_PLAN.md.
 * Run: php scripts/migrations/migrate-payment-methods.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
$has = $pdo->prepare('SELECT 1 FROM payment_type WHERE type_name = ?');
$add = $pdo->prepare('INSERT INTO payment_type (type_name) VALUES (?)');

foreach (['E-Wallet', 'Credit/Debit Card'] as $name) {
    $has->execute([$name]);
    if ($has->fetchColumn()) {
        echo "Already there: $name\n";
        continue;
    }
    if (!$apply) {
        echo "Would add: $name\n";
        continue;
    }
    $add->execute([$name]);
    echo "Added: $name\n";
}
if (!$apply) {
    echo "Dry run. Run again with --apply.\n";
}
