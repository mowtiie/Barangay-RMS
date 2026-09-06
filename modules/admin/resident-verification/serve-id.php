<?php
/**
 * =====================================================================
 * SERVE GOVERNMENT ID — modules/admin/resident-verification/serve-id.php
 * =====================================================================
 * The ONLY way to ever read a resident's uploaded government ID back
 * out. Not one of the 3 files the phase spec named (index/review/
 * controller) — added because review.php needs some way to actually
 * display the ID, and /uploads/id-verification/ is deliberately walled
 * off by its own .htaccess (Deny from all) so nothing can reach these
 * files by a direct URL. This endpoint bypasses that wall on purpose:
 * it reads the file straight off disk with PHP (a filesystem read, not
 * an HTTP request), AFTER checking the role itself — Apache's .htaccess
 * rule never even applies to this code path.
 *
 * RA 10173 (CLAUDE.md: "log access to sensitive records") — a
 * government ID scan is sensitive PII, so every successful read here
 * writes a user_logs row, same as an approve/reject decision would.
 * =====================================================================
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

// RA 10173 access log — see this file's top comment.
log_activity((int)$_SESSION['user_id'], "Viewed government ID document for resident #$id");

header('Content-Type: ' . $content_type);
header('Content-Length: ' . (string)filesize($full_path));
header('Content-Disposition: inline; filename="id-document.' . $ext . '"');
// Stops the browser from trying to guess/override the content type
// based on the file's contents — we've already determined it correctly
// above from the file's actual extension.
header('X-Content-Type-Options: nosniff');
readfile($full_path);
exit;
