<?php
// Common helper functions

// Output escaping
function esc($text) {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * Writes one row to user_logs — this IS the Activity Logs / Audit Trail
 * module (2.8.2). Every state-changing action (login, add/update/archive,
 * document release, reservation approval, etc.) should call this instead
 * of inserting into user_logs directly, so the logging behavior (and any
 * future changes to it) lives in exactly one place.
 *
 * GOTCHA: user_logs.user_id is NOT NULL with a foreign key to users(id).
 * That means you can only log an action against a real row in the STAFF
 * `users` table. Residents don't have a users(id) row (see the schema
 * note on resident_records.username/password) — resident-initiated
 * actions currently can't be written to user_logs at all. Until/unless
 * that's revisited with the adviser, resident-side code falls back to
 * PHP's error_log() instead of calling this function.
 *
 * @param int $user_id staff user's id (users.id) who performed the action
 * @param string $description human-readable summary, e.g. "Archived resident #42"
 * @param PDO|null $db_override pass a specific PDO instance in tests; normal
 *        callers can omit this and the global $pdo (from config/db.php) is used
 */
function log_activity(int $user_id, string $description, ?PDO $db_override = null): bool {
    global $pdo;
    $db = $db_override ?? $pdo;

    if (!$db) {
        return false;
    }

    try {
        $stmt = $db->prepare('INSERT INTO user_logs (user_id, description, log_date) VALUES (?, ?, NOW())');
        return $stmt->execute([$user_id, $description]);
    } catch (PDOException $e) {
        error_log('Activity logging failed: ' . $e->getMessage());
        return false;
    }
}

// Redirect with message (uses session flash message)
function redirect($url, $message = null, $type = 'info') {
    if ($message) {
        $_SESSION['message'] = ['text' => $message, 'type' => $type];
    }
    header('Location: ' . $url);
    exit;
}

// Get and clear flash message
function get_message() {
    if (isset($_SESSION['message'])) {
        $message = $_SESSION['message'];
        unset($_SESSION['message']);
        return $message;
    }
    return null;
}

/**
 * Stashes validation errors + the user's submitted values in the
 * session, then the caller redirects back to the form page. This is
 * how controller.php sends a failed add/edit back to create.php/
 * edit.php WITHOUT losing what the user already typed. Pairs with
 * get_form_errors() below, which reads this back and clears it.
 *
 * Used by every CRUD module built on this pattern (Resident Records is
 * the reference implementation) — not resident-specific.
 *
 * @param string[] $errors human-readable messages to show above the form
 * @param array $old the raw $_POST the user submitted, to re-fill the form
 */
function flash_form_errors(array $errors, array $old = []): void {
    $_SESSION['form_errors'] = $errors;
    $_SESSION['form_old'] = $old;
}

/**
 * Reads back whatever flash_form_errors() stashed (or empty arrays if
 * nothing did — i.e. this is a fresh, first-time page load) and clears
 * it so it doesn't leak into the NEXT form the user visits.
 *
 * @return array{errors: string[], old: array}
 */
function get_form_errors(): array {
    $errors = $_SESSION['form_errors'] ?? [];
    $old = $_SESSION['form_old'] ?? [];
    unset($_SESSION['form_errors'], $_SESSION['form_old']);
    return ['errors' => $errors, 'old' => $old];
}

/**
 * Validates and stores an uploaded image (resident ID photo, official's
 * headshot, etc.) under /uploads/<$sub_dir>/. Shared by every module
 * that needs image uploads — write this logic once here, not per module.
 *
 * Two things matter for security here, beyond just "does it look like
 * an image":
 *   1. We NEVER keep the browser-supplied filename. A submitted name
 *      like "../../config/db.php" or one with executable-looking
 *      characters is replaced with a random hex name we generate
 *      ourselves, so there's no path-traversal or filename-collision
 *      risk at all.
 *   2. We check the MIME type by reading the file's actual bytes
 *      (finfo_file), not the Content-Type the browser claims or the
 *      .jpg/.png extension on the original filename — both of those
 *      are just labels the uploader controls and can lie about (e.g.
 *      renaming a malicious .php file to photo.jpg). /uploads also has
 *      its own .htaccess blocking PHP execution as a second layer of
 *      defense on top of this check.
 *
 * @param array $file one element of $_FILES, e.g. $_FILES['image']
 * @param string $sub_dir folder under /uploads/ to store into, e.g. 'resident-ids'
 * @param string[] $allowed_mime_types real MIME types to accept, e.g. ['image/jpeg', 'image/png']
 * @return array{ok: bool, path: ?string, error: ?string} $path (when ok)
 *         is relative to /uploads/, e.g. 'resident-ids/ab12....jpg' —
 *         store THAT in the database, not a full filesystem path
 */
function handle_image_upload(array $file, string $sub_dir, array $allowed_mime_types): array {
    // No file chosen isn't an error — the image field is optional.
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'File upload failed (error code ' . $file['error'] . ').'];
    }
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return ['ok' => false, 'path' => null, 'error' => 'File is too large (max ' . (int)(MAX_UPLOAD_SIZE / 1024 / 1024) . 'MB).'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed_mime_types, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Unsupported file type. Allowed: ' . implode(', ', $allowed_mime_types)];
    }

    $ext = $mime === 'image/png' ? 'png' : 'jpg';
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;

    $upload_dir = dirname(__DIR__) . '/uploads/' . $sub_dir . '/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not save the uploaded file.'];
    }

    return ['ok' => true, 'path' => $sub_dir . '/' . $filename, 'error' => null];
}

// Date formatting
function format_date($date_string, $format = 'M d, Y') {
    if (empty($date_string)) {
        return '';
    }
    return date($format, strtotime($date_string));
}

// Validate email
function is_valid_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Generate random string (for temporary tokens)
function random_string($length = 32) {
    return bin2hex(random_bytes($length / 2));
}
