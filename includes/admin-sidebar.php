<?php
/**
 * =====================================================================
 * ADMIN SIDEBAR  includes/admin-sidebar.php
 * =====================================================================
 * The ONE source of the Record Management System's left-hand nav, and
 * the "where does a staff member land after login" logic.
 *
 * Every admin page calls  render_admin_sidebar('<key>')  where the
 * current page's item should be highlighted, in place of the
 * copy-pasted `<nav class="sidebar">` block that used to live in ~40
 * files (Phase C of module 2.8.4).
 *
 * NAV SHAPE: a flat list mixing groups and flat leaf items, ordered
 * alphabetically by label (case-insensitive). Groups are collapsible
 * <details>/<summary> blocks (E-Services, Records, Reports, Settings);
 * flat leaves include three Admin-only items (Backup & Restore, Role
 * Permissions, System Users) interspersed in alphabetical order (2026-09
 * sidebar reorganization). A group has no page of its own; clicking its
 * summary just expands/collapses it (state persists via localStorage 
 * see initNavGroups() in assets/js/ui.js). It auto-expands when one of
 * its children is the active page.
 *
 * AUTO-FLATTEN: render_admin_sidebar() shows a group as a single plain
 * link (no dropdown) when only one of its children is visible for the
 * current role  e.g. a BHW, whose only permission is Survey Review,
 * sees a flat "Survey Review" link rather than a one-item "E-Services"
 * dropdown they'd have to open every time.
 *
 * There is no "Dashboard" (removed 2026-09)  after login, and anywhere
 * else that used to point at the dashboard, staff go to
 * admin_landing_url(): the FIRST leaf their role can open, EXCEPT the
 * System Administrator, who always lands on My Profile (see that
 * function's own comment  Admin has no operational nav item that reads
 * as a "home").
 *
 * Visibility mirrors the require_role()/require_permission() guards on
 * the pages themselves  the sidebar only ever HIDES a link, it is
 * never the access control. If a link shows but the page 403s, the two
 * lists have drifted  fix them here and on the page.
 * =====================================================================
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/docreq-tabs.php';   // docreq_first_tab_url(): where Document Requests opens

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
        ['key' => 'backup_restore',   'label' => 'Backup & Restore', 'path' => '/modules/admin/utilities/backup-restore.php', 'visible' => $role === ROLE_ADMIN],

        ['key' => 'eservices', 'label' => 'E-Services', 'children' => [
            ['key' => 'announcements',      'label' => 'Announcements',      'path' => '/modules/admin/announcements/index.php',      'visible' => has_permission('announcements.view')],
            ['key' => 'court_reservations', 'label' => 'Court Reservations', 'path' => '/modules/admin/court-reservations/index.php', 'visible' => has_permission('court_reservations.view')],
            // Two tabs (includes/docreq-tabs.php): opens the first one the
            // user can use, Walk-in Issuance before the request list.
            ['key' => 'document_requests',  'label' => 'Document Requests',  'path' => docreq_first_tab_url(),  'visible' => has_any_permission(['document_requests.view', 'document_walkin.issue'])],
            ['key' => 'survey_review',      'label' => 'Survey Review',      'path' => '/modules/admin/survey-review/index.php',      'visible' => has_permission('survey_review.view')],
            ['key' => 'survey_rounds',      'label' => 'Survey Rounds',      'path' => '/modules/admin/survey-rounds/index.php',      'visible' => has_permission('survey_rounds.view')],
        ]],

        ['key' => 'records', 'label' => 'Records', 'children' => [
            ['key' => 'blotters',              'label' => 'Blotter',               'path' => '/modules/admin/blotters/index.php',              'visible' => has_permission('blotters.view')],
            ['key' => 'households',            'label' => 'Household',             'path' => '/modules/admin/households/index.php',            'visible' => has_permission('households.view')],
            ['key' => 'officials',             'label' => 'Officials & Staff',     'path' => '/modules/admin/officials/index.php',             'visible' => has_permission('officials.view')],
            ['key' => 'residents',             'label' => 'Resident',              'path' => '/modules/admin/residents/index.php',             'visible' => has_permission('residents.view')],
            ['key' => 'resident_verification', 'label' => 'Resident Verification', 'path' => '/modules/admin/resident-verification/index.php', 'visible' => has_permission('resident_verification.view')],
            ['key' => 'revenue',               'label' => 'Revenue',               'path' => '/modules/admin/revenue/index.php',               'visible' => has_permission('revenue.view')],
        ]],

        ['key' => 'reports', 'label' => 'Reports', 'children' => [
            ['key' => 'audit_trail',       'label' => 'Audit Trail',        'path' => '/modules/admin/reports/audit-trail.php',    'visible' => in_array($role, [ROLE_ADMIN, ROLE_CHAIRMAN], true)],
            ['key' => 'cbmr',              'label' => 'CBMR (Quarterly)',   'path' => '/modules/admin/cbmr/index.php',             'visible' => has_permission('cbmr.view')],
            ['key' => 'report_blotter',    'label' => 'Blotter',           'path' => '/modules/admin/reports/blotter.php',        'visible' => has_permission('report_blotter.view')],
            ['key' => 'report_deceased',   'label' => 'Deceased Residents', 'path' => '/modules/admin/reports/deceased.php',       'visible' => has_permission('report_deceased.view')],
            ['key' => 'report_education',  'label' => 'Educational Attainment', 'path' => '/modules/admin/reports/education.php', 'visible' => has_permission('report_education.view')],
            ['key' => 'report_employment', 'label' => 'Employment',        'path' => '/modules/admin/reports/employment.php',     'visible' => has_permission('report_employment.view')],
            ['key' => 'report_gender',     'label' => 'Gender List',        'path' => '/modules/admin/reports/gender.php',         'visible' => has_permission('report_gender.view')],
            ['key' => 'report_household_composition', 'label' => 'Household Composition', 'path' => '/modules/admin/reports/household-composition.php', 'visible' => has_permission('report_household_composition.view')],
            ['key' => 'report_population', 'label' => 'Population',        'path' => '/modules/admin/reports/population.php',     'visible' => has_permission('report_population.view')],
            ['key' => 'report_senior',     'label' => 'Senior Citizen',     'path' => '/modules/admin/reports/senior-citizen.php', 'visible' => has_permission('report_senior.view')],
            ['key' => 'report_vaccination','label' => 'Vaccination',        'path' => '/modules/admin/reports/vaccination.php',    'visible' => has_permission('report_vaccination.view')],
            ['key' => 'report_voter',      'label' => 'Voter Status',       'path' => '/modules/admin/reports/voter-status.php',   'visible' => has_permission('report_voter.view')],
        ]],

        ['key' => 'role_permissions', 'label' => 'Role Permissions', 'path' => '/modules/admin/permissions/index.php', 'visible' => $role === ROLE_ADMIN],

        ['key' => 'settings', 'label' => 'Settings', 'children' => [
            ['key' => 'barangay_settings', 'label' => 'Barangay',      'path' => '/modules/admin/barangay-settings/index.php', 'visible' => has_any_permission(['barangay_settings.edit', 'barangay_settings.signature'])],
            ['key' => 'document_purposes', 'label' => 'Document Purposes', 'path' => '/modules/admin/document-purposes/index.php', 'visible' => has_permission('document_settings.edit')],
            ['key' => 'document_settings', 'label' => 'Fees & Validity', 'path' => '/modules/admin/document-settings/index.php', 'visible' => has_permission('document_settings.edit')],
            ['key' => 'data_retention',    'label' => 'Data Retention', 'path' => '/modules/admin/data-retention/index.php',  'visible' => has_permission('data_retention.edit')],
        ]],

        ['key' => 'system_users', 'label' => 'System Users', 'path' => '/modules/admin/users/index.php', 'visible' => $role === ROLE_ADMIN],
    ];
}

/**
 * A 20x20 line icon (currentColor stroke) for a nav key, or '' for none.
 * Feather-style paths, viewBox 0 0 24 24.
 */
