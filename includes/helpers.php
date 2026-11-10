<?php
// Common helper functions

// Output escaping
function esc($text) {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * The staff navbar identity chip's photo, if the logged-in account has
 * one (users.profile_pic, cached in $_SESSION by create_session() 
 * see its doc comment in includes/auth-helpers.php). Returns '' when
 * there's none, so callers can echo this directly and fall back to the
 * chip's default CSS icon (.navbar-identity::before in components.css,
 * suppressed by the navbar-identity--has-photo class this markup adds).
 *
 * One shared function instead of repeating this markup inline, since
 * ~38 admin pages each render their own copy of the navbar (no shared
 * admin header partial exists yet, see modules/admin/*\/form.php /
 * index.php / view.php).
 */
function staff_navbar_avatar_html(): string {
    if (empty($_SESSION['profile_pic'])) {
        return '';
    }
    return '<img src="' . esc(BASE_URL . '/uploads/' . $_SESSION['profile_pic']) . '" alt="" class="navbar-identity-photo">';
}

/**
 * Background color for a staff role badge (the `.badge` class, see
 * components.css). One shared mapping so Staff Accounts' list and the
 * staff profile page's role display can't drift apart.
 */
function role_badge_color(string $role): string {
    return match ($role) {
        ROLE_ADMIN => '#7c3aed',     // purple
        ROLE_CHAIRMAN => '#2563eb',  // blue
        ROLE_SECRETARY => 'var(--color-success)', // green
        ROLE_BHW => '#f59e0b',       // orange
        default => '#6b7280',        // gray (e.g. Resident, though not managed here)
    };
}

/**
 * Inline <head> script that applies the saved dark/light choice BEFORE
 * the stylesheets paint, so moving between pages doesn't flash the light
 * theme for a frame first. Mirrors bootstrapTheme() in assets/js/ui.js
 * (which loads at end-of-body, too late to prevent the flash on its
 * own). "Follow system" stores nothing and is handled by the
 * @media (prefers-color-scheme) rule in base.css.
 *
 * Call this in every page <head>, immediately before the CSS <link>s.
 * The admin pages each inline their own <head> (there is no shared
 * admin header partial), so this is the one shared place that guarantee
 * lives.
 */
function theme_boot(): void
{
    echo "<script>(function(){try{var t=localStorage.getItem('theme');"
       . "if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);}"
       . "catch(e){}})();</script>\n";
}

// log_activity() moved to includes/activity-logger.php (required by
// init.php), the shared helper for writing to user_logs, the audit log
// surfaced through the Audit Trail report (2.7). See that file for the
// full doc comment, including the FK gotcha around resident-initiated
// actions.

// Redirect with message (uses session flash message)
function redirect($url, $message = null, $type = 'info') {
    if ($message) {
        $_SESSION['message'] = ['text' => $message, 'type' => $type];
    }
    header('Location: ' . $url);
    exit;
}

// Get and clear flash message
/** True for the page's own background check (initAutoRefresh in ui.js): it must not consume messages or mark things seen. */
function is_auto_refresh_request(): bool {
    return ($_SERVER['HTTP_X_AUTO_REFRESH'] ?? '') === '1' || defined('SSE_REQUEST');
}

function get_message() {
    if (is_auto_refresh_request()) {
        return null;
    }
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
 * how controller.php sends a failed add/edit back to form.php WITHOUT
 * losing what the user already typed. Pairs with get_form_errors()
 * below, which reads this back and clears it.
 *
 * Used by every CRUD module built on this pattern (Resident Records is
 * the reference implementation), not resident-specific.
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
 * nothing did, i.e. this is a fresh, first-time page load) and clears
 * it so it doesn't leak into the NEXT form the user visits.
 *
 * @return array{errors: string[], old: array}
 */
function get_form_errors(): array {
    if (is_auto_refresh_request()) {
        return ['errors' => [], 'old' => []];
    }
    $errors = $_SESSION['form_errors'] ?? [];
    $old = $_SESSION['form_old'] ?? [];
    unset($_SESSION['form_errors'], $_SESSION['form_old']);
    return ['errors' => $errors, 'old' => $old];
}

/**
 * Validates and stores an uploaded image (resident ID photo, official's
 * headshot, etc.) under /uploads/<$sub_dir>/. Shared by every module
 * that needs image uploads, write this logic once here, not per module.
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
 *      .jpg/.png extension on the original filename, both of those
 *      are just labels the uploader controls and can lie about (e.g.
 *      renaming a malicious .php file to photo.jpg). /uploads also has
 *      its own .htaccess blocking PHP execution as a second layer of
 *      defense on top of this check.
 *
 * @param array $file one element of $_FILES, e.g. $_FILES['image']
 * @param string $sub_dir folder under /uploads/ to store into, e.g. 'resident-ids'
 * @param string[] $allowed_mime_types real MIME types to accept, e.g. ['image/jpeg', 'image/png']
 * @return array{ok: bool, path: ?string, error: ?string} $path (when ok)
 *         is relative to /uploads/, e.g. 'resident-ids/ab12....jpg' 
 *         store THAT in the database, not a full filesystem path
 */
/**
 * Re-encodes a stored JPEG or WebP photo so its metadata (phone GPS location, camera, date) is gone (RA 10173: collect only
 * what is needed). The phone's rotation flag is applied first, or the photo would show sideways once the flag is dropped.
 * PNG has no camera metadata in practice and is left as is, so transparent signatures and seals keep their alpha.
 * Best effort: without GD, or if the image cannot be read, the original stays and the reason goes to the error log.
 */
function image_strip_metadata(string $path, string $mime): void {
    $readers = ['image/jpeg' => 'imagecreatefromjpeg', 'image/webp' => 'imagecreatefromwebp'];
    $writers = ['image/jpeg' => 'imagejpeg', 'image/webp' => 'imagewebp'];
    if (!isset($readers[$mime]) || !function_exists($readers[$mime]) || !function_exists($writers[$mime])) {
        return;
    }
    $img = @$readers[$mime]($path);
    if ($img === false) {
        error_log('image_strip_metadata: could not read ' . basename($path) . '; kept as uploaded.');
        return;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0 && ($rotated = imagerotate($img, $angle, 0)) !== false) {
            imagedestroy($img);
            $img = $rotated;
        }
    }
    if (!$writers[$mime]($img, $path, 90)) {
        error_log('image_strip_metadata: could not rewrite ' . basename($path) . '; kept as uploaded.');
    }
    imagedestroy($img);
}

