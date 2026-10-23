<?php
/**
 * ONE-TIME. Turns off survey_rounds.mark for the Secretary and the Chairman in an existing database: Field Work and
 * marking households counted are the BHW's job. The catalog default changed, but a stored role_permissions row always
 * wins, so a row saved earlier keeps the old access. Re-running overrides an Administrator who later turned it back on.
 * Run: php scripts/migrations/migrate-secretary-no-fieldwork.php [--apply].
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
$key = 'survey_rounds.mark';

echo $apply ? "Removing $key from the Secretary and the Chairman...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$role = $pdo->prepare('SELECT id FROM user_access WHERE access_name = ?');
$check = $pdo->prepare('SELECT can_access FROM role_permissions WHERE user_access = ? AND permission_key = ?');
$revoke = $pdo->prepare(
    'INSERT INTO role_permissions (user_access, permission_key, can_access, date_modified)
     VALUES (?, ?, 0, NOW())
     ON DUPLICATE KEY UPDATE can_access = 0, date_modified = NOW()'
);

foreach ([ROLE_SECRETARY, ROLE_CHAIRMAN] as $name) {
    $role->execute([$name]);
    $role_id = $role->fetchColumn();
    if (!$role_id) {
        echo "  Role '$name' not found.\n";
        continue;
    }
    $check->execute([$role_id, $key]);
    $current = $check->fetchColumn();
    if ($current !== false && (int) $current === 0) {
        echo "  $name: already off.\n";
        continue;
    }
    echo "  $name: " . ($current === false ? 'no row (the new default is off)' : 'on') . ' -> off' . ($apply ? '' : ' (would change)') . "\n";
    if ($apply) {
        $revoke->execute([$role_id, $key]);
    }
}
echo $apply ? "\n  Done.\n" : "\n  Run with --apply to turn it off.\n";
