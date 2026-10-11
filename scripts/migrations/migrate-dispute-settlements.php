<?php
/**
 * Creates dispute_settlements (module 2.4.1), laid out like blotters. Not in the approved data
 * dictionary; confirm with the adviser. Run, then migrate-permissions.php --apply to seed its permission.
 * Run: php scripts/migrations/migrate-dispute-settlements.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['dispute_settlements']);

echo $apply ? "Applying dispute settlements migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if ($stmt->fetchColumn()) {
    echo "  dispute_settlements: already exists, skipping.\n";
    exit;
}

echo "  dispute_settlements: would be created.\n";
if ($apply) {
    $pdo->exec("CREATE TABLE dispute_settlements (
      id INT AUTO_INCREMENT PRIMARY KEY,
      complainee_firstname VARCHAR(50),
      complainee_midname VARCHAR(50),
      complainee_lastname VARCHAR(50),
      complainant_firstname VARCHAR(50),
      complainant_midname VARCHAR(50),
      complainant_lastname VARCHAR(50),
      dispute_title VARCHAR(255),
      dispute_desc LONGTEXT,
      status VARCHAR(20) DEFAULT 'Scheduled',
      date_filed DATE,
      date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
      date_modified DATETIME NULL,
      archive DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "  dispute_settlements: created.\n";
}
