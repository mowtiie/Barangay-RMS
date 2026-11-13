<?php
/**
 * The single source of the staff nav and of admin_landing_url() (where staff land after login: the
 * first item their role can open; the System Administrator always lands on My Profile).
 * A group with only one visible child renders as a plain link.
 * The sidebar only hides links; access control is each page's own require_permission(). A link that
 * shows but 403s means the two have drifted.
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
        ['key' => 'requests_services', 'label' => 'Requests & Services', 'children' => [
            ['key' => 'announcements', 'label' => 'Announcements', 'path' => '/modules/admin/announcements/index.php', 'visible' => has_permission('announcements.view')],
            ['key' => 'court_reservations', 'label' => 'Court Reservations', 'path' => '/modules/admin/court-reservations/index.php', 'visible' => has_permission('court_reservations.view')],
            // Two tabs (includes/docreq-tabs.php): opens the first one the user can use, Walk-in Issuance first.
            ['key' => 'document_requests', 'label' => 'Document Requests', 'path' => docreq_first_tab_url(), 'visible' => has_any_permission(['document_requests.view', 'document_walkin.issue'])],
        ]],

        ['key' => 'census', 'label' => 'Census', 'children' => [
            ['key' => 'survey_review', 'label' => 'Census Review', 'path' => '/modules/admin/survey-review/index.php', 'visible' => has_permission('survey_review.view')],
            ['key' => 'survey_rounds', 'label' => 'Census Rounds', 'path' => '/modules/admin/survey-rounds/index.php', 'visible' => has_permission('survey_rounds.view')],
            ['key' => 'sitio_bhw', 'label' => 'Sitio Health Workers', 'path' => '/modules/admin/sitio-bhw/index.php', 'visible' => has_permission('sitio_bhw.view')],
        ]],

        ['key' => 'records', 'label' => 'Records', 'children' => [
            ['key' => 'blotters', 'label' => 'Blotter Records', 'path' => '/modules/admin/blotters/index.php', 'visible' => has_permission('blotters.view')],
            ['key' => 'dispute_settlements', 'label' => 'Dispute Settlement Records', 'path' => '/modules/admin/dispute-settlements/index.php', 'visible' => has_permission('dispute_settlements.view')],
            ['key' => 'households', 'label' => 'Households', 'path' => '/modules/admin/households/index.php', 'visible' => has_permission('households.view')],
            ['key' => 'officials', 'label' => 'Barangay Employee', 'path' => '/modules/admin/officials/index.php', 'visible' => has_permission('officials.view')],
            ['key' => 'resident_verification', 'label' => 'Resident Verification', 'path' => '/modules/admin/resident-verification/index.php', 'visible' => has_permission('resident_verification.view')],
            ['key' => 'residents', 'label' => 'Residents', 'path' => '/modules/admin/residents/index.php', 'visible' => has_permission('residents.view')],
            ['key' => 'revenue', 'label' => 'Revenue', 'path' => '/modules/admin/revenue/index.php', 'visible' => has_permission('revenue.view')],
        ]],

        ['key' => 'reports', 'label' => 'Reports', 'children' => [
            ['key' => 'audit_trail', 'label' => 'Audit Trail', 'path' => '/modules/admin/reports/audit-trail.php', 'visible' => in_array($role, [ROLE_ADMIN, ROLE_CHAIRMAN], true)],
            ['key' => 'report_blotter', 'label' => 'Blotter', 'path' => '/modules/admin/reports/blotter.php', 'visible' => has_permission('report_blotter.view')],
            ['key' => 'cbmr', 'label' => 'CBMR', 'path' => '/modules/admin/cbmr/index.php', 'visible' => has_permission('cbmr.view')],
            ['key' => 'report_deceased', 'label' => 'Deceased Residents', 'path' => '/modules/admin/reports/deceased.php', 'visible' => has_permission('report_deceased.view')],
            ['key' => 'report_education', 'label' => 'Educational Attainment', 'path' => '/modules/admin/reports/education.php', 'visible' => has_permission('report_education.view')],
            ['key' => 'report_employment', 'label' => 'Employment', 'path' => '/modules/admin/reports/employment.php', 'visible' => has_permission('report_employment.view')],
            ['key' => 'report_gender', 'label' => 'Gender List', 'path' => '/modules/admin/reports/gender.php', 'visible' => has_permission('report_gender.view')],
            ['key' => 'report_household_composition', 'label' => 'Household Composition', 'path' => '/modules/admin/reports/household-composition.php', 'visible' => has_permission('report_household_composition.view')],
            ['key' => 'report_population', 'label' => 'Population', 'path' => '/modules/admin/reports/population.php', 'visible' => has_permission('report_population.view')],
            ['key' => 'report_senior', 'label' => 'Senior Citizen', 'path' => '/modules/admin/reports/senior-citizen.php', 'visible' => has_permission('report_senior.view')],
            ['key' => 'report_vaccination', 'label' => 'Vaccination', 'path' => '/modules/admin/reports/vaccination.php', 'visible' => has_permission('report_vaccination.view')],
            ['key' => 'report_voter', 'label' => 'Voter Status', 'path' => '/modules/admin/reports/voter-status.php', 'visible' => has_permission('report_voter.view')],
        ]],

        ['key' => 'settings', 'label' => 'Settings', 'children' => [
            ['key' => 'barangay_settings', 'label' => 'Barangay Information', 'path' => '/modules/admin/barangay-settings/index.php', 'visible' => has_any_permission(['barangay_settings.edit', 'barangay_settings.signature'])],
            ['key' => 'blotter_reasons', 'label' => 'Blotter Reasons', 'path' => '/modules/admin/blotter-reasons/index.php', 'visible' => has_permission('blotter_reasons.edit')],
            ['key' => 'rejection_reasons', 'label' => 'Rejection Reasons', 'path' => '/modules/admin/rejection-reasons/index.php', 'visible' => has_permission('rejection_reasons.edit')],
            ['key' => 'civil_statuses', 'label' => 'Civil Statuses', 'path' => '/modules/admin/civil-statuses/index.php', 'visible' => has_permission('civil_statuses.edit')],
            ['key' => 'religions', 'label' => 'Religions', 'path' => '/modules/admin/religions/index.php', 'visible' => has_permission('religions.edit')],
            ['key' => 'data_retention', 'label' => 'Data Retention', 'path' => '/modules/admin/data-retention/index.php', 'visible' => has_permission('data_retention.edit')],
            ['key' => 'document_purposes', 'label' => 'Document Purposes', 'path' => '/modules/admin/document-purposes/index.php', 'visible' => has_permission('document_settings.edit')],
            ['key' => 'document_settings', 'label' => 'Fees & Validity', 'path' => '/modules/admin/document-settings/index.php', 'visible' => has_permission('document_settings.fees')],
            ['key' => 'sitios', 'label' => 'Sitios', 'path' => '/modules/admin/sitios/index.php', 'visible' => has_permission('barangay_settings.edit')],
        ]],

        ['key' => 'utilities', 'label' => 'Utilities', 'children' => [
            ['key' => 'backup_restore', 'label' => 'Backup & Restore', 'path' => '/modules/admin/utilities/backup-restore.php', 'visible' => $role === ROLE_ADMIN],
            ['key' => 'role_permissions', 'label' => 'Role Permissions', 'path' => '/modules/admin/permissions/index.php', 'visible' => $role === ROLE_ADMIN],
            ['key' => 'system_users', 'label' => 'Staff Accounts', 'path' => '/modules/admin/users/index.php', 'visible' => $role === ROLE_ADMIN],
        ]],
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
        'dispute_settlements'   => '<path d="M12 3v18"/><path d="M5 7h14"/><path d="M5 7l-3 7a3 3 0 0 0 6 0z"/><path d="M19 7l-3 7a3 3 0 0 0 6 0z"/><path d="M8 21h8"/>',
        'blotters'              => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'document_requests'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'court_reservations'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'announcements'         => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'revenue'              => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'sitio_bhw'            => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'sitios'               =>'<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'blotter_reasons'      => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'rejection_reasons'    => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'civil_statuses'       => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'religions'            => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'document_purposes'    => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
        'document_settings'    => '<path d="M20.59 13.41L13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'data_retention'       => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'barangay_settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'records'             => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'requests_services'   => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'census'              => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'utilities'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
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
 * Absolute URL of the first LEAF the current session can open, the
 * post-login landing page, and the fallback for anything that used to
 * send staff to the dashboard. Groups are walked into. Every valid
 * staff role has at least one visible leaf; the logout fallback is
 * paranoia.
 */
