<?php
/**
 * The only way to read a file back out of /uploads/backups/ (its .htaccess denies all direct access).
 * It reads the file off disk after its own Administrator role check.
 * RA 10173: a dump is every resident's record at once, so every successful download writes a user_logs
 * row.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/backup-helper.php';

require_role([ROLE_ADMIN]);

$requested = (string) ($_GET['file'] ?? '');

// The filename must be EXACTLY what backup_new_filename() generates: no path separators, no traversal.
if (!preg_match('/^[A-Za-z0-9._-]+\.sql\.enc$/', $requested) || str_contains($requested, '..')) {
    http_response_code(400);
    die('Invalid file name.');
}

$full_path = backup_storage_dir() . '/' . $requested;
if (!is_file($full_path)) {
    http_response_code(404);
    die('File not found.');
}

// Only app-key files leave the server: the Administrator cannot read them (no .env access in the app). Plain .sql dumps
// and passphrase files would hand the IT-only role every resident record.
if (backup_peek_encryption_mode($full_path) !== BACKUP_ENC_MODE_APP_KEY) {
    http_response_code(403);
    die('This backup is not encrypted with the built-in key, so it cannot be downloaded.');
}

log_activity((int) $_SESSION['user_id'], "Downloaded backup file {$requested}");

header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($full_path));
header('Content-Disposition: attachment; filename="' . $requested . '"');
header('X-Content-Type-Options: nosniff');
readfile($full_path);
exit;
