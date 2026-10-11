<?php
/**
 * The Punong Barangay's name and uploaded signature printed on every document, plus the letterhead
 * seals.
 * - Versioned in document_signatories: the row with archive IS NULL is current. Changing the name or
 *   signature archives it and adds a row, and each issued document records the row it was issued under
 *   (document_request.signatory_id), so an old document keeps its own signatory. Not in the approved
 *   data dictionary (scripts/migrations/migrate-signatories.php); confirm with the adviser.
 * - Seals are barangay_settings keys seal_barangay / seal_municipal (relative paths, '' = none) and
 *   are not frozen per document.
 * - Files live in uploads/document-images/ behind a deny-all .htaccess and are embedded as data: URIs
 *   (document_image_data_uri()), never linked, so they are only visible through a page that passed its
 *   own access check. Files are never deleted: an old document still needs its signature.
 */

require_once __DIR__ . '/barangay-settings.php';

const DOCUMENT_IMAGES_DIR = 'document-images';
const DOCUMENT_IMAGE_MAX_BYTES = 2 * 1024 * 1024; // 2 MB
const DOCUMENT_IMAGE_MIME = ['image/png', 'image/jpeg', 'image/webp'];

/** The current signatory row, or a blank one if none exists yet. */
function current_signatory(PDO $pdo): array
{
    $row = $pdo->query('SELECT * FROM document_signatories WHERE archive IS NULL ORDER BY id DESC LIMIT 1')->fetch();
    return $row ?: ['id' => null, 'signatory_name' => '', 'signature_path' => null];
}

/** The id to freeze onto a document being issued now, or null if the table is empty. */
function current_signatory_id(PDO $pdo): ?int
{
    $id = current_signatory($pdo)['id'];
    return $id !== null ? (int) $id : null;
}

/** A document's own signatory (what it was issued under), or a blank one. */
function signatory_for_document(PDO $pdo, array $r): array
{
    if (!empty($r['signatory_id'])) {
        $stmt = $pdo->prepare('SELECT * FROM document_signatories WHERE id = ?');
        $stmt->execute([(int) $r['signatory_id']]);
        if ($row = $stmt->fetch()) {
            return $row;
        }
    }
    return ['id' => null, 'signatory_name' => '', 'signature_path' => null];
}

/**
 * Make a new current signatory: archives the current row and inserts
 * this one, in the caller's transaction. Old rows stay for the documents
 * that point at them.
 */
function set_current_signatory(PDO $pdo, string $name, ?string $signaturePath, int $staffId): int
{
    $pdo->prepare('UPDATE document_signatories SET archive = NOW(), date_modified = NOW() WHERE archive IS NULL')->execute();
    $pdo->prepare('INSERT INTO document_signatories (signatory_name, signature_path, added_by, date_added) VALUES (?, ?, ?, NOW())')
        ->execute([$name, $signaturePath, $staffId]);
    return (int) $pdo->lastInsertId();
}

/**
 * Store an uploaded signature/seal image. Same rules as every other
 * upload (handle_image_upload()), PNG/JPEG/WebP only, 2 MB max.
 *
 * @return array{ok: bool, path: ?string, error: ?string} path null = no file chosen
 */
function handle_document_image_upload(array $file): array
{
    if (isset($file['error'], $file['size']) && $file['error'] === UPLOAD_ERR_OK && $file['size'] > DOCUMENT_IMAGE_MAX_BYTES) {
        return ['ok' => false, 'path' => null, 'error' => 'Image is too large (max 2 MB).'];
    }
    $result = handle_image_upload($file, DOCUMENT_IMAGES_DIR, DOCUMENT_IMAGE_MIME);
    if (!$result['ok'] && str_starts_with((string) $result['error'], 'Unsupported')) {
        $result['error'] = 'Please upload a PNG, JPG, or WebP image.';
    }
    return $result;
}

/**
 * A stored document image as a data: URI for an <img src>, or null if
 * there's none or the path isn't one of ours.
 */
/** The barangay seal for login screens: the uploaded letterhead seal, else the bundled placeholder. */
function barangay_seal_src(): string
{
    return document_image_data_uri(barangay_setting('seal_barangay'))
        ?? (BASE_URL . '/assets/images/seal-placeholder.svg');
}

function document_image_data_uri(?string $relativePath): ?string
{
    if (!$relativePath || str_contains($relativePath, '..') || !str_starts_with($relativePath, DOCUMENT_IMAGES_DIR . '/')) {
        return null;
    }
    $full = dirname(__DIR__) . '/uploads/' . $relativePath;
    if (!is_file($full)) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
    if (!in_array($mime, DOCUMENT_IMAGE_MIME, true)) {
        return null;
    }
    return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($full));
}