function admin_landing_url(): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    // The System Administrator has no operational "home" under the
    // 2026-09 least-privilege revision (RBAC: Admin is IT-only, see
    // CLAUDE.md's role table), their only nav items are Staff Accounts,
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
    return logout_url('staff');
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
/** One plain sentence per report, keyed by its menu label. Shown as the menu tooltip and under the report's title. */
function report_hints(): array
{
    return [
        'Audit Trail' => 'Who did what and when, for troubleshooting and oversight.',
        'CBMR' => 'The quarterly Community Based Monitoring Report for the whole barangay.',
        'Blotter' => 'Blotter cases by status and date.',
        'Deceased Residents' => 'Residents recorded as deceased, with date and cause.',
        'Educational Attainment' => 'The highest education of residents, for the ALS (Alternative Learning System) list.',
        'Employment' => 'Residents by work status and occupation.',
        'Gender List' => 'Residents by gender, with age and sitio.',
        'Household Composition' => 'Households without a mother or female guardian, by sitio.',
        'Population' => 'Everyone living in the barangay, with filters for age, sitio and more.',
        'Senior Citizen' => 'Residents aged 60 and over.',
        'Vaccination' => 'Residents by vaccination status.',
        'Voter Status' => 'Registered and non-registered voters.',
    ];
}

