<?php
/**
 * ONE-TIME. Takes survey_rounds.manage (schedule and close a census round) off the Secretary in an existing database:
 * the new default is Chairman only, but migrate-permissions.php never overwrites an existing role_permissions row.
 * Re-running would undo an Administrator who later turned it back on, so only run it when you mean to.
 * Run: php scripts/migrations/migrate-rounds-chairman-only.php [--apply].
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../config/db.php'; // $pdo

$apply = in_array('--apply', $argv, true);
$key = 'survey_rounds.manage';

echo $apply ? "Revoking $key from the Secretary...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$role = $pdo->prepare('SELECT id FROM user_access WHERE access_name = ?');
$role->execute([ROLE_SECRETARY]);
$role_id = $role->fetchColumn();
if (!$role_id) {
    echo "  Role '" . ROLE_SECRETARY . "' not found.\n";
    exit(1);
}

$check = $pdo->prepare('SELECT can_access FROM role_permissions WHERE user_access = ? AND permission_key = ?');
$check->execute([$role_id, $key]);
$current = $check->fetchColumn();
if ($current === false || (int) $current === 0) {
    echo "  $key: already off for the Secretary.\n";
    exit(0);
}

echo "  $key: on -> off" . ($apply ? '' : ' (would change)') . "\n";
if ($apply) {
    $pdo->prepare('UPDATE role_permissions SET can_access = 0, date_modified = NOW() WHERE user_access = ? AND permission_key = ?')
        ->execute([$role_id, $key]);
    echo "\n  Done.\n";
}
