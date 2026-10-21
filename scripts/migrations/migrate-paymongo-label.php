<?php
/**
 * Renames the payment_type row 'PayMongo (Test Mode)' to 'PayMongo', the name shown in Revenue Records and
 * the document request pages. The code accepts both names, so running this is not urgent.
 * Run: php scripts/migrations/migrate-paymongo-label.php [--apply]. Idempotent: skipped when already renamed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
$old = 'PayMongo (Test Mode)';
$new = 'PayMongo';

$has = static function (string $name) use ($pdo): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM payment_type WHERE type_name = ?');
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
};

if (!$has($old)) {
    echo $has($new) ? "Already renamed: nothing to do.\n" : "No PayMongo payment type found: nothing to do.\n";
    exit(0);
}
if ($has($new)) {
    exit("Both '$old' and '$new' exist. Merge them by hand first.\n");
}
if (!$apply) {
    exit("Would rename '$old' to '$new'. Run again with --apply.\n");
}
$pdo->prepare('UPDATE payment_type SET type_name = ? WHERE type_name = ?')->execute([$new, $old]);
echo "Renamed '$old' to '$new'.\n";
