<?php
/**
 * =====================================================================
 * DECEASED RESIDENTS REPORT  modules/admin/reports/deceased.php
 * =====================================================================
 * Residents marked Deceased through Resident Records "weeding"
 * (residency_status = 'Deceased'). A barangay mortality list.
 * Follows the Senior Citizen / Population Report pattern exactly
 * (filters -> single SELECT -> $columns/$rows -> report_meta ->
 * handle_report_export -> on-screen table). Filter: date-of-death range.
 * Role: Barangay Chairman + Barangay Secretary (2.7 operational reports;
 * NOT the Administrator  IT role, no resident PII).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';   // employment / education / sector filters

require_permission('report_deceased.view');

// ---------------------------------------------------------------------
// Filters  see includes/report-filters.php.
// ---------------------------------------------------------------------
$deceased_scope = "archive IS NULL AND residency_status = 'Deceased'";
$age_at_death_expr = 'TIMESTAMPDIFF(YEAR, dob, date_of_death)';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $deceased_scope);

$filters = report_filters([
    'name' => report_name_search_filter(),
    'dod' => [
        'type'   => 'daterange',
        'label'  => 'Date of death',
        'column' => 'date_of_death',
    ],
    'period' => [
        'type'   => 'choice',
        'label'  => 'Period',
        'map'    => [
            'this_year' => 'YEAR(date_of_death) = YEAR(CURDATE())',
            'last_year' => 'YEAR(date_of_death) = YEAR(CURDATE()) - 1',
        ],
        'labels' => [
            'this_year' => 'This year',
            'last_year' => 'Last year',
        ],
    ],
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
    'age_at_death' => [
        'type'   => 'range',
        'label'  => 'Age at death',
        'column' => $age_at_death_expr,
    ],
    'cause_of_death' => ['type' => 'search', 'label' => 'Cause of death', 'placeholder' => 'e.g. heart', 'columns' => ['cause_of_death']],
]);

$where  = $deceased_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, $age_at_death_expr AS age_at_death, gender, sitio,
            date_of_death, place_of_death, cause_of_death, status_remarks
     FROM resident_records
     WHERE $where
     ORDER BY date_of_death DESC, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

// ---------------------------------------------------------------------
// Export rows  shared by the on-screen table, CSV and print-to-PDF.
// ---------------------------------------------------------------------
$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age at Death', 'Date of Death', 'Place of Death', 'Cause of Death', 'Gender', 'Sitio', 'Remarks'];
$rows = [];
$ids = [];   // resident id behind each row: lets the Name column link to the record
foreach ($residents as $r) {
    $ids[] = (int) $r['id'];
    $rows[] = [
        $r['firstname'],
        $r['midname'] ?? '',
        $r['lastname'],
        format_date($r['dob']),
        $r['age_at_death'] === null ? '' : (string) $r['age_at_death'],
        format_date($r['date_of_death']),
        $r['place_of_death'] ?? '',
        $r['cause_of_death'] ?? '',
        $r['gender'] ?? '',
        $r['sitio'] ?? '',
        $r['status_remarks'] ?? '',
    ];
}

$total_deceased = count($rows);

// On-screen view: names merged, optional columns hidden, ?sort applied (includes/report-view.php).
// $view['rows'] keeps every export column in the chosen sort order.
$view = report_view($columns, $rows, ['merge' => ['Name' => ['Last Name', 'First Name', 'Middle Name']], 'optional' => [], 'ids' => $ids]);

$meta = report_meta(
    'Deceased Residents Report',
    $filters['meta'],
    $total_deceased
);

handle_report_export('deceased-residents-report', $meta, $columns, $view['rows'], report_print_view($view));

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deceased Residents Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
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
            <?php render_admin_sidebar('report_deceased'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => ['resident', 'residents']]); ?>
                <div class="report-actions no-print">
                    <?php render_report_export_buttons(); ?>
                    <?php render_report_columns_picker($view); ?>
                </div>

                <?php render_report_filters('deceased.php', $filters); ?>

                <?php render_report_table($view, $display_rows, $meta, 'No deceased residents match the current filters.', report_resident_link($view, $pagination)); ?>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
