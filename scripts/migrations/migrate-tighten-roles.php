<?php
/**
 * Least-privilege review (2026-10-12): how long personal data is kept (data_retention.edit) is the Chairman's, and changing fees,
 * validity and the court fee is the separate document_settings.fees (Chairman only). migrate-permissions.php never overwrites a
 * saved grant, so an existing database still lets the Secretary change retention. This takes that grant away. Run
 * migrate-permissions.php --apply as well so the new document_settings.fees permission exists.
 * Run: php scripts/migrations/migrate-tighten-roles.php [--apply]. Idempotent. The Administrator can still grant either back in
 * Role Permissions.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../config/db.php'; // $pdo
require_once __DIR__ . '/../../includes/constants.php';

$apply = in_array('--apply', $argv, true);

echo $apply ? "Applying role tightening...\n\n" : "Dry run (pass --apply to make changes)...\n\n";

$stmt = $pdo->prepare(
    "SELECT rp.id FROM role_permissions rp JOIN user_access ua ON ua.id = rp.user_access
      WHERE ua.access_name = ? AND rp.permission_key = 'data_retention.edit' AND rp.can_access = 1"
);
$stmt->execute([ROLE_SECRETARY]);
$ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

if (!$ids) {
    echo "  Secretary data_retention.edit: already off, skipping.\n";
    exit;
}
echo "  Secretary data_retention.edit: would be turned off.\n";
if ($apply) {
    $pdo->prepare('UPDATE role_permissions SET can_access = 0, date_modified = NOW() WHERE id = ?')->execute([$ids[0]]);
    echo "  Secretary data_retention.edit: turned off.\n";
}
