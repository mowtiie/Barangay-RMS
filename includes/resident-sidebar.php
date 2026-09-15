<?php
/**
 * =====================================================================
 * RESIDENT PORTAL SIDEBAR — includes/resident-sidebar.php
 * =====================================================================
 * The resident-side counterpart to includes/admin-sidebar.php — same
 * CSS (.sidebar / .nav-group__* / .sidebar-collapsed, assets/css/
 * layout.css + components.css) and the same assets/js/ui.js behaviour
 * (initSidebarCollapse(), collapse-state persistence), reused as-is so
 * the login-gated resident portal (modules/resident/portal/) doesn't
 * need its own layout system. See modules/resident/portal/partials/
 * header.php for where this is rendered.
 *
 * Deliberately flatter than the admin sidebar: one resident role, no
 * permission matrix, so no groups/divider/collapse-by-role logic — just
 * a fixed list of links, each optionally hidden when the Administrator
 * has switched that e-service off (module 2.8.4, feature_enabled()).
 * "Track Request" / "Announcements" stay visible even when the matching
 * e-service is off — a resident can always see what they already filed
 * (same reasoning as require_feature()'s doc comment in
 * includes/role-guard.php).
 *
 * "My Reservations" has no sidebar entry of its own, and no separate
 * page either — court-reservation/index.php shows the resident's own
 * reservation list in a section (#my-reservations) below the booking
 * calendar on the same page; the toolbar's "My Reservations" button is
 * a same-page anchor scroll, not a navigation. my-reservations.php is
 * now just a redirect there, kept for old links/bookmarks. Unlike Track
 * Request, which stays its own top-level item and its own page.
 * =====================================================================
 */

require_once __DIR__ . '/permissions.php'; // feature_enabled()
require_once __DIR__ . '/helpers.php';

/**
 * The resident portal's nav, in menu order. Flat — no groups.
 * Each item: ['key'=>, 'label'=>, 'path'=>, 'visible'=>bool]
 */
function resident_nav_items(): array
{
    // Alphabetical by label (2026-09 revision) — display/menu order
    // only. resident_landing_url() below deliberately does NOT just
    // take the first visible item here (that would land everyone on
    // Announcements); it has its own fixed priority instead.
    return [
        ['key' => 'announcements',    'label' => 'Announcements',     'path' => '/modules/resident/announcements.php',                 'visible' => true],
        ['key' => 'court_reservation','label' => 'Court Reservation', 'path' => '/modules/resident/court-reservation/index.php',       'visible' => feature_enabled('eservice.court_reservation')],
        ['key' => 'document_request', 'label' => 'Document Request',  'path' => '/modules/resident/document-request/index.php',        'visible' => feature_enabled('eservice.document_request')],
        ['key' => 'profile',          'label' => 'My Profile',        'path' => '/modules/resident/profile/index.php',                 'visible' => true],
        ['key' => 'survey',           'label' => 'Survey',            'path' => '/modules/resident/survey/index.php',                  'visible' => feature_enabled('eservice.survey')],
        ['key' => 'track_request',    'label' => 'Track Request',     'path' => '/modules/resident/document-request/tracker.php',      'visible' => true],
    ];
}

/**
 * A 20x20 line icon (currentColor stroke) for a resident nav key, or ''
 * for none. Same Feather-style convention as admin-sidebar.php's
 * nav_icon() — document_request/court_reservation/announcements reuse
 * that function's icon paths outright for visual consistency between
 * the two sidebars.
 */
function resident_nav_icon(string $key): string
{
    $paths = match ($key) {
        'document_request'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'track_request'      => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'survey'             => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'court_reservation'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'announcements'      => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'profile'            => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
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
 * Absolute URL of the best "take me into the portal" landing page — the
 * resident-side counterpart to admin_landing_url(). No separate portal
 * hub/dashboard page (same "no dashboard" convention as the staff side,
 * CLAUDE.md): login.php, the public header's profile icon, the public
 * Home page's "Go to your Portal" card, require_feature()'s bounce, and
 * services.php's legacy redirect all land here directly.
 *
 * Deliberately NOT "the first visible item in resident_nav_items()" —
 * that list is sorted alphabetically for the sidebar's display order
 * (2026-09 revision), which would otherwise make this function land
 * everyone on Announcements (alphabetically first, and always visible)
 * instead of an actual e-service. This keeps its own fixed priority,
 * skipping Announcements/My Profile unless every real service happens
 * to be switched off — matching the pre-alphabetization behavior.
 */
function resident_landing_url(): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    $items = array_column(resident_nav_items(), null, 'key');

    $landing_priority = [
        'document_request', 'survey', 'court_reservation', 'track_request',
        'announcements', 'profile',
    ];
    foreach ($landing_priority as $key) {
        if (!empty($items[$key]['visible'])) {
            return $base . $items[$key]['path'];
        }
    }
    return $base . '/modules/resident/index.php';
}

/**
 * Emit the resident portal sidebar. $active is the current page's menu
 * key (e.g. 'document_request'); '' when the hub itself is active (no
 * item highlighted).
 */
function render_resident_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';

    echo '            <nav class="sidebar">' . "\n";
    echo "                <script>(function(){try{if(localStorage.getItem('sidebar:collapsed')!=='0'){document.currentScript.parentElement.classList.add('sidebar-collapsed');}}catch(e){}})();</script>\n";
    echo '                <button type="button" class="sidebar-toggle" aria-label="Collapse sidebar" title="Collapse sidebar">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>'
        . '</button>' . "\n";
    echo '                <ul class="sidebar-menu">' . "\n";

    foreach (resident_nav_items() as $item) {
        if (empty($item['visible'])) {
            continue;
        }
        $cls = ($item['key'] === $active) ? ' class="active"' : '';
        echo '                    <li><a href="' . esc($base) . $item['path'] . '"' . $cls . ' title="' . esc($item['label']) . '">'
            . resident_nav_icon($item['key']) . '<span>' . $item['label'] . '</span></a></li>' . "\n";
    }

    echo '                </ul>' . "\n";
    echo '            </nav>' . "\n";
}
