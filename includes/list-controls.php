<?php
/**
 * =====================================================================
 * ADMIN LIST CONTROLS — includes/list-controls.php
 * =====================================================================
 * Every admin list page (Resident Records, Households, Blotters, the
 * e-service queues, …) used to drop an Edit / Archive / View button into
 * every single table row. They now share ONE pattern instead:
 *
 *   - a checkbox in the first column of each row, plus a "select all on
 *     this page" checkbox in the header  (render_select_th / _td)
 *   - a toolbar ABOVE the table whose buttons light up by how many rows
 *     are ticked:
 *         0 selected  → only "+ Add" is active
 *         1 selected  → single-row actions (Edit, View, Review…) active
 *         2+ selected → only bulk actions (Archive / Remove) active
 *   - a bulk action opens a confirmation modal before it posts
 *
 * The behaviour is initTableSelection() in assets/js/ui.js — this file
 * only renders the markup it keys off (the data-* attributes).
 *
 * render_list_toolbar() emits: the toolbar, one hidden <form> per bulk
 * action (JS injects an <input name="ids[]"> per selected row and
 * submits it), and — once — the confirm modal.
 * =====================================================================
 */

/**
 * The header cell for the checkbox column. Goes first in the <thead> row.
 */
function render_select_th(): string
{
    return '<th class="select-col"><input type="checkbox" class="row-select-all"'
        . ' aria-label="Select every row on this page"></th>';
}

/**
 * A row's checkbox cell. Goes first in each <tbody> <tr>. $id is what a
 * single-action href's {id} token is filled with, and what a bulk
 * endpoint receives in ids[] — usually the numeric primary key, but any
 * string works (Backup & Restore keys its rows by file name).
 *
 * Pass $selectable = false to render an empty cell instead of a checkbox
 * (e.g. System Users renders no checkbox on your own account — you can't
 * archive yourself; Backup & Restore renders none for a missing file).
 */
function render_select_td(int|string $id, bool $selectable = true): string
{
    if (!$selectable) {
        return '<td class="select-col"></td>';
    }
    return '<td class="select-col"><input type="checkbox" class="row-select" value="' . esc((string) $id) . '"'
        . ' aria-label="Select this row"></td>';
}

/**
 * Render the above-table action toolbar.
 *
 * @param array $cfg {
 *   'add'    => ['label' => string, 'href' => string] | null
 *               An always-enabled primary button (usually "+ Add …").
 *   'single' => list<array{
 *                   label: string, href: string, class?: string
 *               }>
 *               Buttons enabled only when EXACTLY ONE row is selected.
 *               `href` may contain the literal token {id}; it's replaced
 *               client-side with the selected row's value, then the
 *               browser navigates there.
 *   'bulk'   => list<array{
 *                   label: string, form_action: string, noun: string,
 *                   noun_plural?: string, verb?: string, class?: string
 *               }>
 *               Buttons enabled when ONE OR MORE rows are selected. Open
 *               a confirm modal, then POST `form_action` with an ids[]
 *               field per selected row. `verb` (default "Archive") and
 *               `noun` build the modal copy, e.g. "Archive 3 residents?".
 * }
 */
function render_list_toolbar(array $cfg): void
{
    $add    = $cfg['add'] ?? null;
    $single = $cfg['single'] ?? [];
    $bulk   = $cfg['bulk'] ?? [];
    ?>
    <div class="selection-toolbar" data-selection-toolbar>
        <span class="selection-count" data-selection-count>No rows selected</span>
        <div class="selection-toolbar__actions">
            <?php if ($add): ?>
                <a href="<?= esc($add['href']) ?>" class="btn btn-primary"><?= esc($add['label']) ?></a>
            <?php endif; ?>

            <?php foreach ($single as $a): ?>
                <button type="button"
                        class="btn <?= esc($a['class'] ?? 'btn-secondary') ?>"
                        data-sel-action
                        data-sel-mode="single"
                        data-sel-href="<?= esc($a['href']) ?>"
                        disabled><?= esc($a['label']) ?></button>
            <?php endforeach; ?>

            <?php foreach ($bulk as $i => $a): ?>
                <button type="button"
                        class="btn <?= esc($a['class'] ?? 'btn-danger') ?>"
                        data-sel-action
                        data-sel-mode="bulk"
                        data-sel-form="bulk-form-<?= (int) $i ?>"
                        data-sel-verb="<?= esc($a['verb'] ?? 'Archive') ?>"
                        data-sel-noun="<?= esc($a['noun']) ?>"
                        data-sel-noun-plural="<?= esc($a['noun_plural'] ?? ($a['noun'] . 's')) ?>"
                        disabled><?= esc($a['label']) ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <?php foreach ($bulk as $i => $a): ?>
        <form id="bulk-form-<?= (int) $i ?>" method="post" action="<?= esc($a['form_action']) ?>" hidden>
            <?= csrf_input() ?>
        </form>
    <?php endforeach; ?>

    <?php if ($bulk): ?>
        <div class="modal-overlay" data-selection-modal hidden>
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="selection-modal-title">
                <h2 class="modal-title" id="selection-modal-title" data-selection-modal-title>Confirm</h2>
                <p class="modal-body" data-selection-modal-body></p>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-selection-modal-cancel>Cancel</button>
                    <button type="button" class="btn btn-danger" data-selection-modal-confirm>Confirm</button>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php
}

