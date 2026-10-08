<?php
/**
 * =====================================================================
 * GENDER LIST REPORT  modules/admin/reports/gender.php
 * =====================================================================
 * Residents filtered by gender (Male / Female), with subtotals for each.
 * Follows the Population Report pattern exactly (same filters/layout/print).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';   // employment / education / sector filters

require_permission('report_gender.view');

// Filters  see includes/report-filters.php. Weeded residents excluded
// (see population.php).
$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);

$filters = report_filters([
    'name' => report_name_search_filter(),
    'gender' => [
        'type'    => 'select',
        'label'   => 'Gender',
        'options' => ['Male', 'Female'],
    ],
    'sitio' => [
        'type'    => 'select',
        'label'   => 'Sitio / Purok',
        'options' => $sitio_options,
    ],
    'civil_status' => [
        'type'    => 'select',
        'label'   => 'Civil Status',
        'options' => ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'],
    ],
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
    'age_group' => report_age_band_filter($age_expr),
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status,
            email, contact_no, house_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY gender, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$male_count = 0;
$female_count = 0;
foreach ($residents as $r) {
    if ($r['gender'] === 'Male') {
        $male_count++;
    } elseif ($r['gender'] === 'Female') {
        $female_count++;
    }
}

// Export rows  shared by the on-screen table, CSV and print-to-PDF.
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

// On-screen view: names merged, optional columns hidden, ?sort applied (includes/report-view.php).
// $view['rows'] keeps every export column in the chosen sort order.
$view = report_view($columns, $rows, ['merge' => ['Name' => ['Last Name', 'First Name', 'Middle Name']], 'optional' => ['Email'], 'ids' => $ids]);

$meta = report_meta(
    'Gender List Report',
    $filters['meta'],
    count($rows),
    'Male: ' . $male_count . ' · Female: ' . $female_count
);

handle_report_export('gender-list-report', $meta, $columns, $view['rows'], report_print_view($view));

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gender List Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
            <?php render_admin_sidebar('report_gender'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => ['resident', 'residents']]); ?>
                <div class="report-actions no-print">
                    <?php render_report_export_buttons(); ?>
                    <?php render_report_columns_picker($view); ?>
                </div>

                <?php render_report_filters('gender.php', $filters); ?>

                <?php render_report_table($view, $display_rows, $meta, 'No residents match the current filters.', report_resident_link($view, $pagination)); ?>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
