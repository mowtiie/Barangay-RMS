<?php
// Application bootstrap - include this in every page
//
// Order matters here:
//   1. session.php   - starts the session (everything else may need $_SESSION)
//   2. constants.php - role names, doc types, etc. (no dependencies)
//   3. db.php         - opens $pdo (auth-helpers/helpers/activity-logger query the DB)
//   4. activity-logger.php - log_activity() (needs $pdo)
//   5. helpers.php    - esc(), redirect(), etc.
//   6. auth-helpers.php - password hashing, get_user_from_db(), create/destroy_session() (needs $pdo, session)
//   7. permissions.php  - has_permission() / permissions_for_role() (needs $pdo, constants)  data-driven RBAC (module 2.8.4)
//   8. role-guard.php   - require_login()/require_role()/require_permission() (needs log_activity() + permissions.php)
//   9. csrf-token.php   - no dependencies, order-independent

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/activity-logger.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/money.php';           // money_parse() / money_to_centavos() / peso(): peso amounts in centavos
require_once __DIR__ . '/input-validation.php'; // shared name / contact / length rules (2026-10)
require_once __DIR__ . '/sitios.php';          // sitio_names() / sitio_resolve() / render_sitio_field(): the managed sitio list (2026-10)
require_once __DIR__ . '/duplicate-check.php'; // find_similar_residents() / survey_duplicate_check(): near-duplicate detection (2026-10)
require_once __DIR__ . '/place-of-birth.php'; // pob_validate() / render_pob_fields() / pob_format(): City + Province of birth (2026-10)
require_once __DIR__ . '/auth-helpers.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/role-guard.php';
require_once __DIR__ . '/csrf-token.php';
require_once __DIR__ . '/otp.php';             // login codes + "remember this device" (docs/plans/OTP_PLAN.md, 2026-10)
require_once __DIR__ . '/admin-sidebar.php';  // render_admin_sidebar()  the one admin nav (module 2.8.4 Phase C)
require_once __DIR__ . '/admin-navbar.php';    // render_admin_navbar()  the one admin topbar (same consolidation, applied later)
require_once __DIR__ . '/staff-notifications.php'; // render_staff_notification_bell()  navbar queue-depth bell
require_once __DIR__ . '/resident-sidebar.php'; // render_resident_sidebar()  the resident portal nav (Phase 16)
require_once __DIR__ . '/list-controls.php';   // render_list_toolbar()  checkbox-select + above-table actions on list pages
require_once __DIR__ . '/report-export.php';   // report_meta() / handle_report_export()  CSV + print-to-PDF for modules/admin/reports/
require_once __DIR__ . '/report-filters.php';  // report_filters() / render_report_filters()  shared filter engine for modules/admin/reports/
require_once __DIR__ . '/blotter-reasons.php';   // blotter_reasons() / blotter_reason_validate() / render_blotter_reason_fields(): the predefined blotter reasons (2026-10)
require_once __DIR__ . '/record-view.php';     // render_record_view() / log_record_view(): read-only record pages (the View button on a list)
require_once __DIR__ . '/report-view.php';     // report_view() / render_report_table()  the shared on-screen side of the reports (2026-10 UI pass)

// Make PDO available globally
// (already in $pdo from config/db.php, just ensure it's accessible)

// ---------------------------------------------------------------------
// BASE_URL  the app's path prefix, e.g. '/Barangay-RMS' locally under
// XAMPP's htdocs, or '' once deployed to its own domain root in
// production. Every header('Location: ...') redirect in the app should
// be built as BASE_URL . '/some/path.php' instead of hardcoding a
// leading '/', or redirects will 404 in whichever of the two setups
// BASE_URL doesn't match. Comes from .env (see config/db.php for why
// environment-specific values live there instead of in committed code)
// via the $env array that config/db.php already parsed above.
define('BASE_URL', rtrim($env['BASE_URL'] ?? '', '/'));

// ---------------------------------------------------------------------
// APP_BASE_URL  full origin + path prefix (scheme + host + BASE_URL),
// e.g. 'https://balibago-rms.online' in production, or a tunnel URL like
// 'https://xxxx.ngrok-free.app/Barangay-RMS' during local PayMongo
// testing (Phase 12A). Needed anywhere the app builds an ABSOLUTE,
// publicly-reachable URL that shouldn't depend on which host happened
// to make the CURRENT request  e.g. a document's QR verification link
// (docreq_verify_url() in includes/document-requests.php) must resolve
// the same way whether STAFF release the document from an internal
// session or the public reaches the app through a tunnel/live domain.
//
// Comes from .env's APP_BASE_URL. Left blank, this falls back to
// guessing scheme+host from the current request (the old behavior,
// still fine for solo local dev with no tunnel)  set it explicitly for
// any real deployment so switching hosts is a one-line .env change.
define('APP_BASE_URL', rtrim($env['APP_BASE_URL'] ?? '', '/') ?: (
    ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL
));

require_once __DIR__ . '/host-split.php';
host_split_enforce($env['STAFF_HOST'] ?? '');

require_once __DIR__ . '/read-only.php';
read_only_guard();

// Error reporting
if (getenv('ENVIRONMENT') === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}