/**
 * Turn a filter option's value into a plain-ASCII id fragment (radio
 * button ids can't contain spaces/punctuation — "Moved Out" -> "moved-out",
 * "" -> "blank"). Only used to build DOM ids, never echoed as content.
 */
function filter_pill_slug(string $value): string
{
    $slug = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $value) ?? ''), '-');
    return $slug !== '' ? $slug : 'blank';
}

/**
 * Render a list-page search + filter toolbar ("Approach B").
 *
 * A full-width search box, a "Filters" button that toggles a dropdown
 * panel, and a row of removable chips naming whatever currently narrows
 * the list ("Showing  Search: "cruz"  ·  Status: Settled  ·  Clear all").
 *
 * It is ONE `<form method="get">`. The search box submits with its Search
 * button or Enter; the panel's "Apply filters" button submits too. Each
 * filter is a row of pill-style radio buttons (not a <select> — picking
 * one only takes effect on submit, same as before, it just doesn't hide
 * the options behind a click first). The panel ships EXPANDED so it works
 * with JavaScript off; initFilterPanel() in assets/js/ui.js collapses it
 * and wires the toggle once JS runs.
 *
 * @param array $cfg {
 *   'base'    => string  page URL for chip "remove" links / Clear all
 *                        (default 'index.php').
 *   'search'  => ['value' => string, 'placeholder' => string,
 *                 'label'? => string]
 *                Omit entirely for a filter-only page (no search box, and
 *                the standalone Search button is dropped — Apply submits).
 *   'filters' => list<array{
 *                   name: string,                 // the ?query param
 *                   chip: string,                 // chip + <label> prefix, e.g. "Status"
 *                   value: string,                // current value ($_GET)
 *                   default: string,              // value that is NOT a chip / count
 *                   options: array<string,string> // submitted value => shown text
 *                }>
 * }
 */
function render_filter_bar(array $cfg): void
{
    $base    = $cfg['base'] ?? 'index.php';
    $search  = $cfg['search'] ?? null;
    $filters = $cfg['filters'] ?? [];
    $q       = $search['value'] ?? '';

    // Non-default filters drive the count badge and the chips.
    $active = array_values(array_filter(
        $filters,
        static fn ($f) => (string) $f['value'] !== (string) $f['default']
    ));

    // Current querystring, then a "remove just this one" variant per chip.
    $current = [];
    if ($q !== '') {
        $current['q'] = $q;
    }
    foreach ($active as $f) {
        $current[$f['name']] = $f['value'];
    }
    $url = static function (array $params) use ($base): string {
        $params = array_filter($params, static fn ($v) => $v !== '' && $v !== null);
        return $params === [] ? $base : $base . '?' . http_build_query($params);
    };

    $chips = [];
    if ($q !== '') {
        $rm = $current;
        unset($rm['q']);
        $chips[] = ['label' => 'Search: “' . $q . '”', 'url' => $url($rm)];
    }
    foreach ($active as $f) {
        $rm = $current;
        unset($rm[$f['name']]);
        $shown = $f['options'][$f['value']] ?? $f['value'];
        $chips[] = ['label' => $f['chip'] . ': ' . $shown, 'url' => $url($rm)];
    }
    $count = count($active);
    ?>
    <div class="toolbar">
        <form method="get" action="<?= esc($base) ?>" class="filterbar" data-filterbar>
            <?php /* Keep the active column sort when a search / filter is applied. */ ?>
            <?php if (isset($_GET['sort'], $_GET['dir']) && is_scalar($_GET['sort']) && is_scalar($_GET['dir'])): ?>
                <input type="hidden" name="sort" value="<?= esc((string) $_GET['sort']) ?>">
                <input type="hidden" name="dir" value="<?= esc((string) $_GET['dir']) ?>">
            <?php endif; ?>
            <div class="filterbar__main">
                <?php if ($search !== null): ?>
                    <div class="filterbar__search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"></circle><path d="m21 21-4.3-4.3"></path>
                        </svg>
                        <input type="text" name="q" value="<?= esc($q) ?>"
                               placeholder="<?= esc($search['placeholder'] ?? 'Search…') ?>"
                               aria-label="<?= esc($search['label'] ?? ($search['placeholder'] ?? 'Search')) ?>">
                    </div>
                <?php endif; ?>

                <?php if ($filters): ?>
                    <button type="button" class="btn btn-secondary filterbar__toggle"
                            data-filter-toggle aria-expanded="true" aria-controls="filterPanel">
                        Filters
                        <span class="filterbar__count" data-filter-count <?= $count ? '' : 'hidden' ?>><?= (int) $count ?></span>
                        <svg class="chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                    </button>
                <?php endif; ?>

                <?php if ($search !== null): ?>
                    <button type="submit" class="btn btn-secondary">Search</button>
                <?php endif; ?>
            </div>

            <?php if ($filters): ?>
                <div class="filterbar__panel" id="filterPanel" data-filter-panel>
                    <?php foreach ($filters as $f): ?>
                        <div class="form-group filter-pills-group">
                            <span class="filter-pills-group__label" id="filter-<?= esc($f['name']) ?>-label"><?= esc($f['chip']) ?></span>
                            <div class="filter-pills" role="radiogroup" aria-labelledby="filter-<?= esc($f['name']) ?>-label">
                                <?php foreach ($f['options'] as $val => $text): ?>
                                    <?php $optId = 'filter-' . esc($f['name']) . '-' . esc(filter_pill_slug((string) $val)); ?>
                                    <input type="radio" class="filter-pill-input" id="<?= $optId ?>"
                                           name="<?= esc($f['name']) ?>" value="<?= esc((string) $val) ?>"
                                           <?= (string) $f['value'] === (string) $val ? 'checked' : '' ?>>
                                    <label for="<?= $optId ?>" class="filter-pill"><?= esc($text) ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="filterbar__panel-actions">
                        <button type="submit" class="btn btn-primary">Apply filters</button>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($chips): ?>
                <div class="filterbar__chips">
                    <span class="filterbar__chips-label">Showing</span>
                    <?php foreach ($chips as $chip): ?>
                        <span class="chip"><?= esc($chip['label']) ?><a class="chip__x" href="<?= esc($chip['url']) ?>" aria-label="Remove this filter">&times;</a></span>
                    <?php endforeach; ?>
                    <a class="filterbar__clear" href="<?= esc($base) ?>">Clear all</a>
                </div>
            <?php endif; ?>
        </form>
    </div>
    <?php
}

