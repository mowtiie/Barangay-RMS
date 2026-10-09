<?php
/**
 * The ONLY way to read a resident's uploaded government ID back. /uploads/id-verification/ is walled
 * off by its own .htaccess (deny all), so this endpoint reads the file off disk with PHP after
 * checking the permission itself.
 * RA 10173: every successful read writes a user_logs row, as a decision would.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('resident_verification.view');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Invalid request.');
}

$stmt = $pdo->prepare('SELECT id_document_path FROM resident_records WHERE id = ?');
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row || empty($row['id_document_path'])) {
    http_response_code(404);
    die('File not found.');
}

// Defensive path check: this value only ever comes from what
// handle_id_document_upload() itself wrote (a random hex filename under
// id-verification/), but a DB value should never be trusted blindly the
// moment it's about to be used to build a filesystem path.
$relative_path = $row['id_document_path'];
if (strpos($relative_path, '..') !== false || strpos($relative_path, 'id-verification/') !== 0) {
    http_response_code(400);
    die('Invalid file path.');
}

$full_path = dirname(__DIR__, 3) . '/uploads/' . $relative_path;
if (!is_file($full_path)) {
    http_response_code(404);
    die('File not found.');
}

$ext = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));
$content_types = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'pdf'  => 'application/pdf',
];
$content_type = $content_types[$ext] ?? 'application/octet-stream';

// RA 10173 access log  see this file's top comment.
log_activity((int)$_SESSION['user_id'], "Viewed government ID document for resident #$id");

header('Content-Type: ' . $content_type);
header('Content-Length: ' . (string)filesize($full_path));
header('Content-Disposition: inline; filename="id-document.' . $ext . '"');
// Stops the browser from trying to guess/override the content type
// based on the file's contents  we've already determined it correctly
// above from the file's actual extension.
header('X-Content-Type-Options: nosniff');
readfile($full_path);
exit;
