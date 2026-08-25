<?php
// Session configuration and bootstrap
session_start();

// Session security settings
ini_set('session.use_only_cookies', 1);
ini_set('session.use_strict_mode', 1);

// Regenerate session ID to prevent fixation attacks
if (empty($_SESSION['initialized'])) {
    session_regenerate_id(true);
    $_SESSION['initialized'] = true;
}

// Logout handler
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: /');
    exit;
}

// User is logged in if session has user_id
define('IS_LOGGED_IN', isset($_SESSION['user_id']));
