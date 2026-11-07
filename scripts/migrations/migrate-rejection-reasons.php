<?php
/**
 * Quick rejection reasons for Resident Verification (defense panel, 2026-11, docs/plans/DEFENSE_FEEDBACK_PLAN.md V5).
 * Creates rejection_reasons with a starting list. Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-rejection-reasons.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

const STARTING_REASONS = [
    'Your ID photo is unreadable.',
    'The name on your ID does not match your registration.',
    'Your ID is expired or not accepted.',
    'Your location is outside Barangay Balibago, Lian.',
];

echo $apply ? "Applying rejection reasons migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['rejection_reasons']);
if ($stmt->fetchColumn()) {
    echo "  rejection_reasons: already exists, skipping.\n";
} else {
    echo "  rejection_reasons: would be created with " . count(STARTING_REASONS) . " starting reasons.\n";
    if ($apply) {
        $pdo->exec("CREATE TABLE rejection_reasons (
          id INT AUTO_INCREMENT PRIMARY KEY,
          label VARCHAR(200) NOT NULL,
          sort_order INT NOT NULL DEFAULT 0,
          date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
          date_modified DATETIME NULL,
          archive DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ins = $pdo->prepare('INSERT INTO rejection_reasons (label, sort_order, date_added) VALUES (?, ?, NOW())');
        foreach (STARTING_REASONS as $i => $label) {
            $ins->execute([$label, ($i + 1) * 10]);
        }
        echo "  rejection_reasons: created and seeded.\n";
    }
}
echo "\nDone.\n";