function nav_icon(string $key): string
{
    $paths = match ($key) {
        'residents'             => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'resident_verification' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/>',
        'survey_review'         => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'officials'             => '<circle cx="12" cy="8" r="6"/><path d="M15.5 12.5L18 22l-6-3-6 3 2.5-9.5"/>',
        'households'            => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'blotters'              => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'document_requests'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'court_reservations'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'announcements'         => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'revenue'              => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'document_purposes'    => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'document_settings'    => '<path d="M20.59 13.41L13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'data_retention'       => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'barangay_settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'records'             => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'eservices'           => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'reports'             => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'settings'            => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'system_users'       => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'role_permissions'   => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'backup_restore'     => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'audit_trail'        => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        default              => '',
    };

    if ($paths === '') {
        return '';
    }
    return '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $paths . '</svg>';
}

/**
 * Absolute URL of the first LEAF the current session can open  the
 * post-login landing page, and the fallback for anything that used to
 * send staff to the dashboard. Groups are walked into. Every valid
 * staff role has at least one visible leaf; the logout fallback is
 * paranoia.
 */
function admin_landing_url(): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    // The System Administrator has no operational "home" under the
    // 2026-09 least-privilege revision (RBAC: Admin is IT-only  see
    // CLAUDE.md's role table)  their only nav items are System Users,
    // Backup & Restore, and the shared Audit Trail, none of which reads
    // as a natural landing page. Walking the nav below would otherwise
    // land them on Backup & Restore (alphabetically first); send them to
    // their own profile instead, same as every other role can reach via
    // the navbar identity link (modules/admin/profile/index.php).
    if (($_SESSION['user_access'] ?? '') === ROLE_ADMIN) {
        return $base . '/modules/admin/profile/index.php';
    }

    foreach (admin_nav_items() as $item) {
        if (isset($item['children'])) {
            foreach ($item['children'] as $child) {
                if (!empty($child['visible'])) {
                    return $base . $child['path'];
                }
            }
            continue;
        }
        if (!empty($item['path']) && !empty($item['visible'])) {
            return $base . $item['path'];
        }
    }
    return $base . '/modules/admin/login.php?logout=1';
}

