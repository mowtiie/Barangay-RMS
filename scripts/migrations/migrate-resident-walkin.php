<?php
/**
 * Defense panel (2026-11, DEFENSE_FEEDBACK_PLAN.md G7): walk-in registration. A resident registered at the Barangay Hall
 * gets a temporary password and must choose their own at first login, so resident_records needs the same flag as
 * users.must_change_password. Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-resident-walkin.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'resident_records' AND column_name = 'must_change_password'");
$stmt->execute();
if ($stmt->fetchColumn()) {
    echo "  resident_records.must_change_password: already exists, skipping.\n";
} else {
    echo "  resident_records.must_change_password: would be added.\n";
    if ($apply) {
        $pdo->exec('ALTER TABLE resident_records ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password');
        echo "  resident_records.must_change_password: added.\n";
    }
}
echo "\nDone.\n";
