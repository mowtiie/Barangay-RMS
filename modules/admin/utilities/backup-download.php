<?php
/**
 * =====================================================================
 * DOWNLOAD A BACKUP FILE  modules/admin/utilities/backup-download.php
 * =====================================================================
 * The only way to ever read a file back out of /uploads/backups/ 
 * that folder's own .htaccess denies ALL direct access (see its
 * comment), same wall serve-id.php works around for government ID
 * scans. This endpoint reads the file straight off disk (a filesystem
 * read, not an HTTP request) AFTER its own Admin role check.
 *
 * RA 10173  a full database dump is far more sensitive than any single
 * uploaded document (it's every resident's record at once), so every
 * successful download writes a user_logs row, same as serve-id.php
 * does for a single ID view.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/backup-helper.php';

require_role([ROLE_ADMIN]);

$requested = (string) ($_GET['file'] ?? '');

// The filename must be EXACTLY what backup_new_filename() generates
// no path separators, no traversal, nothing an attacker could steer.
// Accepts both .sql.enc (every backup this app writes now) and the
// plain .sql extension (backups made before encrypted backups shipped
// still sit in backup_storage_dir()  they stay downloadable here, just
// no longer restorable through the Restore form, which requires .sql.enc).
if (!preg_match('/^[A-Za-z0-9._-]+\.sql(\.enc)?$/', $requested) || str_contains($requested, '..')) {
    http_response_code(400);
    die('Invalid file name.');
}

$full_path = backup_storage_dir() . '/' . $requested;
if (!is_file($full_path)) {
    http_response_code(404);
    die('File not found.');
}

log_activity((int) $_SESSION['user_id'], "Downloaded backup file {$requested}");

header('Content-Type: ' . (str_ends_with($requested, '.enc') ? 'application/octet-stream' : 'application/sql'));
header('Content-Length: ' . (string) filesize($full_path));
header('Content-Disposition: attachment; filename="' . $requested . '"');
header('X-Content-Type-Options: nosniff');
readfile($full_path);
exit;
