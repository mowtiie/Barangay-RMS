<?php
/**
 * Adds sitios.bhw_user_id (the Health Worker who covers a sitio) and users.is_head_bhw (the one Health Worker
 * who assigns them). Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-sitio-bhw.php [--apply]. Idempotent. Then run migrate-permissions.php --apply
 * to seed the new sitio_bhw.view permission.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$has_column = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');

$steps = [
    ['sitios', 'bhw_user_id', 'ALTER TABLE sitios ADD COLUMN bhw_user_id INT NULL AFTER name, ADD CONSTRAINT fk_sitios_bhw FOREIGN KEY (bhw_user_id) REFERENCES users(id) ON DELETE SET NULL'],
    ['users', 'is_head_bhw', 'ALTER TABLE users ADD COLUMN is_head_bhw TINYINT(1) NOT NULL DEFAULT 0'],
];

echo $apply ? "Applying sitio BHW migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($steps as [$table, $column, $sql]) {
    $has_column->execute([$table, $column]);
    if ($has_column->fetchColumn()) {
        echo "  $table.$column: already exists, skipping.\n";
        continue;
    }
    echo "  $table.$column: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  $table.$column: added.\n";
    }
}
echo "\nDone.\n";
