<?php
/**
 * =====================================================================
 * BHW HOUSEHOLD ACCESS  scripts/migrations/migrate-bhw-households.php
 * =====================================================================
 * 2026-10: the Barangay Health Worker can view, add and edit households
 * (not archive), because house-to-house census work includes setting up a
 * household and adding its members (BHW intake). The new defaults are in
 * includes/permissions-catalog.php, but scripts/migrations/migrate-permissions.php
 * never overwrites a role_permissions row that already exists, so a
 * database seeded earlier keeps its old 0s. This turns the three on for
 * the BHW role.
 *
 * ONE-TIME. Re-running re-grants them, which would undo an Administrator
 * who later turned one off in Role Permissions, so only run it when you
 * mean to. (Fresh installs need nothing: they seed the new defaults.)
 *
 * Run:
 *     php scripts/migrations/migrate-bhw-households.php            # dry run
 *     php scripts/migrations/migrate-bhw-households.php --apply    # grant them
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
$keys = ['households.view', 'households.add', 'households.edit'];

echo $apply ? "Granting BHW household access...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$role = $pdo->prepare('SELECT id FROM user_access WHERE access_name = ?');
$role->execute([ROLE_BHW]);
$role_id = $role->fetchColumn();
if (!$role_id) {
    echo "  Role '" . ROLE_BHW . "' not found.\n";
    exit(1);
}

$check = $pdo->prepare('SELECT can_access FROM role_permissions WHERE user_access = ? AND permission_key = ?');
$grant = $pdo->prepare(
    'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified)
     VALUES (?, ?, 1, NOW())
     ON DUPLICATE KEY UPDATE can_access = 1, date_modified = NOW()'
);

foreach ($keys as $key) {
    $check->execute([$role_id, $key]);
    $current = $check->fetchColumn();
    if ($current !== false && (int) $current === 1) {
        echo "  $key: already granted.\n";
        continue;
    }
    echo "  $key: " . ($current === false ? 'no row' : 'off') . ' -> on' . ($apply ? '' : ' (would change)') . "\n";
    if ($apply) {
        $grant->execute([$role_id, $key]);
    }
}
echo $apply ? "\n  Done.\n" : "\n  Run with --apply to grant them.\n";
