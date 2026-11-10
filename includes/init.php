<?php
// Bootstrap: every page includes this file first. The load order matters, each file may use the ones above it:
// session, constants, database ($pdo), then helpers that query the database, then the access-control files.

// Error display is decided before anything else loads, so a fatal error in an include never reaches the screen
// (the host's php.ini may have display_errors on, as XAMPP does). ENVIRONMENT is a server variable, not .env (ENV.md).
if (getenv('ENVIRONMENT') === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/activity-logger.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/input-validation.php';
require_once __DIR__ . '/sitios.php';
require_once __DIR__ . '/civil-statuses.php';
require_once __DIR__ . '/religions.php';
require_once __DIR__ . '/duplicate-check.php';
require_once __DIR__ . '/place-of-birth.php';
require_once __DIR__ . '/auth-helpers.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/role-guard.php';
require_once __DIR__ . '/csrf-token.php';
require_once __DIR__ . '/otp.php';
require_once __DIR__ . '/admin-sidebar.php';
require_once __DIR__ . '/admin-navbar.php';
require_once __DIR__ . '/staff-notifications.php';
require_once __DIR__ . '/resident-sidebar.php';
require_once __DIR__ . '/list-controls.php';
require_once __DIR__ . '/report-export.php';
require_once __DIR__ . '/report-filters.php';
require_once __DIR__ . '/blotter-reasons.php';
require_once __DIR__ . '/blotter-fee.php';
require_once __DIR__ . '/sse.php';
require_once __DIR__ . '/rejection-reasons.php';
require_once __DIR__ . '/resident-registration.php';
require_once __DIR__ . '/record-view.php';
require_once __DIR__ . '/report-view.php';

// BASE_URL is the path prefix the app runs under ('/Barangay-RMS' on XAMPP, '' on its own domain). Build every
// redirect and asset link from it instead of a hard-coded leading '/'.
define('BASE_URL', rtrim($env['BASE_URL'] ?? '', '/'));

// APP_BASE_URL is the full public address (scheme, host and BASE_URL). It is for links that must work from
// outside, such as the QR code on a document and PayMongo callbacks. Blank falls back to the current request.
define('APP_BASE_URL', rtrim($env['APP_BASE_URL'] ?? '', '/') ?: (
    (request_is_https() ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL
));

// The Host header is client-supplied, so on a real server a blank APP_BASE_URL lets a forged Host reach emailed links
// and QR codes. Warn once per session; local XAMPP is the only place the fallback is meant for.
if (trim((string) ($env['APP_BASE_URL'] ?? '')) === '' && PHP_SAPI !== 'cli' && empty($_SESSION['app_base_url_warned'])
    && !preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'))) {
    error_log('APP_BASE_URL is blank on a non-local host; links are being built from the request Host header. Set it in .env.');
    $_SESSION['app_base_url_warned'] = true;
}

require_once __DIR__ . '/host-split.php';
host_split_enforce($env['STAFF_HOST'] ?? '');
