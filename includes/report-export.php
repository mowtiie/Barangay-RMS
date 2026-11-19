<?php
/**
 * Metadata and CSV / PDF export shared by the report pages in modules/admin/reports/. After its query
 * a report builds $columns (headings) and $rows (flat arrays of already-formatted string cells), then
 * calls report_meta() and handle_report_export() in that order, then renders the screen.
 * handle_report_export() is a no-op unless ?export=csv|csvdata|pdf, in which case it logs the export
 * to the Audit Trail, streams the file or a print-optimised page ("Save as PDF" from the browser, no
 * PDF library by design) and exits, so it MUST run before any output.
 * The letterhead and the who/when/filters block live only in the exports, but $meta is still required
 * on every report page.
 */

/**
 * The barangay letterhead lines, top-to-bottom. One place so every
 * report (and its CSV/PDF) says exactly the same thing. Mirrors
 * includes/document-print.php's letterhead.
 *
 * @return string[]
 */
function report_org_lines(): array
{
    return [
        'Republic of the Philippines',
        'Province of Batangas • Municipality of Lian',
        'Barangay Balibago',
    ];
}

/**
 * Build the standard metadata block shown at the top of every report and
 * repeated into its CSV / PDF.
 *
 * @param string               $title    e.g. 'Population Report'
 * @param array<string,string>, $filters, label => selected value; entries
 *                                         with an empty value are dropped.
 *                                         Empty result => "None (all records)".
 * @param int                   $total    row count
 * @param string                $summary, optional extra one-line breakdown
 *                                         (e.g. "Male: 40 · Female: 47")
 * @return array
 */
function report_meta(string $title, array $filters, int $total, string $summary = ''): array
{
    global $pdo;

    $username = $_SESSION['username'] ?? 'Unknown';
    $role = (string) ($_SESSION['user_access'] ?? '');

    $full_name = '';
    if (!empty($_SESSION['user_id'])) {
        $st = $pdo->prepare('SELECT fname, lname FROM users WHERE id = ?');
        $st->execute([(int) $_SESSION['user_id']]);
        if ($u = $st->fetch()) {
            $full_name = trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? ''));
        }
    }

    $by = $full_name !== '' ? $full_name . ' (' . $username . ')' : $username;
    if ($role !== '') {
        $by .= '  ' . $role;
    }

    $parts = [];
    foreach ($filters as $label => $value) {
        $value = trim((string) $value);
        if ($value !== '') {
            $parts[] = $label . ': ' . $value;
        }
    }
    $filter_text = $parts ? implode('; ', $parts) : 'None (all records)';

    return [
        'title'        => $title,
        'org_lines'    => report_org_lines(),
        'generated_by' => $by,
        'generated_at' => date('F d, Y g:i A'),
        'printed_name' => $full_name !== '' ? $full_name : $username,
        'printed_user' => $username,
        'printed_role' => $role,
        'filters'      => $filter_text,
        'summary'      => trim($summary),
        'total'        => $total,
    ];
}

/**
 * URL for one of the export buttons, the current page + current filters,
 * with export= swapped/added. Report pages read filters straight from
 * $_GET, so preserving $_GET preserves the filtered view.
 */
function report_export_href(string $format): string
{
    $params = $_GET;
    unset($params['export']);
    $params['export'] = $format;
    return '?' . http_build_query($params);
}

/**
 * The report action buttons (2026-10): ONE "Print or save as PDF" (the
 * letterhead version, in the same compact columns the screen shows) and an
 * "Export CSV" menu with the two spreadsheet flavours. The old on-screen
 * "Print Report" printed the bare table with no letterhead; Ctrl+P still
 * prints the screen if anyone really wants that. Caller wraps these in
 * <div class="report-actions no-print"> with its own Back link.
 */
