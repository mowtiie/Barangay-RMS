<?php
// Authentication and role-based access control

function require_login() {
    if (!IS_LOGGED_IN) {
        header('Location: /login.php');
        exit;
    }
}

function require_role($allowed_roles) {
    require_login();

    if (!isset($_SESSION['user_access']) || !in_array($_SESSION['user_access'], (array)$allowed_roles)) {
        http_response_code(403);
        die('Access denied: insufficient permissions');
    }
}

// Common role gates
function require_admin() {
    require_role('System Administrator');
}

function require_chairman() {
    require_role(['System Administrator', 'Barangay Chairman']);
}

function require_secretary() {
    require_role(['System Administrator', 'Barangay Chairman', 'Barangay Secretary']);
}

function require_bhw() {
    require_role(['System Administrator', 'Barangay Health Worker']);
}

function require_resident() {
    require_role('Resident');
}

// CSRF token generation and validation
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
