<?php
/**
 * Adds users.must_change_password (a password the System Administrator set is temporary) and users.notice_version /
 * users.notice_acknowledged_at (which version of the staff responsibilities notice the person agreed to, and when).
 * Every existing account sees the notice once at its next login. Not in the approved data dictionary; confirm with the adviser.
 * Run: php scripts/migrations/migrate-staff-notice.php [--apply]. Idempotent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

$has_column = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');

$steps = [
    ['must_change_password', 'ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0'],
    ['notice_version', 'ALTER TABLE users ADD COLUMN notice_version SMALLINT UNSIGNED NOT NULL DEFAULT 0'],
    ['notice_acknowledged_at', 'ALTER TABLE users ADD COLUMN notice_acknowledged_at DATETIME NULL'],
];

echo $apply ? "Applying staff notice migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($steps as [$column, $sql]) {
    $has_column->execute(['users', $column]);
    if ($has_column->fetchColumn()) {
        echo "  users.$column: already exists, skipping.\n";
        continue;
    }
    echo "  users.$column: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  users.$column: added.\n";
    }
}
echo "\nDone.\n";
