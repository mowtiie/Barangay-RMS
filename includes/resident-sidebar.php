<?php
/**
 * The resident portal's sidebar: a flat list of links that reuses the admin sidebar's CSS and JS. A
 * link is hidden when the Administrator switched that e-service off (feature_enabled()); Announcements
 * always stays visible.
 * "My Reservations" and "My Requests" have no entry of their own: they are sections on the booking
 * pages (my-reservations.php and tracker.php only redirect there). My Documents is a tab of
 * document-request/index.php.
 */

require_once __DIR__ . '/permissions.php'; // feature_enabled()
require_once __DIR__ . '/helpers.php';

/**
 * The resident portal's nav, in menu order. Flat, no groups.
 * Each item: ['key'=>, 'label'=>, 'path'=>, 'visible'=>bool]
 */
function resident_nav_items(): array
{
    // Alphabetical by label (2026-09 revision), display/menu order
    // only. resident_landing_url() below deliberately does NOT just
    // take the first visible item here (that would land everyone on
    // Announcements); it has its own fixed priority instead.
    return [
        ['key' => 'announcements',    'label' => 'Announcements',     'path' => '/modules/resident/announcements.php',                 'visible' => true],
        ['key' => 'court_reservation','label' => 'Court Reservation', 'path' => '/modules/resident/court-reservation/index.php',       'visible' => feature_enabled('eservice.court_reservation')],
        ['key' => 'document_request', 'label' => 'Document Request',  'path' => '/modules/resident/document-request/index.php',        'visible' => feature_enabled('eservice.document_request')],
        ['key' => 'profile',          'label' => 'My Profile',        'path' => '/modules/resident/profile/index.php',                 'visible' => true],
        ['key' => 'survey',           'label' => 'Census',            'path' => '/modules/resident/survey/index.php',                  'visible' => feature_enabled('eservice.survey')],
        // 2026-10-09: report the people in your own household (the same survey e-service switch).
        ['key' => 'household',        'label' => 'My Household',      'path' => '/modules/resident/household/index.php',               'visible' => feature_enabled('eservice.survey')],
    ];
}

/**
 * A 20x20 line icon (currentColor stroke) for a resident nav key, or ''
 * for none. Same Feather-style convention as admin-sidebar.php's
 * nav_icon(), document_request/court_reservation/announcements reuse
 * that function's icon paths outright for visual consistency between
 * the two sidebars.
 */
function resident_nav_icon(string $key): string
{
    $paths = match ($key) {
        'document_request'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'survey'             => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'court_reservation'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'announcements'      => '<path d="M3 11v3a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/>',
        'profile'            => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'household'          => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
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
 * Absolute URL of the best "take me into the portal" landing page, the
 * resident-side counterpart to admin_landing_url(). No separate portal
 * hub/dashboard page (same "no dashboard" convention as the staff side,
 * role rules): login.php, the public header's profile dropdown,
 * require_feature()'s bounce, and services.php's legacy redirect all
 * land here directly.
 *
 * My Profile, always (2026-09 revision), entering the portal (logging
 * in, or the public header's Profile link) now always lands there. My
 * Profile is always visible ('visible' => true in resident_nav_items()),
 * so unlike the old priority-list version of this function, there's no
 * "what if it's switched off" fallback to write.
 */
function resident_landing_url(): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    return $base . '/modules/resident/profile/index.php';
}

/**
 * Emit the resident portal sidebar. $active is the current page's menu
 * key (e.g. 'document_request'); '' when the hub itself is active (no
 * item highlighted).
 */
function render_resident_sidebar(string $active = ''): void
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    $unread_announcements = (int) ($GLOBALS['unread_announcements'] ?? 0);

    echo '            <nav class="sidebar" id="portal-sidebar" aria-label="Menu">' . "\n";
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
        $count = ($item['key'] === 'announcements' && $unread_announcements > 0)
            ? '<b class="nav-count" aria-label="' . $unread_announcements . ' new">' . ($unread_announcements > 9 ? '9+' : $unread_announcements) . '</b>'
            : '';
        echo '                    <li><a href="' . esc($base) . $item['path'] . '"' . $cls . ' title="' . esc($item['label']) . '">'
            . resident_nav_icon($item['key']) . '<span>' . $item['label'] . '</span>' . $count . '</a></li>' . "\n";
    }

    echo '                </ul>' . "\n";
    echo '            </nav>' . "\n";
}
