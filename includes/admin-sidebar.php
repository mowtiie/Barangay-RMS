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
 * NAV SHAPE: a flat list, except an item with a `children` key is a
 * collapsible group (a <details>/<summary>) — Reports is one, holding
 * the five report pages plus Audit Trail. A group has no page of its
 * own; clicking its summary just expands/collapses it (state persists
 * via localStorage — see initNavGroups() in assets/js/ui.js). It auto-
 * expands when one of its children is the active page.
 *
 * There is no "Dashboard" (removed 2026-09) — after login, and anywhere
 * else that used to point at the dashboard, staff go to
 * admin_landing_url(): the FIRST leaf their role can open.
 *
 * Visibility mirrors the require_role()/require_permission() guards on
 * the pages themselves — the sidebar only ever HIDES a link, it is
 * never the access control. If a link shows but the page 403s, the two
 * lists have drifted — fix them here and on the page.
 * =====================================================================
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/helpers.php';

/**
 * The nav tree for the current session, in menu order.
 *
 * Leaf:  ['key'=>, 'label'=>, 'path'=>, 'visible'=>bool]
 * Group: ['key'=>, 'label'=>, 'children'=>[ ...leaves... ]]
 *        (a group is shown iff at least one child is visible)
 */
function admin_nav_items(): array
{
    $role = $_SESSION['user_access'] ?? '';

    return [
        ['key' => 'residents',             'label' => 'Resident Records',      'path' => '/modules/admin/residents/index.php',             'visible' => has_permission('residents.view')],
        ['key' => 'resident_verification', 'label' => 'Resident Verification', 'path' => '/modules/admin/resident-verification/index.php', 'visible' => has_permission('resident_verification.view')],
        ['key' => 'survey_review',         'label' => 'Survey Review',         'path' => '/modules/admin/survey-review/index.php',         'visible' => has_permission('survey_review.view')],
        ['key' => 'officials',             'label' => 'Officials & Staff',     'path' => '/modules/admin/officials/index.php',             'visible' => has_permission('officials.view')],
        ['key' => 'households',            'label' => 'Household Records',     'path' => '/modules/admin/households/index.php',            'visible' => has_permission('households.view')],
        ['key' => 'blotters',              'label' => 'Blotter Records',       'path' => '/modules/admin/blotters/index.php',              'visible' => has_permission('blotters.view')],
        ['key' => 'document_requests',     'label' => 'Document Requests',     'path' => '/modules/admin/document-requests/index.php',     'visible' => has_permission('document_requests.view')],
        ['key' => 'court_reservations',    'label' => 'Court Reservations',    'path' => '/modules/admin/court-reservations/index.php',    'visible' => has_permission('court_reservations.view')],
        ['key' => 'announcements',         'label' => 'Announcements',         'path' => '/modules/admin/announcements/index.php',         'visible' => has_permission('announcements.view')],
        ['key' => 'revenue',               'label' => 'Revenue Records',       'path' => '/modules/admin/revenue/index.php',               'visible' => has_permission('revenue.view')],

        ['key' => 'reports', 'label' => 'Reports', 'children' => [
            ['key' => 'report_population', 'label' => 'Population Report',      'path' => '/modules/admin/reports/population.php',     'visible' => has_permission('report_population.view')],
            ['key' => 'report_gender',     'label' => 'Gender List Report',    'path' => '/modules/admin/reports/gender.php',         'visible' => has_permission('report_gender.view')],
            ['key' => 'report_voter',      'label' => 'Voter Status Report',   'path' => '/modules/admin/reports/voter-status.php',   'visible' => has_permission('report_voter.view')],
            ['key' => 'report_senior',     'label' => 'Senior Citizen Report', 'path' => '/modules/admin/reports/senior-citizen.php', 'visible' => has_permission('report_senior.view')],
            ['key' => 'report_blotter',    'label' => 'Blotter Report',        'path' => '/modules/admin/reports/blotter.php',        'visible' => has_permission('report_blotter.view')],
            ['key' => 'audit_trail',       'label' => 'Audit Trail',           'path' => '/modules/admin/reports/audit-trail.php',    'visible' => in_array($role, [ROLE_ADMIN, ROLE_CHAIRMAN], true)],
        ]],

        ['key' => 'system_users',     'label' => 'System Users',      'path' => '/modules/admin/users/index.php',                  'visible' => $role === ROLE_ADMIN],
        ['key' => 'role_permissions', 'label' => 'Role Permissions',  'path' => '/modules/admin/permissions/index.php',            'visible' => $role === ROLE_ADMIN],
        ['key' => 'backup_restore',   'label' => 'Backup & Restore',  'path' => '/modules/admin/utilities/backup-restore.php',     'visible' => $role === ROLE_ADMIN],
    ];
}

/** A group is visible when any of its children is. */
function admin_nav_group_visible(array $group): bool
{
    foreach ($group['children'] ?? [] as $child) {
        if (!empty($child['visible'])) {
            return true;
        }
    }
    return false;
}

/**
 * Absolute URL of the first LEAF the current session can open — the
 * post-login landing page, and the fallback for anything that used to
 * send staff to the dashboard. Groups are walked into. Every valid
 * staff role has at least one visible leaf; the logout fallback is
 * paranoia.
 */
function admin_landing_url(): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    foreach (admin_nav_items() as $item) {
        if (isset($item['children'])) {
            foreach ($item['children'] as $child) {
                if (!empty($child['visible'])) {
                    return $base . $child['path'];
                }
            }
            continue;
        }
        if (!empty($item['visible'])) {
            return $base . $item['path'];
        }
    }
    return $base . '/modules/admin/login.php?logout=1';
}

/**
 * Emit the admin sidebar. $active is the menu key of the current page
 * (a leaf key, e.g. 'residents' or 'report_population'); the group that
 * owns an active child is rendered expanded.
 */
function render_admin_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    $leaf = function (array $it) use ($base, $active): string {
        $cls = ($it['key'] === $active) ? ' class="active"' : '';
        return '<li><a href="' . esc($base) . $it['path'] . '"' . $cls . '>' . $it['label'] . '</a></li>';
    };

    echo '            <nav class="sidebar">' . "\n";
    echo '                <ul class="sidebar-menu">' . "\n";

    foreach (admin_nav_items() as $item) {
        if (isset($item['children'])) {
            if (!admin_nav_group_visible($item)) {
                continue;
            }
            $childActive = false;
            $childHtml = '';
            foreach ($item['children'] as $child) {
                if (empty($child['visible'])) {
                    continue;
                }
                if ($child['key'] === $active) {
                    $childActive = true;
                }
                $childHtml .= '                            ' . $leaf($child) . "\n";
            }
            $open = $childActive ? ' open' : '';
            echo '                    <li class="nav-group">' . "\n";
            echo '                        <details class="nav-group__details" data-group="' . esc($item['key']) . '"' . $open . '>' . "\n";
            echo '                            <summary class="nav-group__summary">' . $item['label'] . '</summary>' . "\n";
            echo '                            <ul class="nav-group__menu">' . "\n";
            echo $childHtml;
            echo '                            </ul>' . "\n";
            echo '                        </details>' . "\n";
            echo '                    </li>' . "\n";
            continue;
        }

        if (empty($item['visible'])) {
            continue;
        }
        echo '                    ' . $leaf($item) . "\n";
    }

    echo '                </ul>' . "\n";
    echo '            </nav>' . "\n";
}
