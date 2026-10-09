<?php
/**
 * =====================================================================
 * REPORT VIEW  includes/report-view.php
 * =====================================================================
 * The on-screen side of the 2.7 reports (modules/admin/reports/), shared
 * so every report looks and behaves the same (2026-10 UI/UX pass):
 *
 *   report_view()                 builds the compact on-screen table from
 *                                 the full export columns (names merged to
 *                                 "Last, First M.", optional columns hidden)
 *                                 and applies ?sort=&dir= to everything
 *   render_report_header()        the page title, the total, an optional
 *                                 breakdown line and the active-filter chips
 *   render_report_table()         the table: caption, scope="col" headers,
 *                                 clickable sorting, nowrap / clamped cells
 *   render_report_columns_picker() the "Columns" box for optional columns
 *
 * CSV and PDF exports keep EVERY column (separate first / middle / last
 * names, email, ...): the view only changes what the screen shows. The sort
 * order chosen on screen is applied to the exports as well, so what you
 * see is what you download.
 *
 * Sorting is done here in PHP on the full (already filtered) row set,
 * before pagination, so it orders the whole report and not just one page.
 * =====================================================================
 */

/** Columns that should never wrap (dates, codes, short labels). */
const REPORT_NOWRAP_COLUMNS = [
    'DOB', 'Age', 'Age at Death', 'Gender', 'Contact Number', 'Date Filed', 'Date of Death', 'Date/Time',
    'Voter Status', 'Precinct No.', 'House No.', 'Vaccination Status', 'Employment Status', 'Status',
];

/** Columns that hold free text: clamped to a few lines on screen, in full on the printout and CSV. */
const REPORT_LONGTEXT_COLUMNS = ['Description', 'Action Description', 'Remarks', 'Place of Death', 'Cause of Death', 'Occupation', 'Title'];

/** "Last, First M." (the middle name as an initial). */
function report_name_cell(string $last, string $first, string $middle = ''): string
{
    $last = trim($last);
    $first = trim($first);
    $middle = trim($middle);
    $initial = $middle !== '' ? ' ' . mb_strtoupper(mb_substr($middle, 0, 1)) . '.' : '';
    return $last === '' ? trim($first . $initial) : $last . ', ' . $first . $initial;
}

/** Compare two cell texts: numbers as numbers, "Jun 15, 1993" style dates as dates, the rest naturally; blanks always last. */
function report_cell_compare(string $a, string $b, int $dir): int
{
    $a = trim($a);
    $b = trim($b);
    if ($a === '' || $b === '') {
        return $a === $b ? 0 : ($a === '' ? 1 : -1);   // blanks last, whichever way you sort
    }
    $date = '/^[A-Z][a-z]{2} \d{1,2}, \d{4}/';
    if (is_numeric($a) && is_numeric($b)) {
        $c = (float) $a <=> (float) $b;
    } elseif (preg_match($date, $a) && preg_match($date, $b) && ($ta = strtotime($a)) !== false && ($tb = strtotime($b)) !== false) {
        $c = $ta <=> $tb;
    } else {
        $c = strnatcasecmp($a, $b);
    }
    return $c * $dir;
}

/**
 * @param string[] $columns the full export columns
 * @param array[]  $rows    the full export rows (same order as $columns)
 * @param array    $opts    'merge'    => ['Name' => ['Last Name', 'First Name', 'Middle Name']]  (last, first, middle)
 *                          'optional' => ['Email', ...]  hidden on screen unless ?show[]= asks for them
 * @return array{columns:string[], rows:array, screen_columns:string[], screen_rows:array, sort:array{key:string,dir:string}, optional:string[], shown:string[]}
 */