function handle_image_upload(array $file, string $sub_dir, array $allowed_mime_types): array {
    // No file chosen isn't an error, the image field is optional.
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

    // MIME is what finfo sniffed from the bytes above, so this maps a
    // trusted value, not the browser-supplied filename, to an extension.
    $ext_by_mime = ['image/png' => 'png', 'image/webp' => 'webp', 'image/jpeg' => 'jpg'];
    $ext = $ext_by_mime[$mime] ?? 'jpg';
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;

    $upload_dir = dirname(__DIR__) . '/uploads/' . $sub_dir . '/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not save the uploaded file.'];
    }
    image_strip_metadata($upload_dir . $filename, $mime);

    return ['ok' => true, 'path' => $sub_dir . '/' . $filename, 'error' => null];
}

/**
 * Like handle_image_upload() above, but for government ID uploads at
 * resident self-registration (Phase 6B), kept as its own function
 * rather than a parameter tweak to handle_image_upload(), for two
 * reasons that would otherwise leak PDF-specific logic into every
 * existing caller of that function:
 *   1. Accepts application/pdf in addition to jpg/png (a scanned ID is
 *      often a PDF), handle_image_upload()'s mime->extension mapping
 *      only knows about png/jpg and has no PDF case.
 *   2. The file is REQUIRED here, not optional, registration cannot
 *      proceed without a government ID, so "no file chosen" is a real
 *      error, unlike an optional profile photo.
 *
 * SECURITY (RA 10173: a government ID scan is sensitive PII): this
 * stores into /uploads/id-verification/, a DIFFERENT directory from
 * /uploads/resident-ids/ (where admin-uploaded resident photos live).
 * /uploads/id-verification/ has its own .htaccess denying ALL direct
 * access, not just script execution like the general /uploads/.htaccess
 *  so the only way to ever read one of these files back is through
 * modules/admin/resident-verification/serve-id.php, which enforces its
 * own Admin/Secretary role check before touching the filesystem. Never
 * point a public <img src="..."> or <a href="..."> straight at a path
 * this function returns.
 *
 * @param array $file one element of $_FILES, e.g. $_FILES['id_document']
 * @return array{ok: bool, path: ?string, error: ?string} $path (when ok)
 *         is relative to /uploads/, e.g. 'id-verification/ab12....pdf' 
 *         store THAT in resident_records.id_document_path
 */
function handle_id_document_upload(array $file, string $sub_dir = 'id-verification'): array {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'error' => 'Please upload a copy of a valid government ID.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'ID upload failed (error code ' . $file['error'] . ').'];
    }
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return ['ok' => false, 'path' => null, 'error' => 'ID file is too large (max ' . (int)(MAX_UPLOAD_SIZE / 1024 / 1024) . 'MB).'];
    }

    // Sniff the ACTUAL file content, never trust the browser-supplied
    // Content-Type or the original filename's extension, both are just
    // labels the uploader controls and can lie about.
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset(ALLOWED_ID_DOCUMENT_TYPES[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Unsupported file type. Please upload a JPG, PNG, or PDF.'];
    }

    $ext = ALLOWED_ID_DOCUMENT_TYPES[$mime];
    // Never keep the browser-supplied filename (path traversal risk,
    // and it may contain the resident's real name/ID number, no
    // reason to leak that into a filename on disk).
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;

    $upload_dir = dirname(__DIR__) . '/uploads/' . $sub_dir . '/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not save the uploaded ID file.'];
    }
    image_strip_metadata($upload_dir . $filename, $mime);

    return ['ok' => true, 'path' => $sub_dir . '/' . $filename, 'error' => null];
}

/**
 * A resident's photo (uploads/resident-ids/) as a data: URI, or null if there is none, the path is not one, or the file is
 * gone. That folder denies direct requests (RA 10173), so the page's own access check is the only way to see a photo.
 */
function resident_photo_data_uri(?string $relativePath): ?string
{
    if (!$relativePath || str_contains($relativePath, '..') || !str_starts_with($relativePath, 'resident-ids/')) {
        return null;
    }
    $full = dirname(__DIR__) . '/uploads/' . $relativePath;
    if (!is_file($full)) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return null;
    }
    return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($full));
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
