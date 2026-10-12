<?php
/**
 * Adds resident_records.consent_version and consent_at: which version of the Terms and Privacy Policy a resident agreed to
 * at registration (POLICY_VERSION in includes/constants.php), and when. Residents registered before this stay NULL and
 * show as "Before consent tracking". Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-consent.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$has_column = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');

$steps = [
    ['consent_version', 'ALTER TABLE resident_records ADD COLUMN consent_version SMALLINT UNSIGNED NULL AFTER email_verified_at'],
    ['consent_at', 'ALTER TABLE resident_records ADD COLUMN consent_at DATETIME NULL AFTER consent_version'],
];

echo $apply ? "Applying consent migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($steps as [$column, $sql]) {
    $has_column->execute(['resident_records', $column]);
    if ($has_column->fetchColumn()) {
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