function report_view(array $columns, array $rows, array $opts = []): array
{
    $merge = $opts['merge'] ?? [];
    $optional = $opts['optional'] ?? [];
    $shown = array_values(array_filter(array_map('strval', (array) ($_GET['show'] ?? [])), fn ($n) => in_array($n, $optional, true)));
    $index = array_flip($columns);

    $anchor = [];   // column index => [label, [last, first, middle indexes]]
    $skip = [];
    foreach ($merge as $label => $parts) {
        $ix = [];
        foreach ($parts as $p) {
            if (isset($index[$p])) {
                $ix[] = $index[$p];
            }
        }
        if (count($ix) !== count($parts) || count($ix) < 2) {
            continue;   // a column is missing on this page: leave the columns as they are
        }
        $first_position = min($ix);
        $anchor[$first_position] = [$label, $ix];
        foreach ($ix as $i) {
            if ($i !== $first_position) {
                $skip[$i] = true;
            }
        }
    }

    $screen_columns = [];
    $recipe = [];
    foreach ($columns as $i => $name) {
        if (isset($anchor[$i])) {
            $screen_columns[] = $anchor[$i][0];
            $recipe[] = ['merge', $anchor[$i][1]];
            continue;
        }
        if (isset($skip[$i])) {
            continue;
        }
        if (in_array($name, $optional, true) && !in_array($name, $shown, true)) {
            continue;
        }
        $screen_columns[] = $name;
        $recipe[] = ['col', $i];
    }

    $ids = $opts['ids'] ?? null;   // optional: the record id behind each row (to link names to the record)

    $screen_rows = [];
    foreach ($rows as $r) {
        $line = [];
        foreach ($recipe as [$kind, $spec]) {
            $line[] = $kind === 'merge'
                ? report_name_cell((string) ($r[$spec[0]] ?? ''), (string) ($r[$spec[1]] ?? ''), isset($spec[2]) ? (string) ($r[$spec[2]] ?? '') : '')
                : (string) ($r[$spec] ?? '');
        }
        $screen_rows[] = $line;
    }

    // ?sort=<screen column number>&dir=asc|desc  (whole report, before pagination)
    $sort_key = '';
    $dir_name = ($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
    $sort_raw = (string) ($_GET['sort'] ?? '');
    if ($sort_raw !== '' && ctype_digit($sort_raw) && (int) $sort_raw < count($screen_columns)) {
        $sort_key = $sort_raw;
        $col = (int) $sort_raw;
        $dir = $dir_name === 'desc' ? -1 : 1;
        $order = array_keys($screen_rows);
        usort($order, static function (int $x, int $y) use ($screen_rows, $col, $dir): int {
            return report_cell_compare($screen_rows[$x][$col], $screen_rows[$y][$col], $dir) ?: ($x <=> $y);
        });
        $rows = array_map(fn ($i) => $rows[$i], $order);
        $screen_rows = array_map(fn ($i) => $screen_rows[$i], $order);
        if ($ids !== null) {
            $ids = array_map(fn ($i) => $ids[$i] ?? null, $order);
        }
    }

    return [
        'columns'        => $columns,
        'rows'           => $rows,
        'screen_columns' => $screen_columns,
        'screen_rows'    => $screen_rows,
        'sort'           => ['key' => $sort_key, 'dir' => $dir_name],
        'ids'            => $ids,
        'optional'       => $optional,
        'shown'          => $shown,
    ];
}

/**
 * Title, total, optional breakdown and the removable chips for the active
 * filters. $meta is report_meta()'s result, $filters is report_filters()'s.
 *
 * @param array $opts 'noun' => ['resident', 'residents']  (singular, plural) for the total
 */
function render_report_header(array $meta, array $filters, array $opts = []): void
{
    [$one, $many] = $opts['noun'] ?? ['record', 'records'];
    $total = (int) ($meta['total'] ?? 0);
    $clear = $filters['clear'] ?? [];
    $remove_url = static function (array $params) use ($clear): string {
        $q = $_GET;
        unset($q['page'], $q['export']);
        foreach ($params as $p) {
            if (array_key_exists($p, $clear)) {
                $q[$p] = $clear[$p];   // e.g. Employment: removing the chip means "All", not "back to the default"
            } else {
                unset($q[$p]);
            }
        }
        return '?' . http_build_query($q);
    };
    ?>
    <header class="report-head">
        <nav class="report-crumb no-print" aria-label="Breadcrumb">Reports <span aria-hidden="true">&rsaquo;</span> <span aria-current="page"><?= esc($meta['title']) ?></span></nav>
        <h1 class="report-title"><?= esc($meta['title']) ?></h1>
        <p class="report-total" role="status" aria-live="polite"><strong><?= number_format($total) ?></strong> <?= esc($total === 1 ? $one : $many) ?></p>
        <?php if (!empty($meta['summary'])): ?>
            <p class="report-summary text-muted"><?= esc($meta['summary']) ?></p>
        <?php endif; ?>
        <?php if (!empty($filters['chips'])): ?>
            <div class="filterbar__chips report-chips">
                <span class="filterbar__chips-label">Showing</span>
                <?php foreach ($filters['chips'] as $chip): ?>
                    <span class="chip"><?= esc($chip['text']) ?><a class="chip__x no-print" href="<?= esc($remove_url($chip['params'])) ?>" aria-label="Remove filter: <?= esc($chip['text']) ?>">&times;</a></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </header>
    <?php
}

/**
 * The report table. $view is report_view()'s result; $display_rows is the
 * current page's slice of $view['screen_rows']. $link (report_resident_link())
 * turns one column into a link to the record behind each row.
 */
function render_report_table(array $view, array $display_rows, array $meta, string $empty = 'No records match the current filters.', array $link = [], array $footer = []): void
{
    $cols = $view['screen_columns'];
    $sorted = $view['sort']['key'] !== '' ? ', sorted by ' . $cols[(int) $view['sort']['key']] . ' ' . ($view['sort']['dir'] === 'desc' ? 'descending' : 'ascending') : '';
    ?>
    <div class="table-container">
        <table class="table-striped report-table">
            <caption class="sr-only"><?= esc($meta['title'] . ', ' . number_format((int) $meta['total']) . ' in all' . $sorted) ?></caption>
            <thead>
                <tr>
                    <?php foreach ($cols as $i => $label): ?>
                        <?= sort_th((string) $i, $label, $view['sort']) ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$display_rows): ?>
                    <tr><td colspan="<?= count($cols) ?>" class="text-center"><?= esc($empty) ?></td></tr>
                <?php endif; ?>
                <?php foreach ($display_rows as $n => $row): ?>
                    <tr>
                        <?php foreach ($row as $i => $cell): ?>
                            <?php
                            $label = $cols[$i] ?? '';
                            $target = ($link && $i === ($link['col'] ?? 0) && !empty($link['ids'][$n])) ? $link['base'] . (int) $link['ids'][$n] : null;
                            ?>
                            <?php if ($target !== null): ?>
                                <td><a class="report-link" href="<?= esc($target) ?>"><?= esc((string) $cell) ?></a></td>
                            <?php else: ?>
                            <?php if (in_array($label, REPORT_LONGTEXT_COLUMNS, true)): ?>
                                <td class="report-clamp"><span title="<?= esc((string) $cell) ?>"><?= esc((string) $cell) ?></span></td>
                            <?php else: ?>
                                <td<?= in_array($label, REPORT_NOWRAP_COLUMNS, true) ? ' class="nowrap"' : '' ?>><?= esc((string) $cell) ?></td>
                            <?php endif; ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($footer): ?>
                <?php /* a total row over the WHOLE report (not just this page): one cell per screen column */ ?>
                <tfoot>
                    <tr>
                        <?php foreach ($footer as $cell): ?>
                            <th scope="row"><?= esc((string) $cell) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <?php
}