/** The hint for a report title such as "Population Report", or null. */
function report_hint(string $title): ?string
{
    foreach (report_hints() as $label => $hint) {
        if (str_starts_with($title, $label)) {
            return $hint;
        }
    }
    return null;
}

function render_admin_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    global $pdo;
    $queue = isset($pdo) ? staff_queue_counts($pdo) : [];
    $pending = [
        'resident_verification' => $queue['registrations'] ?? 0,
        'court_reservations'    => $queue['court_refunds'] ?? 0,
        'survey_review'         => $queue['census'] ?? 0,
        'cbmr'                  => $queue['cbmr'] ?? 0,
    ];
    $badge = static function (int $n): string {
        return $n > 0 ? '<b class="nav-count" aria-label="' . $n . ' waiting">' . ($n > 99 ? '99+' : $n) . '</b>' : '';
    };

    $leaf = function (array $it, bool $withIcon = true) use ($base, $active, $pending, $badge): string {
        $cls = ($it['key'] === $active) ? ' class="active" aria-current="page"' : '';
        $icon = $withIcon ? nav_icon($it['key']) : '';
        $hint = report_hints()[$it['label']] ?? null;
        return '<li><a href="' . esc($base) . $it['path'] . '"' . $cls . ' title="' . esc($it['label'] . ($hint ? ': ' . $hint : '')) . '">'
            . $icon . '<span>' . $it['label'] . '</span>' . $badge($pending[$it['key']] ?? 0) . '</a></li>';
    };

    echo '            <nav class="sidebar sidebar--staff" aria-label="Main menu">' . "\n";
    echo "                <script>(function(){try{if(localStorage.getItem('sidebar:collapsed')==='1'||matchMedia('(min-width:768px) and (max-width:1023.98px)').matches){document.currentScript.parentElement.classList.add('sidebar-collapsed');}}catch(e){}})();</script>\n";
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
            // worth an extra click to open, show that child directly
            // (see the AUTO-FLATTEN note on admin_nav_items()).
            if (count($visibleChildren) === 1) {
                echo '                    ' . $leaf($visibleChildren[0]) . "\n";
                continue;
            }

            $childActive = false;
            $childHtml = '';
            $groupPending = 0;
            foreach ($visibleChildren as $child) {
                $groupPending += $pending[$child['key']] ?? 0;
                if ($child['key'] === $active) {
                    $childActive = true;
                }
                $childHtml .= '                            ' . $leaf($child, false) . "\n";
            }
            $open = $childActive ? ' open' : '';
            echo '                    <li class="nav-group">' . "\n";
            echo '                        <details class="nav-group__details" data-group="' . esc($item['key']) . '"' . $open . '>' . "\n";
            echo '                            <summary class="nav-group__summary" title="' . esc($item['label']) . '">' . nav_icon($item['key']) . '<span>' . $item['label'] . '</span>' . $badge($groupPending) . '</summary>' . "\n";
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
    echo '                <div class="sidebar-footer">'
        . '<button type="button" class="sidebar-toggle sidebar-toggle--footer" aria-label="Collapse sidebar" title="Collapse sidebar">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>'
        . '<span class="sidebar-toggle__label">Collapse menu</span>'
        . '</button></div>' . "\n";
    echo '            </nav>' . "\n";
}
