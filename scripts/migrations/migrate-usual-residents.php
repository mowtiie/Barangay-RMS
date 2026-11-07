<?php
/**
 * Adds households.usual_residents, the household's head-count asked by the defense panel (C5). Not in the approved
 * data dictionary; confirm with the adviser. Run: php scripts/migrations/migrate-usual-residents.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$stmt = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'households' AND column_name = 'usual_residents'");
$stmt->execute();

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if ($stmt->fetchColumn()) {
    echo "  households.usual_residents: already there, skipping.\n";
    exit;
}

echo "  households.usual_residents: would be added.\n";
if ($apply) {
    $pdo->exec('ALTER TABLE households ADD COLUMN usual_residents TINYINT UNSIGNED NULL AFTER sitio');
    echo "  households.usual_residents: added.\n";
}