/** The "Columns" box: tick the optional columns to show on screen. Exports always carry every column. */
function render_report_columns_picker(array $view): void
{
    if (!$view['optional']) {
        return;
    }
    $q = $_GET;
    unset($q['show'], $q['page'], $q['export']);
    $hidden = [];
    foreach (explode('&', http_build_query($q)) as $pair) {
        if ($pair !== '') {
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $hidden[] = [urldecode($k), urldecode($v)];
        }
    }
    ?>
    <details class="col-picker no-print" data-dropdown>
        <summary class="btn btn-secondary">Columns</summary>
        <form method="get" class="col-picker__panel">
            <?php foreach ($hidden as [$k, $v]): ?>
                <input type="hidden" name="<?= esc($k) ?>" value="<?= esc($v) ?>">
            <?php endforeach; ?>
            <p class="text-muted"><small>The main columns always show. CSV and PDF exports include every column.</small></p>
            <?php foreach ($view['optional'] as $name): ?>
                <label class="col-picker__row">
                    <input type="checkbox" name="show[]" value="<?= esc($name) ?>" <?= in_array($name, $view['shown'], true) ? 'checked' : '' ?>>
                    <span><?= esc($name) ?></span>
                </label>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary">Apply</button>
        </form>
    </details>
    <?php
}

/** "Age (descending)", or '' when the report is in its default order. */
function report_sort_label(array $view): string
{
    if (($view['sort']['key'] ?? '') === '') {
        return '';
    }
    $name = $view['screen_columns'][(int) $view['sort']['key']] ?? '';
    return $name === '' ? '' : $name . ' (' . ($view['sort']['dir'] === 'desc' ? 'descending' : 'ascending') . ')';
}

/** What the print page should show: the same compact columns and order as the screen. */
function report_print_view(array $view): array
{
    return ['columns' => $view['screen_columns'], 'rows' => $view['screen_rows'], 'sort' => report_sort_label($view)];
}

/**
 * Link one column of the report to the Resident Records form of the resident
 * behind each row, for staff who may edit residents (the form needs
 * residents.edit; without it the cell stays plain text, so a report never
 * hands out a link the person could not open). Pass the result to
 * render_report_table() as its last argument.
 *
 * @param int $col which screen column holds the name (0 = the merged Name column)
 */
function report_resident_link(array $view, array $pagination, int $col = 0): array
{
    if (empty($view['ids']) || !has_permission('residents.edit')) {
        return [];
    }
    return [
        'col'  => $col,
        'ids'  => array_slice($view['ids'], ($pagination['page'] - 1) * $pagination['per_page'], $pagination['per_page']),
        'base' => BASE_URL . '/modules/admin/residents/form.php?id=',
    ];
}
