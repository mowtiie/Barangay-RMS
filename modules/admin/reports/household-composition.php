<?php
/**
 * =====================================================================
 * HOUSEHOLD COMPOSITION REPORT  modules/admin/reports/household-composition.php
 * =====================================================================
 * Page 2 of the barangay's "Data of Household" form: households without a
 * mother or female guardian, split by children and a male companion. It is
 * COUNTED from the roster (position in the family, gender, household), see
 * includes/household-composition.php for the exact definitions.
 *
 * Two layouts of the same numbers:
 *   By sitio        one row per sitio plus a barangay total (the form)
 *   Each household  one row per household, so staff can see WHICH
 *                   households make up each count
 *
 * Opens on "By sitio". The total row shows on screen and on the printout; the
 * "data only" CSV stays free of it so it opens cleanly in a spreadsheet.
 * Permission: report_household_composition.view (Chairman, Secretary and BHW
 * by default; not the System Administrator).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/household-composition.php';

require_permission('report_household_composition.view');

$layout = ($_GET['layout'] ?? '') === 'households' ? 'households' : 'sitio';

$sitio_options = report_distinct_options($pdo, 'households', 'sitio', 'archive IS NULL');

$filters = report_filters([
    'sitio' => [
        'type'    => 'select',
        'label'   => 'Sitio / Purok',
        'options' => $sitio_options,
        'column'  => 'h.sitio',
    ],
]);

$households = household_composition_households($pdo, $filters['sql'], $filters['params']);

$labels = household_composition_columns();
$category_keys = ['no_female_guardian', 'no_female_guardian_girls', 'no_female_guardian_girls_companion', 'no_female_guardian_boys', 'no_female_guardian_boys_companion'];

$total = household_composition_empty_tally();
$total_members = 0;
foreach ($households as $h) {
    $total = household_composition_add($total, $h);
    $total_members += (int) $h['members'];
}

if ($layout === 'sitio') {
    $by_sitio = [];
    foreach ($households as $h) {
        $name = $h['sitio'] !== null && $h['sitio'] !== '' ? $h['sitio'] : '(No sitio)';
        $by_sitio[$name] = household_composition_add($by_sitio[$name] ?? household_composition_empty_tally(), $h);
    }
    $columns = array_merge(['Sitio / Purok'], array_values($labels));
    $rows = [];
    foreach ($by_sitio as $name => $t) {
        $rows[] = array_merge([$name], array_map(fn ($k) => (string) $t[$k], array_keys($labels)));
    }
    $total_row = array_merge(['Total'], array_map(fn ($k) => (string) $total[$k], array_keys($labels)));
    $noun = ['sitio', 'sitios'];
} else {
    $columns = array_merge(
        ['Household No.', 'Sitio / Purok', 'Address', 'Members', 'Families'],
        array_map(fn ($k) => $labels[$k], $category_keys),
        ['Positions Recorded']
    );
    $rows = [];
    foreach ($households as $h) {
        $f = household_composition_flags($h);
        $rows[] = array_merge(
            [$h['household_number'], $h['sitio'] ?? '', $h['address'] ?? '', (string) (int) $h['members'], (string) (int) $h['families']],
            array_map(fn ($k) => $f['classified'] ? (string) $f[$k] : '', $category_keys),
            [$f['classified'] ? 'Yes' : 'No']
        );
    }
    $total_row = array_merge(
        ['Total', '', '', (string) $total_members, (string) $total['families']],
        array_map(fn ($k) => (string) $total[$k], $category_keys),
        [$total['unclassified'] ? $total['unclassified'] . ' not yet classified' : 'All']
    );
    $noun = ['household', 'households'];
}

$summary = 'Households: ' . $total['households']
    . ' · Without mother or female guardian: ' . $total['no_female_guardian']
    . ' · Families: ' . $total['families']
    . ($total['unclassified'] ? ' · Not yet classified: ' . $total['unclassified'] : '');

$view = report_view($columns, $rows);

$meta = report_meta('Household Composition Report', $filters['meta'], count($rows), $summary);

// The printout carries the total row; the CSVs do not (spreadsheet-friendly).
$print = report_print_view($view);
$print['rows'][] = $total_row;
handle_report_export('household-composition-report', $meta, $columns, $view['rows'], $print);

$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];

/** A link to the other layout that keeps the current filters. */
function household_composition_layout_href(string $layout): string
{
    $q = $_GET;
    unset($q['page'], $q['sort'], $q['dir'], $q['export']);
    $q['layout'] = $layout;
    return '?' . http_build_query($q);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Composition Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .report-table tfoot th { text-align: left; font-weight: 700; border-top: 2px solid currentColor; }
    </style>
    <style media="print">
        .navbar, .sidebar, .hamburger, .report-toolbar, .report-actions, .no-print { display: none !important; }
        body { background: #fff !important; }
        .admin-container, .admin-layout, .main-content { display: block !important; padding: 0 !important; margin: 0 !important; background: #fff !important; overflow: visible !important; }
        .table-container { overflow: visible !important; }
        table { box-shadow: none !important; font-size: 11px; border: 1px solid #000; }
        thead { background: #e5e7eb !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        th { color: #000 !important; }
        tbody tr:nth-child(odd) { background: #f5f5f5 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        @page { margin: 1.5cm; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_household_composition'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => $noun]); ?>
                <div class="report-actions no-print">
                    <?php render_report_export_buttons(); ?>
                    <a href="<?= esc(household_composition_layout_href('sitio')) ?>" class="btn <?= $layout === 'sitio' ? 'btn-primary' : 'btn-secondary' ?>" <?= $layout === 'sitio' ? 'aria-current="page"' : '' ?>>By sitio</a>
                    <a href="<?= esc(household_composition_layout_href('households')) ?>" class="btn <?= $layout === 'households' ? 'btn-primary' : 'btn-secondary' ?>" <?= $layout === 'households' ? 'aria-current="page"' : '' ?>>Each household</a>
                </div>

                <?php if ($total['unclassified'] > 0): ?>
                    <div class="alert alert-info no-print">
                        <?= (int) $total['unclassified'] ?> household<?= $total['unclassified'] === 1 ? ' has' : 's have' ?> no one with a
                        position in the family recorded yet, so <?= $total['unclassified'] === 1 ? 'it is' : 'they are' ?> counted in the total
                        but not in the other columns. Set the Position in Resident Records or when surveying; choose
                        &ldquo;Each household&rdquo; to see which ones.
                    </div>
                <?php endif; ?>

                <?php render_report_filters('household-composition.php', $filters); ?>

                <?php render_report_table($view, $display_rows, $meta, 'No households match the current filters.', [], $total_row); ?>

                <?php render_report_pagination($pagination); ?>

                <p class="text-muted no-print"><small>
                    Counted from the household roster. A mother or female guardian is a female member whose position is Head, Spouse or Partner;
                    children are the Son and Daughter members; a male companion is a male Partner. A household with both sons and daughters counts in both
                    children columns. Only active residents are counted.
                </small></p>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