/**
 * =====================================================================
 * COLUMN SORTING
 * =====================================================================
 * The admin list pages are server-paginated (LIMIT/OFFSET), so sorting
 * has to happen in SQL — a client-side JS sort would only reorder the
 * rows on the page you're looking at. These two helpers do it with plain
 * links (no JS): resolve_sort() turns ?sort/?dir into a safe ORDER BY
 * against a per-page whitelist, and sort_th() renders a clickable header
 * that re-requests the page with the toggled direction.
 */

/**
 * Resolve ?sort / ?dir against a whitelist and return a ready ORDER BY.
 *
 * @param array<string,string|string[]> $columns  sort key => column
 *        expression(s). 'name' => ['lastname', 'firstname'] applies the
 *        chosen direction to each in turn; a bare string is one column.
 *        Every expression is our own text (never user input) but is
 *        still identifier-checked belt-and-braces.
 * @param string      $default_key  key used when ?sort is absent/unknown
 * @param string      $default_dir  'asc' | 'desc' (used when ?dir is junk)
 * @param string|null $tiebreak     column appended so equal values keep a
 *        stable order across pages; pass the qualified name ('u.id',
 *        'cr.id', …) when the query JOINs another table that also has
 *        `id`, or null to skip.
 * @return array{key:string, dir:string, sql:string}
 */
function resolve_sort(array $columns, string $default_key, string $default_dir = 'asc', ?string $tiebreak = 'id'): array
{
    $ident = '/^[a-z_][a-z0-9_.]*$/i';

    $key = (string) ($_GET['sort'] ?? '');
    if (!array_key_exists($key, $columns)) {
        $key = $default_key;
    }

    $dir = strtolower((string) ($_GET['dir'] ?? ''));
    if ($dir !== 'asc' && $dir !== 'desc') {
        $dir = $default_dir;
    }
    $DIR = strtoupper($dir);

    $exprs = (array) $columns[$key];
    foreach ($exprs as $e) {
        if (!preg_match($ident, $e)) {
            throw new InvalidArgumentException("resolve_sort: bad column expression '$e'");
        }
    }

    $parts = array_map(static fn ($e) => "$e $DIR", $exprs);
    if ($tiebreak !== null) {
        if (!preg_match($ident, $tiebreak)) {
            throw new InvalidArgumentException("resolve_sort: bad tiebreak '$tiebreak'");
        }
        if (!in_array($tiebreak, $exprs, true)) {
            $parts[] = "$tiebreak $DIR";
        }
    }

    return ['key' => $key, 'dir' => $dir, 'sql' => 'ORDER BY ' . implode(', ', $parts)];
}

