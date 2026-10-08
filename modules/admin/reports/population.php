<?php
/**
 * =====================================================================
 * POPULATION REPORT  modules/admin/reports/population.php
 * =====================================================================
 * REFERENCE PATTERN for every report in module 2.7. Later reports
 * (Gender List, Voter Status, Senior Citizen, Blotter, Audit Trail) copy
 * this file's structure: role check -> read filters from GET -> single
 * SELECT with archive IS NULL -> build $columns + $rows (flat, formatted)
 * -> report_meta() -> handle_report_export() (CSV / print-to-PDF, no-op
 * unless ?export=) -> the on-screen table (driven by the same
 * $columns/$rows). Export lives in includes/report-export.php.
 *
 * The on-screen letterhead/metadata panel was removed 2026-09-10; the
 * letterhead + who/when/filters/totals block is now export-only.
 * $meta is still built on every report page for those exports.
 *
 * READ-ONLY. No add/edit/archive. Filters are GET parameters so a
 * filtered view is a shareable, bookmarkable, printable URL  and the
 * CSV / PDF export links just carry those same GET params.
 *
 * Role check: System Administrator, Barangay Secretary, Barangay
 * Chairman (MODULE_SPEC.md 2.7  all reports except Audit Trail).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';   // employment / education / sector filters

require_permission('report_population.view');

// ---------------------------------------------------------------------
// Filters  see includes/report-filters.php. residency_status = 'Active'
// excludes weeded residents (deceased / moved out): a population report
// is the CURRENT population.
// ---------------------------------------------------------------------
$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);

$filters = report_filters([
    'name' => report_name_search_filter(),
    'sitio' => [
        'type'    => 'select',
        'label'   => 'Sitio / Purok',
        'options' => $sitio_options,
    ],
    'gender' => [
        'type'    => 'select',
        'label'   => 'Gender',
        'options' => ['Male', 'Female'],
    ],
    'civil_status' => [
        'type'    => 'select',
        'label'   => 'Civil Status',
        // Fixed list  the same set the resident form uses.
        'options' => ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'],
    ],
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
    'voter_status' => [
        'type'   => 'choice',
        'label'  => 'Voter Status',
        // The forms and the survey save 'Registered' / 'Not Registered'; older rows and the
        // seeder used 'Voter' / 'Non-Voter'. Both spellings count (2026-10 fix).
        'map'    => [
            'Voter'     => "voter_status IN ('Voter', 'Registered')",
            'Non-Voter' => "voter_status IN ('Non-Voter', 'Not Registered')",
        ],
        'labels' => ['Voter' => 'Voter (Registered)', 'Non-Voter' => 'Non-Voter (Not Registered)'],
    ],
    'age_group' => report_age_band_filter($age_expr),
    'employment' => census_employment_filter(),
    'educational_attainment' => census_education_filter(),
    'sector' => census_sector_filter(),
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status,
            email, contact_no, house_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

// ---------------------------------------------------------------------
// Export rows  one flat, already-formatted array per row, shared by the
// on-screen table, the CSV download and the print-to-PDF page.
// ---------------------------------------------------------------------
$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age', 'Gender', 'Civil Status', 'Email', 'Contact Number', 'House No.', 'Voter Status'];
$rows = [];
$ids = [];   // resident id behind each row: lets the Name column link to the record
foreach ($residents as $r) {
    $ids[] = (int) $r['id'];
    $rows[] = [
        $r['firstname'],
        $r['midname'] ?? '',
        $r['lastname'],
        format_date($r['dob']),
        $r['age'] === null ? '' : (string) $r['age'],
        $r['gender'] ?? '',
        $r['civil_status'] ?? '',
        $r['email'] ?? '',
        $r['contact_no'] ?? '',
        $r['house_no'] ?? '',
        $r['voter_status'] ?? '',
    ];
}
$total_residents = count($rows);

// On-screen view: names merged, optional columns hidden, ?sort applied (includes/report-view.php).
// $view['rows'] keeps every export column in the chosen sort order.
$view = report_view($columns, $rows, ['merge' => ['Name' => ['Last Name', 'First Name', 'Middle Name']], 'optional' => ['Email'], 'ids' => $ids]);

$meta = report_meta(
    'Population Report',
    $filters['meta'],
    $total_residents
);

// No-op unless ?export=csv|pdf  must run before any output.
handle_report_export('population-report', $meta, $columns, $view['rows'], report_print_view($view));

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Population Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">

    <!-- =================================================================
       PRINT LAYOUT
       Hides the app chrome (navbar, sidebar, filter controls, action
       buttons) so only the summary line + table print.
       ================================================================= -->
    <style media="print">
        .navbar,
        .sidebar,
        .hamburger,
        .report-toolbar,
        .report-actions,
        .no-print {
            display: none !important;
        }
        body {
            background: #fff !important;
        }
        .admin-container,
        .admin-layout,
        .main-content {
            display: block !important;
            padding: 0 !important;
            margin: 0 !important;
            background: #fff !important;
            overflow: visible !important;
        }
        .table-container {
            overflow: visible !important;
        }
        table {
            box-shadow: none !important;
            font-size: 11px;
            border: 1px solid #000;
        }
        thead {
            background: #e5e7eb !important;
            color: #000 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        th {
            color: #000 !important;
        }
        tbody tr:nth-child(odd) {
            background: #f5f5f5 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        @page {
            margin: 1.5cm;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_population'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => ['resident', 'residents']]); ?>
                <div class="report-actions no-print">
                    <?php render_report_export_buttons(); ?>
                    <?php render_report_columns_picker($view); ?>
                </div>

                <!-- FILTERS (hidden in print) -->
                <?php render_report_filters('population.php', $filters); ?>

                <!-- REPORT TABLE -->
                <?php render_report_table($view, $display_rows, $meta, 'No residents match the current filters.', report_resident_link($view, $pagination)); ?>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