function render_report_export_buttons(): void
{
    ?>
    <a href="<?= esc(report_export_href('pdf')) ?>" class="btn btn-primary" target="_blank" rel="noopener">Print or save as PDF</a>
    <details class="export-menu no-print" data-dropdown>
        <summary class="btn btn-secondary">Export CSV</summary>
        <div class="export-menu__panel">
            <a href="<?= esc(report_export_href('csvdata')) ?>">
                <strong>Data only</strong>
                <small>Column headings and rows, ready for Excel</small>
            </a>
            <a href="<?= esc(report_export_href('csv')) ?>">
                <strong>With report details</strong>
                <small>Letterhead, filters and totals above the data</small>
            </a>
        </div>
    </details>
    <?php
}
/**
 * If ?export=csv|csvdata|pdf is set: log it, emit the file/print page, and exit().
 * Otherwise return and let the page render normally.
 *
 *   csvdata, column headings and rows only (opens cleanly in Excel / pivot tables)
 *   csv      the same under the letterhead, filters and totals
 *   pdf      the print page, in the compact columns the screen shows ($screen)
 *
 * @param string          $slug     filename stem, e.g. 'population-report'
 * @param array            $meta     from report_meta()
 * @param string[]         $columns, every column (the CSVs)
 * @param array<int,array>, $rows     every row in the chosen sort order (the CSVs)
 * @param array|null       $screen   report_print_view(): the on-screen columns, rows and sort label for the print page
 */
function handle_report_export(string $slug, array $meta, array $columns, array $rows, ?array $screen = null): void
{
    $format = $_GET['export'] ?? '';
    if (!in_array($format, ['csv', 'csvdata', 'pdf'], true)) {
        return;
    }
    if (!empty($screen['sort'])) {
        $meta['sorted_by'] = $screen['sort'];
    }

    if (!empty($_SESSION['user_id'])) {
        log_activity(
            (int) $_SESSION['user_id'],
            'Exported ' . $meta['title'] . ' (' . ['csv' => 'CSV with details', 'csvdata' => 'CSV data only', 'pdf' => 'PDF'][$format] . ')  ' . count($rows) . ' row(s)'
        );
    }

    if ($format === 'pdf') {
        render_report_printout($meta, $screen['columns'] ?? $columns, $screen['rows'] ?? $rows);
    } else {
        stream_report_csv($slug, $meta, $columns, $rows, $format === 'csv');
    }
    exit;
}

/**
 * Slice the full (already-filtered) $rows array to one page's worth for
 * the on-screen table, same ITEMS_PER_PAGE the admin list pages use.
 * Call AFTER handle_report_export(), which needs every row regardless
 * of what's currently showing on screen.
 *
 * @return array{rows: array, page: int, total_pages: int}
 */
function report_paginate(array $rows): array
{
    $per_page = ITEMS_PER_PAGE;
    $total = count($rows);
    $total_pages = max(1, (int) ceil($total / $per_page));
    $page = max(1, min($total_pages, (int) ($_GET['page'] ?? 1)));
    $offset = ($page - 1) * $per_page;

    return [
        'rows'        => array_slice($rows, $offset, $per_page),
        'page'        => $page,
        'total_pages' => $total_pages,
        'total'       => $total,
        'per_page'    => $per_page,
    ];
}

/**
 * Which page numbers render_report_pagination() shows as clickable
 * buttons: always the first and last page, the current page, and 2
 * pages either side of it, everything else collapses into a single
 * null "..." marker so a report with many pages (Audit Trail: 26 pages
 * for 388 rows) doesn't render one button per page. Small totals (<=7
 * pages) just get every page number, no gaps.
 *
 * @return array<int, int|null> page numbers in order, null = an ellipsis
 */
function report_pagination_window(int $page, int $total_pages, int $spread = 2): array
{
    if ($total_pages <= 7) {
        return range(1, $total_pages);
    }

    $window_start = max(2, $page - $spread);
    $window_end = min($total_pages - 1, $page + $spread);

    $pages = [1];
    if ($window_start > 2) {
        $pages[] = null;
    }
    for ($p = $window_start; $p <= $window_end; $p++) {
        $pages[] = $p;
    }
    if ($window_end < $total_pages - 1) {
        $pages[] = null;
    }
    $pages[] = $total_pages;

    return $pages;
}

/**
 * On-screen pager for a report table: a "Showing X-Y of Z" summary plus
 * Previous/Next and a windowed page-number list (report_pagination_window()
 * above). Takes the whole array report_paginate() returned. Preserves
 * every current filter param via $_GET. Hidden on print (.no-print):
 * Export PDF already renders every filtered row on its own dedicated
 * page (render_report_printout()) for a complete printout, the
 * on-screen "Print Report" button prints only whichever page is
 * showing, same as printing any other paginated web page.
 */
