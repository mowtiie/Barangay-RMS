<?php
/**
 * Sets the fees to the 2026-11 defaults (user decision): each of the four documents ₱50 online, the court reservation
 * ₱100, and the walk-in fee ₱10 per copy. It overwrites whatever the Chairman set, so run it on purpose.
 * Run: php scripts/migrations/migrate-default-fees.php [--apply].
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($pdo->query('SELECT id, doctype_name, fee_amount FROM document_type ORDER BY id') as $row) {
    echo sprintf("  %-26s ₱%s -> ₱50.00\n", $row['doctype_name'], $row['fee_amount']);
}
$setting = $pdo->prepare('SELECT setting_value FROM barangay_settings WHERE setting_key = ?');
foreach (['court_reservation_fee' => '100.00', 'walkin_copy_fee' => '10.00'] as $key => $value) {
    $setting->execute([$key]);
    $now = $setting->fetchColumn();
    echo sprintf("  %-26s %s -> ₱%s\n", $key, $now === false ? '(default)' : '₱' . $now, $value);
}

if ($apply) {
    $pdo->beginTransaction();
    $pdo->exec('UPDATE document_type SET fee_amount = 50.00');
    $up = $pdo->prepare('INSERT INTO barangay_settings (setting_key, setting_value, date_modified) VALUES (?, ?, NOW())
                         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), date_modified = NOW()');
    $up->execute(['court_reservation_fee', '100.00']);
    $up->execute(['walkin_copy_fee', '10.00']);
    $pdo->commit();
    echo "\nDone.\n";
}
