<?php
// Common helper functions

// Output escaping
function esc($text) {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Activity logging (Phase 4 wire-in point)
function log_activity($user_id, $description, $pdo = null) {
    global $pdo as $globalPdo;
    $db = $pdo ?? $globalPdo;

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
