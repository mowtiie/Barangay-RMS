<?php
/**
 * Census review (2026-11, docs/plans/RELIGION_SETTINGS_PLAN.md): the religion drop-down becomes an editable list. Creates religions
 * and seeds the ten starting religions. Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-religions.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
const STARTING = [
    'Roman Catholic', 'Iglesia ni Cristo', 'Islam', 'Born Again Christian', 'Aglipayan', 'Seventh-day Adventist',
    'Baptist', 'Jehovah\'s Witnesses', 'Latter-day Saints', 'None',
];

echo $apply ? "Applying...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['religions']);
if ($stmt->fetchColumn()) {
    echo "  religions: already exists, skipping.\n";
    exit;
}

echo "  religions: would be created with " . count(STARTING) . " starting religions.\n";
if ($apply) {
    $pdo->exec("CREATE TABLE religions (
      id INT AUTO_INCREMENT PRIMARY KEY,
      label VARCHAR(50) NOT NULL,
      sort_order INT NOT NULL DEFAULT 0,
      date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
      date_modified DATETIME NULL,
      archive DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ins = $pdo->prepare('INSERT INTO religions (label, sort_order) VALUES (?, ?)');
    foreach (STARTING as $i => $label) {
        $ins->execute([$label, ($i + 1) * 10]);
    }
    echo "  religions: created and seeded.\n";
}
