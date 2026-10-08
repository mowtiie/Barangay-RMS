<?php
/**
 * =====================================================================
 * REPORT METADATA + CSV / PDF EXPORT  includes/report-export.php
 * =====================================================================
 * Shared by the report pages in modules/admin/reports/ (Population,
 * Gender List, Voter Status, Senior Citizen, Deceased Residents, Blotter,
 * Audit Trail).
 *
 * Each report page, after it has run its query, builds two plain arrays:
 *   $columns   string[] of column headings
 *   $rows      array of rows, each row a flat array of already-formatted
 *               string cells in the same order as $columns
 * then calls, in this order:
 *
 *   $meta = report_meta('Population Report', ['Sitio' => $sitio], count($rows));
 *   handle_report_export('population-report', $meta, $columns, $rows);
 *   ... render the on-screen page (the table only) ...
 *
 * The on-screen letterhead/metadata panel was removed 2026-09-10  the
 * barangay letterhead + who/when/filters/totals block now lives only in
 * the CSV and PDF exports (still built from $meta). $meta is therefore
 * still required on every report page even though nothing prints it
 * inline any more.
 *
 * handle_report_export() is a no-op unless ?export=csv|pdf is on the URL,
 * in which case it logs the export to the Audit Trail and then streams a
 * CSV download or a print-optimised HTML page (choose "Save as PDF" in
 * the browser dialog  same approach as includes/document-print.php) and
 * exit()s. So it MUST be called before any output is sent.
 *
 * PDF METHOD (confirmed with the team 2026-09-07): browser "Save as PDF"
 * from an auto-opened print dialog  no PDF library is bundled, matching
 * the project's "no third-party stack" rule and the existing document
 * printout.
 * =====================================================================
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
 * @param array<string,string>  $filters  label => selected value; entries
 *                                         with an empty value are dropped.
 *                                         Empty result => "None (all records)".
 * @param int                   $total    row count
 * @param string                $summary  optional extra one-line breakdown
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
        'filters'      => $filter_text,
        'summary'      => trim($summary),
        'total'        => $total,
    ];
}

/**
 * URL for one of the export buttons  the current page + current filters,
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
 * The report action buttons (2026-10): ONE "Print / Save as PDF" (the
 * letterhead version, in the same compact columns the screen shows) and an
 * "Export CSV" menu with the two spreadsheet flavours. The old on-screen
 * "Print Report" printed the bare table with no letterhead; Ctrl+P still
 * prints the screen if anyone really wants that. Caller wraps these in
 * <div class="report-actions no-print"> with its own Back link.
 */
function render_report_export_buttons(): void
{
    ?>
    <a href="<?= esc(report_export_href('pdf')) ?>" class="btn btn-primary" target="_blank" rel="noopener">Print / Save as PDF</a>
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
 *   csvdata  column headings and rows only (opens cleanly in Excel / pivot tables)
 *   csv      the same under the letterhead, filters and totals
 *   pdf      the print page, in the compact columns the screen shows ($screen)
 *
 * @param string          $slug     filename stem, e.g. 'population-report'
 * @param array            $meta     from report_meta()
 * @param string[]         $columns  every column (the CSVs)
 * @param array<int,array>  $rows     every row in the chosen sort order (the CSVs)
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
 * the on-screen table  same ITEMS_PER_PAGE the admin list pages use.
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
 * pages either side of it  everything else collapses into a single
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
 * page (render_report_printout()) for a complete printout  the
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
            fputcsv($out, [$line]);
        }
        fputcsv($out, [$meta['title']]);
        fputcsv($out, []);
        fputcsv($out, ['Generated by', $meta['generated_by']]);
        fputcsv($out, ['Generated on', $meta['generated_at']]);
        fputcsv($out, ['Filters applied', $meta['filters']]);
        if (!empty($meta['sorted_by'])) {
            fputcsv($out, ['Sorted by', $meta['sorted_by']]);
        }
        fputcsv($out, ['Total records', (string) $meta['total']]);
        if ($meta['summary'] !== '') {
            fputcsv($out, ['Breakdown', $meta['summary']]);
        }
        fputcsv($out, []);
    }

    fputcsv($out, $columns);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
}

/**
 * Echo a standalone, print-optimised HTML page for the report and open
 * the browser print dialog (choose "Save as PDF"). Deliberately its own
 * minimal page  no app chrome  like includes/document-print.php.
 */
function render_report_printout(array $meta, array $columns, array $rows): void
{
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
        .letterhead { text-align: center; border-bottom: 3px double #111; padding-bottom: 12px; margin-bottom: 16px; }
        .letterhead .rep { text-transform: uppercase; font-size: 12px; letter-spacing: 1px; }
        .letterhead .brgy { font-size: 20px; font-weight: bold; margin-top: 2px; }
        h2.report-title { text-align: center; text-transform: uppercase; letter-spacing: 2px; margin: 18px 0; font-size: 16px; }
        .meta-fields { font-size: 12px; margin-bottom: 16px; }
        .meta-fields div { margin-bottom: 3px; }
        .meta-fields .label { display: inline-block; width: 130px; color: #555; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th, td { border: 1px solid #333; padding: 5px 7px; text-align: left; vertical-align: top; }
        thead th { background: #e5e7eb; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        tbody tr:nth-child(even) { background: #f5f5f5; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .empty { text-align: center; font-style: italic; }
        .foot { margin-top: 24px; font-size: 10px; color: #666; border-top: 1px solid #ccc; padding-top: 6px; }
        tr { page-break-inside: avoid; break-inside: avoid; }
        thead { display: table-header-group; }
        @page { margin: 1.4cm;<?= count($columns) > 8 ? ' size: A4 landscape;' : '' ?> @bottom-right { content: "Page " counter(page) " of " counter(pages); font-size: 9px; color: #666; } }
        @media print { .toolbar { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="#" onclick="window.close();return false;">Close</a>
    </div>

    <div class="sheet">
        <div class="letterhead">
            <?php foreach ($meta['org_lines'] as $i => $line): ?>
                <div class="<?= $i === count($meta['org_lines']) - 1 ? 'brgy' : 'rep' ?>"><?= esc($line) ?></div>
            <?php endforeach; ?>
        </div>

        <h2 class="report-title"><?= esc($meta['title']) ?></h2>

        <div class="meta-fields">
            <div><span class="label">Generated by:</span><?= esc($meta['generated_by']) ?></div>
            <div><span class="label">Generated on:</span><?= esc($meta['generated_at']) ?></div>
            <div><span class="label">Filters applied:</span><?= esc($meta['filters']) ?></div>
            <?php if (!empty($meta['sorted_by'])): ?>
                <div><span class="label">Sorted by:</span><?= esc($meta['sorted_by']) ?></div>
            <?php endif; ?>
            <div><span class="label">Total records:</span><?= (int) $meta['total'] ?><?= $meta['summary'] !== '' ? ' (' . esc($meta['summary']) . ')' : '' ?></div>
        </div>

        <table>
            <thead>
                <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td class="empty" colspan="<?= count($columns) ?>">No records match the current filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row): ?>
                    <tr><?php foreach ($row as $cell): ?><td><?= esc((string) $cell) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="foot">
            <?= esc(BARANGAY_NAME) ?> Record Management System &bull; Generated <?= esc($meta['generated_at']) ?> by <?= esc($meta['generated_by']) ?>.
        </div>
    </div>

    <script>
        if (!window.__printed) { window.__printed = true; window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); }); }
    </script>
</body>
</html>
    <?php
}
