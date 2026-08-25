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