function render_report_pagination(array $pagination): void
{
    $page = $pagination['page'];
    $total_pages = $pagination['total_pages'];
    if ($total_pages <= 1) {
        return;
    }

    $page_url = function (int $p): string {
        $query = $_GET;
        unset($query['export']);
        $query['page'] = $p;
        return '?' . esc(http_build_query($query));
    };
    ?>
    <nav class="report-pagination no-print" aria-label="Report pages">
        <?php if (isset($pagination['total'], $pagination['per_page'])): ?>
            <p class="report-pagination-summary text-muted" role="status" aria-live="polite">
                Showing <?= number_format(min(($page - 1) * $pagination['per_page'] + 1, $pagination['total'])) ?>&ndash;<?= number_format(min($page * $pagination['per_page'], $pagination['total'])) ?>
                of <?= number_format($pagination['total']) ?>
            </p>
        <?php endif; ?>
        <div class="report-pagination-controls">
            <?php if ($page > 1): ?>
                <a href="<?= $page_url($page - 1) ?>" class="btn btn-secondary">&lsaquo; Prev</a>
            <?php else: ?>
                <span class="btn btn-secondary" aria-disabled="true">&lsaquo; Prev</span>
            <?php endif; ?>

            <?php foreach (report_pagination_window($page, $total_pages) as $p): ?>
                <?php if ($p === null): ?>
                    <span class="report-pagination-ellipsis">&hellip;</span>
                <?php elseif ($p === $page): ?>
                    <span class="btn report-pagination-current" aria-current="page"><?= $p ?></span>
                <?php else: ?>
                    <a href="<?= $page_url($p) ?>" class="btn btn-secondary"><?= $p ?></a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($page < $total_pages): ?>
                <a href="<?= $page_url($page + 1) ?>" class="btn btn-secondary">Next &rsaquo;</a>
            <?php else: ?>
                <span class="btn btn-secondary" aria-disabled="true">Next &rsaquo;</span>
            <?php endif; ?>
        </div>
    </nav>
    <?php
}

/**
 * Stream the report as a CSV attachment. With $with_details: metadata rows
 * first, a blank line, then the column header row, then the data; without
 * it ("data only") just the header row and the data. UTF-8 BOM so Excel
 * renders ñ / é correctly.
 */
/**
 * CSV formula injection: Excel and Sheets run a cell starting with = + - @ (or a tab / carriage return) as a formula, and
 * residents type some of these fields themselves (census answers). A leading apostrophe makes it plain text. Real numbers
 * (a negative count, +63 phone digits) are left alone: a spreadsheet reads those as numbers, not formulas.
 */
function report_csv_safe_row(array $row): array
{
    return array_map(static function ($cell) {
        if (!is_string($cell) || $cell === '' || is_numeric($cell)) {
            return $cell;
        }
        return strpbrk($cell[0], "=+-@\t\r") !== false ? "'" . $cell : $cell;
    }, $row);
}

function stream_report_csv(string $slug, array $meta, array $columns, array $rows, bool $with_details = true): void
{
    $filename = $slug . ($with_details ? '' : '-data') . '_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($with_details) {
        foreach ($meta['org_lines'] as $line) {
            fputcsv($out, report_csv_safe_row([$line]));
        }
        fputcsv($out, report_csv_safe_row([$meta['title']]));
        fputcsv($out, report_csv_safe_row([]));
        fputcsv($out, report_csv_safe_row(['Generated by', $meta['generated_by']]));
        fputcsv($out, report_csv_safe_row(['Generated on', $meta['generated_at']]));
        fputcsv($out, report_csv_safe_row(['Filters applied', $meta['filters']]));
        if (!empty($meta['sorted_by'])) {
            fputcsv($out, report_csv_safe_row(['Sorted by', $meta['sorted_by']]));
        }
        fputcsv($out, report_csv_safe_row(['Total records', (string) $meta['total']]));
        if ($meta['summary'] !== '') {
            fputcsv($out, report_csv_safe_row(['Breakdown', $meta['summary']]));
        }
        fputcsv($out, report_csv_safe_row([]));
    }

    fputcsv($out, report_csv_safe_row($columns));
    foreach ($rows as $row) {
        fputcsv($out, report_csv_safe_row($row));
    }
    fclose($out);
}