/**
 * Emit the admin sidebar. $active is the menu key of the current page
 * (a leaf key, e.g. 'residents' or 'report_population'); the group that
 * owns an active child is rendered expanded.
 *
 * Also renders the desktop collapse toggle (a slim icon-only rail 
 * assets/css/layout.css's .sidebar-collapsed, wired up by
 * initSidebarCollapse() in assets/js/ui.js). The inline <script> right
 * after <nav> applies the saved collapsed state synchronously, before
 * the rest of the sidebar paints, the same way theme_boot() avoids a
 * flash of the wrong theme.
 */
function render_admin_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    $leaf = function (array $it, bool $withIcon = true) use ($base, $active): string {
        $cls = ($it['key'] === $active) ? ' class="active"' : '';
        $icon = $withIcon ? nav_icon($it['key']) : '';
        return '<li><a href="' . esc($base) . $it['path'] . '"' . $cls . ' title="' . esc($it['label']) . '">'
            . $icon . '<span>' . $it['label'] . '</span></a></li>';
    };

    echo '            <nav class="sidebar">' . "\n";
    echo "                <script>(function(){try{if(localStorage.getItem('sidebar:collapsed')!=='0'){document.currentScript.parentElement.classList.add('sidebar-collapsed');}}catch(e){}})();</script>\n";
    echo '                <button type="button" class="sidebar-toggle" aria-label="Collapse sidebar" title="Collapse sidebar">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>'
        . '</button>' . "\n";
    echo '                <ul class="sidebar-menu">' . "\n";

    foreach (admin_nav_items() as $item) {
        if (!empty($item['divider'])) {
            if (!empty($item['visible'])) {
                echo '                    <li class="nav-divider" aria-hidden="true"></li>' . "\n";
            }
            continue;
        }

        if (isset($item['children'])) {
            $visibleChildren = array_values(array_filter($item['children'], fn ($c) => !empty($c['visible'])));
            if (!$visibleChildren) {
                continue;
            }

            // Auto-flatten: a group with only one visible child isn't
            // worth an extra click to open  show that child directly
            // (see the AUTO-FLATTEN note on admin_nav_items()).
            if (count($visibleChildren) === 1) {
                echo '                    ' . $leaf($visibleChildren[0]) . "\n";
                continue;
            }

            $childActive = false;
            $childHtml = '';
            foreach ($visibleChildren as $child) {
                if ($child['key'] === $active) {
                    $childActive = true;
                }
                $childHtml .= '                            ' . $leaf($child, false) . "\n";
            }
            $open = $childActive ? ' open' : '';
            echo '                    <li class="nav-group">' . "\n";
            echo '                        <details class="nav-group__details" data-group="' . esc($item['key']) . '"' . $open . '>' . "\n";
            echo '                            <summary class="nav-group__summary" title="' . esc($item['label']) . '">' . nav_icon($item['key']) . '<span>' . $item['label'] . '</span></summary>' . "\n";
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
