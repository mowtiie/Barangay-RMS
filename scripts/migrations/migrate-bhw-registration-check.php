<?php
/**
 * ONE-TIME. For the BHW's check of pending registrations (includes/registration-check.php): adds
 * resident_records.bhw_check_by / bhw_check_result / bhw_check_note / bhw_check_date plus the foreign
 * key to users, and turns on resident_verification.view and .recommend for the BHW role (the catalog
 * defaults never overwrite an existing role_permissions row, and re-running would undo an
 * Administrator who later turned one off, so run it once). Not in the approved data dictionary; confirm
 * with the adviser. Fresh installs need nothing.
 * Run: php scripts/migrations/migrate-bhw-registration-check.php [--apply]. Idempotent per column.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

function constraint_exists(PDO $pdo, string $table, string $name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ?'
    );
    $stmt->execute([$table, $name]);
    return (bool) $stmt->fetchColumn();
}

// Same definitions as docs/DATABASE_SCHEMA.sql.
$columns = [
    ['bhw_check_by', 'ALTER TABLE resident_records ADD COLUMN bhw_check_by INT NULL AFTER rejection_reason'],
    ['bhw_check_result', "ALTER TABLE resident_records ADD COLUMN bhw_check_result ENUM('Approve','Reject') NULL AFTER bhw_check_by"],
    ['bhw_check_note', 'ALTER TABLE resident_records ADD COLUMN bhw_check_note VARCHAR(255) NULL AFTER bhw_check_result'],
    ['bhw_check_date', 'ALTER TABLE resident_records ADD COLUMN bhw_check_date DATETIME NULL AFTER bhw_check_note'],
];

echo $apply ? "Applying BHW registration check migration...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

foreach ($columns as [$column, $sql]) {
    if (column_exists($pdo, 'resident_records', $column)) {
        echo "  resident_records.{$column}: already migrated, skipping.\n";
        continue;
    }
    echo "  resident_records.{$column}: would be added.\n";
    if ($apply) {
        $pdo->exec($sql);
        echo "  resident_records.{$column}: added.\n";
    }
}

$fk = 'fk_resident_bhw_check_by';
if (constraint_exists($pdo, 'resident_records', $fk)) {
    echo "  {$fk}: already present, skipping.\n";
} else {
    echo "  {$fk}: would be added.\n";
    if ($apply) {
        $pdo->exec("ALTER TABLE resident_records ADD CONSTRAINT {$fk} FOREIGN KEY (bhw_check_by) REFERENCES users(id)");
        echo "  {$fk}: added.\n";
    }
}

$role = $pdo->prepare('SELECT id FROM user_access WHERE access_name = ?');
$role->execute([ROLE_BHW]);
$role_id = $role->fetchColumn();
if (!$role_id) {
    echo "\n  Role '" . ROLE_BHW . "' not found; skipped the permissions.\n";
    exit(1);
}

$check = $pdo->prepare('SELECT can_access FROM role_permissions WHERE user_access = ? AND permission_key = ?');
$grant = $pdo->prepare(
    'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified)
     VALUES (?, ?, 1, NOW())
     ON DUPLICATE KEY UPDATE can_access = 1, date_modified = NOW()'
);

echo "\n";
foreach (['resident_verification.view', 'resident_verification.recommend'] as $key) {
    $check->execute([$role_id, $key]);
    $current = $check->fetchColumn();
    if ($current !== false && (int) $current === 1) {
        echo "  $key: already granted to the BHW.\n";
        continue;
    }
    echo "  $key: " . ($current === false ? 'no row' : 'off') . ' -> on' . ($apply ? '' : ' (would change)') . "\n";
    if ($apply) {
        $grant->execute([$role_id, $key]);
    }
}
echo $apply ? "\n  Done.\n" : "\n  Run with --apply to make the changes.\n";
