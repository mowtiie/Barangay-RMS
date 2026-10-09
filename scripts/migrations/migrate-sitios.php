<?php
/**
 * Creates the sitios list (includes/sitios.php) that every sitio field draws from, and fills it with the
 * names already used in households, residents and officials so no existing record becomes invalid.
 * Clean it up afterwards under Settings, Sitios. Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-sitios.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
$stmt->execute(['sitios']);
$exists = (bool) $stmt->fetchColumn();

$sql = "CREATE TABLE sitios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  date_added DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_modified DATETIME NULL,
  archive DATETIME NULL,
  UNIQUE KEY uq_sitio_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

echo $apply ? "Applying sitios migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

if ($exists) {
    echo "  sitios: already exists, skipping.\n";
} else {
    echo "  sitios: would be created.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  sitios: created.\n";
    }
}

$names = [];
foreach (['households', 'resident_records', 'officials_staffs'] as $table) {
    foreach ($pdo->query("SELECT DISTINCT TRIM(sitio) AS s FROM `$table` WHERE sitio IS NOT NULL AND TRIM(sitio) <> ''") as $row) {
        $names[mb_strtolower($row['s'])] = $row['s'];
    }
}
ksort($names);
echo '  names found in existing records: ' . ($names ? implode(', ', $names) : 'none') . "\n";

if ($apply) {
    $ins = $pdo->prepare('INSERT IGNORE INTO sitios (name) VALUES (?)');
    $added = 0;
    foreach ($names as $name) {
        $ins->execute([mb_substr($name, 0, 50)]);
        $added += $ins->rowCount();
    }
    echo "  added to the list: $added\n";
}
echo "\nDone.\n";
