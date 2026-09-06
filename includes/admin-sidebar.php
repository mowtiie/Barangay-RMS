<?php
/**
 * =====================================================================
 * ADMIN SIDEBAR — includes/admin-sidebar.php
 * =====================================================================
 * The ONE source of the Record Management System's left-hand nav, and
 * the "where does a staff member land after login" logic.
 *
 * Every admin page calls  render_admin_sidebar('<key>')  where the
 * current page's item should be highlighted, in place of the
 * copy-pasted `<nav class="sidebar">` block that used to live in ~40
 * files (Phase C of module 2.8.4).
 *
 * There is no "Dashboard" any more (removed 2026-09) — after login, and
 * anywhere else that used to point at the dashboard, staff go to
 * admin_landing_url(): the FIRST nav item their role can actually open
 * (Resident Records for Chairman/Secretary, Survey Review for a BHW,
 * System Users for the Administrator).
 *
 * Visibility:
 *   - operational items -> has_permission() / has_any_permission()
 *     (module 2.8.4 — the Administrator toggles these per role)
 *   - System Users / Role Permissions / Backup & Restore -> Admin only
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
 * The nav items for the current session, in menu order.
 * @return array<array{0:string,1:string,2:string,3:bool}> [key, label, path, visible]
 */
function admin_nav_items(): array
{
    $role = $_SESSION['user_access'] ?? '';

    return [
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
}

/**
 * Absolute URL of the first nav item the current session can open — the
 * post-login landing page, and the fallback for anything that used to
 * send staff to the dashboard. Every valid staff role has at least one
 * visible item; the logout fallback is just paranoia.
 */
function admin_landing_url(): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    foreach (admin_nav_items() as [, , $path, $visible]) {
        if ($visible) {
            return $base . $path;
        }
    }
    return $base . '/modules/admin/login.php?logout=1';
}

/**
 * Emit the admin sidebar. $active is the menu key of the current page
 * ('residents', 'reports', …) so its <li> gets class="active".
 */
function render_admin_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    echo '            <nav class="sidebar">' . "\n";
    echo '                <ul class="sidebar-menu">' . "\n";
    foreach (admin_nav_items() as [$key, $label, $path, $visible]) {
        if (!$visible) {
            continue;
        }
        $cls = ($key === $active) ? ' class="active"' : '';
        // $label / $path are hardcoded in admin_nav_items(), not user input.
        echo '                    <li><a href="' . esc($base) . $path . '"' . $cls . '>' . $label . '</a></li>' . "\n";
    }
    echo '                </ul>' . "\n";
    echo '            </nav>' . "\n";
}
