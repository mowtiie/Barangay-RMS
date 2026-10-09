<?php
/**
 * =====================================================================
 * PERMISSIONS MIGRATION  scripts/migrations/migrate-permissions.php
 * =====================================================================
 * Phase A of module 2.8.4 (Role Permissions). Run this once per database
 * (local and, later, the deployed one):
 *
 *     php scripts/migrations/migrate-permissions.php            # dry run  reports only
 *     php scripts/migrations/migrate-permissions.php --apply    # create + seed
 *     php scripts/migrations/migrate-permissions.php --apply --reset
 *                                                    # also reset existing
 *                                                    # grants to defaults
 *
 * It:
 *   1. creates the `role_permissions` and `feature_flags` tables if they
 *      don't exist (same DDL as docs/DATABASE_SCHEMA.sql), and
 *   2. seeds `role_permissions` from permission_default_grants()  one
 *      row per (staff role x permission key), can_access reflecting the
 *      hardcoded require_role() matrix as of the 2026-09 RBAC revision,
 *      and `feature_flags` with every e-service enabled.
 *
 * WITHOUT --reset, existing rows are left ALONE (so an Admin's later
 * matrix edits survive a re-run); only missing (role, key) pairs and
 * missing flags are added. WITH --reset, every seeded row is forced
 * back to its default  this is what the 2.8.4 UI's "Reset to defaults"
 * button will call.
 *
 * Safe to run against a live database: it only touches these two tables.
 * Idempotent.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php';                    // $pdo, $env
require_once __DIR__ . '/../../includes/constants.php';           // ROLE_*
require_once __DIR__ . '/../../includes/permissions-catalog.php'; // catalog + defaults

$apply = in_array('--apply', $argv, true);
$reset = in_array('--reset', $argv, true);

function table_exists(PDO $pdo, string $name): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$name]);
    return (bool) $stmt->fetchColumn();
}

$DDL = [
    'role_permissions' => <<<SQL
        CREATE TABLE role_permissions (
          id INT AUTO_INCREMENT PRIMARY KEY,
          user_access INT NOT NULL,
          permission_key VARCHAR(60) NOT NULL,
          can_access TINYINT(1) NOT NULL DEFAULT 0,
          date_modified DATETIME NULL,
          modified_by INT NULL,
          UNIQUE KEY uq_role_perm (user_access, permission_key),
          CONSTRAINT fk_rp_access FOREIGN KEY (user_access) REFERENCES user_access(id),
          CONSTRAINT fk_rp_modby FOREIGN KEY (modified_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        SQL,
    'feature_flags' => <<<SQL
        CREATE TABLE feature_flags (
          flag_key VARCHAR(40) PRIMARY KEY,
          enabled TINYINT(1) NOT NULL DEFAULT 1,
          date_modified DATETIME NULL,
          modified_by INT NULL,
          CONSTRAINT fk_ff_modby FOREIGN KEY (modified_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        SQL,
];

echo "=====================================================================\n";
echo " Barangay RMS  module 2.8.4 permissions migration\n";
echo "=====================================================================\n";
echo " Target database : " . ($env['DB_NAME'] ?? '?') . " @ " . ($env['DB_HOST'] ?? '?') . "\n";
foreach ($DDL as $t => $_) {
    echo sprintf("   %-18s %s\n", $t, table_exists($pdo, $t) ? 'exists' : 'MISSING  will create');
}
echo " Mode            : " . ($apply ? ($reset ? 'APPLY + RESET defaults' : 'APPLY (keep existing grants)') : 'dry run') . "\n";
echo "=====================================================================\n\n";

// Resolve the staff role ids we seed for.
$role_id = [];
foreach ($pdo->query('SELECT id, access_name FROM user_access') as $r) {
    $role_id[$r['access_name']] = (int) $r['id'];
}

$defaults = permission_default_grants();           // role name => [granted keys]
$all_keys = permission_all_keys();                 // every valid "<module>.<action>"
$flag_keys = array_keys(feature_flag_catalog());

$seed_roles = [ROLE_CHAIRMAN, ROLE_SECRETARY, ROLE_BHW];
$planned_rows = count($seed_roles) * count($all_keys);

echo "Catalog: " . count($all_keys) . " permission keys, "
    . count($seed_roles) . " staff roles  => {$planned_rows} role_permissions rows\n";
echo "         " . count($flag_keys) . " feature flags\n\n";

foreach ($seed_roles as $role) {
    if (!isset($role_id[$role])) {
        fwrite(STDERR, "user_access is missing '{$role}'  import docs/DATABASE_SCHEMA.sql first.\n");
        exit(1);
    }
    $granted = array_flip($defaults[$role] ?? []);
    $on = count(array_intersect_key(array_flip($all_keys), $granted));
    echo sprintf("  %-24s default: %d granted / %d\n", $role, $on, count($all_keys));
}

if (!$apply) {
    echo "\nDry run  no changes. Re-run with --apply to create + seed.\n";
    exit(0);
}

try {
    // DDL first, OUTSIDE any transaction  CREATE TABLE implicitly
    // commits in MySQL/MariaDB, so it can't live inside one.
    foreach ($DDL as $t => $sql) {
        if (!table_exists($pdo, $t)) {
            $pdo->exec($sql);
            echo "Created table {$t}.\n";
        }
    }

    // The seed is idempotent (INSERT ... ON DUPLICATE KEY), but wrap it
    // in a transaction so a mid-seed failure doesn't leave a partial
    // matrix.
    $pdo->beginTransaction();

    // role_permissions: one row per (role, key). Without --reset an
    // existing row is left untouched (a no-op self-update); with --reset
    // every seeded row is forced back to its catalog default.
    $ins = $pdo->prepare(
        $reset
            ? 'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified)
               VALUES (?, ?, ?, NOW())
               ON DUPLICATE KEY UPDATE can_access = VALUES(can_access), date_modified = NOW()'
            : 'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified)
               VALUES (?, ?, ?, NOW())
               ON DUPLICATE KEY UPDATE id = id'
    );

    $written = 0;
    foreach ($seed_roles as $role) {
        $granted = array_flip($defaults[$role] ?? []);
        foreach ($all_keys as $key) {
            $ins->execute([$role_id[$role], $key, isset($granted[$key]) ? 1 : 0]);
            $written++;
        }
    }
    echo "Seeded/checked {$written} role_permissions rows"
        . ($reset ? " (reset to defaults).\n" : " (existing grants kept).\n");

    // feature_flags: all enabled; never clobber an existing choice unless --reset.
    $insf = $pdo->prepare(
        $reset
            ? 'INSERT INTO feature_flags (flag_key, enabled, date_modified)
               VALUES (?, 1, NOW())
               ON DUPLICATE KEY UPDATE enabled = 1, date_modified = NOW()'
            : 'INSERT INTO feature_flags (flag_key, enabled, date_modified)
               VALUES (?, 1, NOW())
               ON DUPLICATE KEY UPDATE flag_key = flag_key'
    );
    foreach ($flag_keys as $fk) {
        $insf->execute([$fk]);
    }
    echo "Seeded/checked " . count($flag_keys) . " feature_flags rows.\n";

    $pdo->commit();

    echo "\n=====================================================================\n";
    echo " Done. Phase A infrastructure is in place.\n";
    echo " Every require_role() is still in effect  has_permission() now\n";
    echo " returns matching answers, ready for the Phase B guard swap.\n";
    echo "=====================================================================\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Migration FAILED, rolled back: " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