/**
 * Echo a standalone, print-optimised HTML page for the report and open the browser print dialog (choose "Save as PDF").
 * Deliberately its own minimal page, no app chrome, like includes/document-print.php. At the top: the letterhead with the
 * seals, the title and a block of who printed it, in what role, when, from which data, the filters, sort and totals. At the
 * end: Prepared by / Noted by signature lines, a confidentiality note and a footer that repeats where the browser allows.
 */
function render_report_printout(array $meta, array $columns, array $rows): void
{
    global $pdo;
    require_once __DIR__ . '/document-signatory.php';

    $seal_left = document_image_data_uri(barangay_setting('seal_barangay')) ?? (BASE_URL . '/assets/images/seal-placeholder.svg');
    $seal_right = document_image_data_uri(barangay_setting('seal_municipal'));
    $punong = trim((string) (current_signatory($pdo)['signatory_name'] ?? ''));

    $numbered = !empty($rows);
    $nowrap = array_flip(REPORT_NOWRAP_COLUMNS);
    $col_class = [];
    foreach ($columns as $i => $name) {
        $cells = array_filter(array_map(fn ($r) => trim((string) ($r[$i] ?? '')), $rows), fn ($v) => $v !== '');
        $numeric = $cells && count(array_filter($cells, fn ($v) => !preg_match('/^-?[\d,]+(\.\d+)?$/', $v))) === 0;
        $col_class[$i] = trim(($numeric ? 'num ' : '') . (isset($nowrap[$name]) ? 'nw' : ''));
    }
    $summary_lines = $meta['summary'] !== '' ? array_values(array_filter(array_map('trim', explode('  |  ', $meta['summary'])))) : [];
    $landscape = count($columns) > 8;
    $small = count($columns) > 9;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($meta['title']) ?> | <?= esc(BARANGAY_NAME) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Times New Roman', Georgia, serif; color: #111; margin: 0; padding: 32px; }
        .sheet { max-width: 1000px; margin: 0 auto; }
        .toolbar { text-align: center; margin-bottom: 24px; font-family: Arial, sans-serif; }
        .toolbar button, .toolbar a { font-size: 13px; padding: 8px 16px; margin: 0 4px; cursor: pointer; }
        .letterhead { display: flex; align-items: center; justify-content: center; gap: 18px; border-bottom: 3px double #111; padding-bottom: 12px; margin-bottom: 16px; }
        .letterhead .seal { width: 72px; height: 72px; object-fit: contain; flex-shrink: 0; }
        .letterhead .seal.blank { visibility: hidden; }
        .letterhead .lines { text-align: center; }
        .letterhead .rep { text-transform: uppercase; font-size: 12px; letter-spacing: 1px; }
        .letterhead .brgy { font-size: 20px; font-weight: bold; margin-top: 2px; }
        h2.report-title { text-align: center; text-transform: uppercase; letter-spacing: 2px; margin: 14px 0; font-size: 16px; }
        .meta { width: 100%; border: 1px solid #999; border-collapse: collapse; font-size: 12px; margin-bottom: 14px; }
        .meta td { border: 0; padding: 3px 8px; vertical-align: top; }
        .meta .label { width: 15%; color: #555; white-space: nowrap; }
        .meta .value { width: 35%; }
        .meta .full { width: 85%; }
        .confidential { font-size: 11px; font-style: italic; margin: 0 0 12px; }
        table.data { width: 100%; border-collapse: collapse; font-size: <?= $small ? '10px' : '11px' ?>; }
        table.data th, table.data td { border: 1px solid #333; padding: 4px 6px; text-align: left; vertical-align: top; }
        table.data thead th { background: #e5e7eb; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        table.data tbody tr:nth-child(even) { background: #f5f5f5; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        table.data .num { text-align: right; }
        table.data .nw { white-space: nowrap; }
        table.data tr.total td { font-weight: bold; border-top: 2px solid #111; background: #e5e7eb; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .empty { text-align: center; font-style: italic; }
        .signatures { display: flex; justify-content: space-between; gap: 48px; margin-top: 44px; font-size: 12px; page-break-inside: avoid; break-inside: avoid; }
        .signatures .sig { flex: 1; text-align: center; }
        .signatures .line { border-top: 1px solid #111; margin-top: 38px; padding-top: 4px; font-weight: bold; }
        .signatures .role { color: #444; }
        .foot { margin-top: 24px; font-size: 10px; color: #666; border-top: 1px solid #ccc; padding-top: 6px; }
        tr { page-break-inside: avoid; break-inside: avoid; }
        thead { display: table-header-group; }
        @page { margin: 1.4cm 1.4cm 1.8cm;<?= $landscape ? ' size: A4 landscape;' : '' ?>
            @bottom-left { content: "<?= str_replace(["\"", "\\", "<", ">"], "", $meta["title"] . " | Printed " . $meta["generated_at"] . " by " . $meta["printed_user"]) ?>"; font-size: 9px; color: #666; }
            @bottom-right { content: "Page " counter(page) " of " counter(pages); font-size: 9px; color: #666; } }
        @media print { .toolbar { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print or save as PDF</button>
        <a href="#" onclick="window.close();return false;">Close</a>
    </div>

    <div class="sheet">
        <div class="letterhead">
            <img class="seal" src="<?= esc($seal_left) ?>" alt="">
            <div class="lines">
                <?php foreach ($meta['org_lines'] as $i => $line): ?>
                    <div class="<?= $i === count($meta['org_lines']) - 1 ? 'brgy' : 'rep' ?>"><?= esc($line) ?></div>
                <?php endforeach; ?>
            </div>
            <?php if ($seal_right): ?>
                <img class="seal" src="<?= esc($seal_right) ?>" alt="">
            <?php else: ?>
                <span class="seal blank"></span>
            <?php endif; ?>
        </div>

        <h2 class="report-title"><?= esc($meta['title']) ?></h2>

        <table class="meta">
            <tr>
                <td class="label">Printed by:</td><td class="value"><?= esc($meta['printed_name']) ?> (<?= esc($meta['printed_user']) ?>)</td>
                <td class="label">Date and time:</td><td class="value"><?= esc($meta['generated_at']) ?></td>
            </tr>
            <tr>
                <td class="label">Role:</td><td class="value"><?= esc($meta['printed_role']) ?></td>
                <td class="label">Total records:</td><td class="value"><?= (int) $meta['total'] ?></td>
            </tr>
            <tr><td class="label">Filters applied:</td><td class="full" colspan="3"><?= esc($meta['filters']) ?></td></tr>
            <?php if (!empty($meta['sorted_by'])): ?>
                <tr><td class="label">Sorted by:</td><td class="full" colspan="3"><?= esc($meta['sorted_by']) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($summary_lines as $i => $line): ?>
                <tr><td class="label"><?= $i === 0 ? 'Breakdown:' : '' ?></td><td class="full" colspan="3"><?= esc($line) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <p class="confidential">Contains personal information. For official barangay use only (Data Privacy Act of 2012, RA 10173).</p>

        <table class="data">
            <thead>
                <tr>
                    <?php if ($numbered): ?><th class="num nw">No.</th><?php endif; ?>
                    <?php foreach ($columns as $i => $c): ?><th class="<?= esc($col_class[$i]) ?>"><?= esc($c) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td class="empty" colspan="<?= count($columns) ?>">No records match the current filters.</td></tr>
                <?php endif; ?>
                <?php $n = 0; foreach ($rows as $row): ?>
                    <?php $is_total = isset($row[0]) && trim((string) $row[0]) === 'Total'; ?>
                    <tr<?= $is_total ? ' class="total"' : '' ?>>
                        <?php if ($numbered): ?><td class="num nw"><?= $is_total ? '' : ++$n ?></td><?php endif; ?>
                        <?php foreach ($row as $i => $cell): ?><td class="<?= esc($col_class[$i] ?? '') ?>"><?= esc((string) $cell) ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig">
                <div class="line"><?= esc($meta['printed_name']) ?></div>
                <div class="role">Prepared by<?= $meta['printed_role'] !== '' ? ', ' . esc($meta['printed_role']) : '' ?></div>
            </div>
            <div class="sig">
                <div class="line"><?= $punong !== '' ? esc($punong) : '&nbsp;' ?></div>
                <div class="role">Noted by, Punong Barangay</div>
            </div>
        </div>

        <div class="foot">
            <?= esc(BARANGAY_NAME) ?> Record Management System &bull; <?= esc($meta['title']) ?> &bull; Printed <?= esc($meta['generated_at']) ?> by <?= esc($meta['printed_name']) ?> (<?= esc($meta['printed_role']) ?>).
        </div>
    </div>

    <script>
        if (!window.__printed) { window.__printed = true; window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); }); }
    </script>
</body>
</html>
    <?php
}
