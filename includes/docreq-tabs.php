<?php
/**
 * Draws the Document Requests tab bar: Walk-in Issuance (walkin.php, document_walkin.issue, the
 * default) and Issued Documents (index.php, document_requests.view). Each tab is its own page with its
 * own permission check; a tab the user cannot open is left out.
 * Loaded by includes/admin-sidebar.php (docreq_first_tab_url()).
 */

/** @return array<string, array{label: string, path: string, permission: string}> */
function docreq_tabs(): array
{
    return [
        'walkin'   => ['label' => 'Walk-in Issuance', 'path' => '/modules/admin/document-requests/walkin.php', 'permission' => 'document_walkin.issue'],
        'requests' => ['label' => 'Issued Documents', 'path' => '/modules/admin/document-requests/index.php',  'permission' => 'document_requests.view'],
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
