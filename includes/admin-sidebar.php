<?php
/**
 * =====================================================================
 * ADMIN SIDEBAR — includes/admin-sidebar.php
 * =====================================================================
 * The ONE source of the Record Management System's left-hand nav.
 *
 * Every admin page calls  render_admin_sidebar('<key>')  where the
 * current page's item should be highlighted, in place of the
 * copy-pasted `<nav class="sidebar">` block that used to live in ~40
 * files (Phase C of module 2.8.4).
 *
 * Visibility:
 *   - operational items -> has_permission() / has_any_permission()
 *     (module 2.8.4 — the Administrator toggles these per role)
 *   - System Users / Backup & Restore -> System Administrator only
 *   - Audit Trail -> System Administrator + Barangay Chairman
 * These match the require_role()/require_permission() guards on the
 * pages themselves — the sidebar only ever HIDES a link, it is never
 * the access control (that's on each page). If a link shows but the
 * page 403s, the two lists have drifted — fix them here and on the page.
 * =====================================================================
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/helpers.php';

/**
 * Emit the admin sidebar. $active is the menu key of the current page
 * ('residents', 'reports', 'dashboard', …) so its <li> gets class="active".
 */
function render_admin_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    $role = $_SESSION['user_access'] ?? '';

    // [key, label, path, visible] — array order IS the menu order.
    $items = [
        ['dashboard',             'Dashboard',             '/modules/admin/dashboard.php',                    true],
        ['residents',             'Resident Records',      '/modules/admin/residents/index.php',              has_permission('residents.view')],
        ['resident_verification', 'Resident Verification', '/modules/admin/resident-verification/index.php',  has_permission('resident_verification.view')],
        ['survey_review',         'Survey Review',         '/modules/admin/survey-review/index.php',          has_permission('survey_review.view')],
        ['officials',             'Officials & Staff',     '/modules/admin/officials/index.php',              has_permission('officials.view')],
        ['households',            'Household Records',     '/modules/admin/households/index.php',             has_permission('households.view')],
        ['blotters',              'Blotter Records',       '/modules/admin/blotters/index.php',               has_permission('blotters.view')],
        ['document_requests',     'Document Requests',     '/modules/admin/document-requests/index.php',      has_permission('document_requests.view')],
        ['court_reservations',    'Court Reservations',    '/modules/admin/court-reservations/index.php',     has_permission('court_reservations.view')],
        ['announcements',         'Announcements',         '/modules/admin/announcements/index.php',          has_permission('announcements.view')],
        ['system_users',          'System Users',          '/modules/admin/users/index.php',                  $role === ROLE_ADMIN],
        ['role_permissions',      'Role Permissions',      '/modules/admin/permissions/index.php',            $role === ROLE_ADMIN],
        ['revenue',               'Revenue Records',       '/modules/admin/revenue/index.php',                has_permission('revenue.view')],
        ['reports',               'Reports',               '/modules/admin/reports/index.php',                has_any_permission(REPORT_VIEW_KEYS)],
        ['audit_trail',           'Audit Trail',           '/modules/admin/reports/audit-trail.php',          in_array($role, [ROLE_ADMIN, ROLE_CHAIRMAN], true)],
        ['backup_restore',        'Backup & Restore',      '/modules/admin/utilities/backup-restore.php',     $role === ROLE_ADMIN],
    ];

    echo '            <nav class="sidebar">' . "\n";
    echo '                <ul class="sidebar-menu">' . "\n";
    foreach ($items as [$key, $label, $path, $visible]) {
        if (!$visible) {
            continue;
        }
        $cls = ($key === $active) ? ' class="active"' : '';
        // $label / $path are hardcoded above, not user input — no esc() needed.
        echo '                    <li><a href="' . esc($base) . $path . '"' . $cls . '>' . $label . '</a></li>' . "\n";
    }
    echo '                </ul>' . "\n";
    echo '            </nav>' . "\n";
}