/**
 * Render one sortable <th>.
 *
 * The header is a link that re-requests the current page with this
 * column's ?sort and a toggled ?dir, carrying every other query param
 * along and dropping ?page (a new sort order starts at page 1). The
 * active column shows a ▲/▼ and gets aria-sort for screen readers.
 *
 * @param string $key         must match a key given to resolve_sort()
 * @param string $label       heading text
 * @param array  $sort        the array resolve_sort() returned
 * @param string $default_dir direction the first click applies ('asc'
 *                            for names/text, 'desc' reads better for
 *                            dates and counts)
 */
function sort_th(string $key, string $label, array $sort, string $default_dir = 'asc'): string
{
    $active = $sort['key'] === $key;
    $next   = $active ? ($sort['dir'] === 'asc' ? 'desc' : 'asc') : $default_dir;

    $params = ['sort' => $key, 'dir' => $next] + $_GET;
    unset($params['page']);
    $qs = esc(http_build_query($params));

    $arrow = $active ? ($sort['dir'] === 'asc' ? '▲' : '▼') : '';
    $aria  = $active ? ' aria-sort="' . ($sort['dir'] === 'asc' ? 'ascending' : 'descending') . '"' : '';

    return '<th class="th-sort' . ($active ? ' is-sorted' : '') . '"' . $aria . '>'
        . '<a href="?' . $qs . '">' . esc($label)
        . '<span class="th-sort__arrow" aria-hidden="true">' . $arrow . '</span></a></th>';
}

/**
 * Shared handler for a list page's "Archive" toolbar button (the bulk
 * counterpart of each module's handle_archive()).
 *
 * Reads ids[] from $_POST, soft-deletes every id that's still active in
 * $table, writes ONE audit-trail line per record — so the Chairman's
 * review sees each record, never a vague "bulk archive" — and redirects
 * back to $return_url with a count. The whole set runs in a transaction:
 * a mid-loop failure archives none of them.
 *
 * The caller (a module controller's `case 'bulk_archive':`) has already
 * done the shared POST-method + CSRF checks and its own
 * require_permission('<module>.archive') before calling this.
 *
 * @param string        $table       hardcoded table name (our code, never user input)
 * @param string[]      $label_cols  columns to SELECT for the log text
 * @param callable      $log_text    fn(array $row): string — the audit line for one row
 * @param string        $noun        singular noun for the flash ("3 residents archived")
 * @param string        $return_url  absolute URL to redirect back to
 * @param callable|null $skip_id     fn(int $id): bool — true to leave that id alone
 *                                   (System Users passes this to skip your own account)
 */
function bulk_archive_records(
    string $table,
    array $label_cols,
    callable $log_text,
    string $noun,
    string $return_url,
    ?callable $skip_id = null
): void {
    global $pdo;

    // $table / $label_cols can't be bound as SQL parameters (identifiers
    // never can), so make doubly sure a caller only ever passes a plain
    // identifier — no caller passes user input, this is belt-and-braces.
    $ident = '/^[a-z_][a-z0-9_]*$/i';
    if (!preg_match($ident, $table)) {
        throw new InvalidArgumentException('bulk_archive_records: bad table name');
    }
    foreach ($label_cols as $c) {
        if (!preg_match($ident, $c)) {
            throw new InvalidArgumentException('bulk_archive_records: bad column name');
        }
    }

    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array)($_POST['ids'] ?? [])),
        static fn ($n) => $n > 0
    )));
    if ($skip_id !== null) {
        $ids = array_values(array_filter($ids, static fn ($id) => !$skip_id($id)));
    }

    if (!$ids) {
        redirect($return_url, 'Nothing was selected.', 'error');
    }

    $select_cols = implode(', ', array_merge(['id'], $label_cols));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT $select_cols FROM $table WHERE id IN ($placeholders) AND archive IS NULL"
    );
    $stmt->execute($ids);
    $rows = $stmt->fetchAll();

    if (!$rows) {
        redirect($return_url, 'Those records are already archived.', 'error');
    }

    try {
        $pdo->beginTransaction();

        $found_ids = array_column($rows, 'id');
        $ph = implode(',', array_fill(0, count($found_ids), '?'));
        $pdo->prepare("UPDATE $table SET archive = NOW() WHERE id IN ($ph)")->execute($found_ids);

        foreach ($rows as $row) {
            log_activity((int)$_SESSION['user_id'], $log_text($row));
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Bulk archive ($table) failed: " . $e->getMessage());
        redirect($return_url, 'Something went wrong while archiving. Please try again.', 'error');
    }

    $n = count($rows);
    redirect($return_url, $n . ' ' . $noun . ($n === 1 ? '' : 's') . ' archived.', 'success');
}
