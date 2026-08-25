<?php
// Application bootstrap - include this in every page

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

// Make PDO available globally
// (already in $pdo from config/db.php, just ensure it's accessible)

// Error reporting
if (getenv('ENVIRONMENT') === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}
