<?php
/**
 * =====================================================================
 * DOCUMENT REQUESTS TAB BAR  includes/docreq-tabs.php
 * =====================================================================
 * 2026-10 document request revision (docs/DOCREQ_REVISION_PLAN.md §5.1).
 * One sidebar item, Document Requests, opens two tabs:
 *   Walk-in Issuance  walkin.php  (document_walkin.issue)   default
 *   Requests          index.php   (document_requests.view)
 * Each tab is its own page with its own URL and its own permission
 * check; this only draws the bar. A tab the user can't open is left out
 * (and with one tab left the bar isn't drawn at all). "Requests" becomes
 * "Issued Documents" when that list is reworked in Phase 4.
 *
 * Loaded by includes/admin-sidebar.php (the sidebar link needs
 * docreq_first_tab_url()), so every admin page has it.
 * =====================================================================
 */

/** @return array<string, array{label: string, path: string, permission: string}> */
function docreq_tabs(): array
{
    return [
        'walkin'   => ['label' => 'Walk-in Issuance', 'path' => '/modules/admin/document-requests/walkin.php', 'permission' => 'document_walkin.issue'],
        'requests' => ['label' => 'Requests',         'path' => '/modules/admin/document-requests/index.php',  'permission' => 'document_requests.view'],
    ];
}

/** URL of the first tab the current user can open (what the sidebar links to). */
function docreq_first_tab_url(): string
{
    foreach (docreq_tabs() as $tab) {
        if (has_permission($tab['permission'])) {
            return $tab['path'];
        }
    }
    return docreq_tabs()['requests']['path'];
}

function render_docreq_tabs(string $active): void
{
    $tabs = array_filter(docreq_tabs(), fn (array $t): bool => has_permission($t['permission']));
    if (count($tabs) < 2) {
        return;
    }
    echo '<nav class="page-tabs" aria-label="Document Requests">';
    foreach ($tabs as $key => $tab) {
        $current = $key === $active;
        echo '<a href="' . esc(BASE_URL . $tab['path']) . '" class="page-tab' . ($current ? ' is-active' : '') . '"'
            . ($current ? ' aria-current="page"' : '') . '>' . esc($tab['label']) . '</a>';
    }
    echo '</nav>';
}
