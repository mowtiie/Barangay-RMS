<?php
/**
 * =====================================================================
 * EDUCATIONAL ATTAINMENT REPORT  modules/admin/reports/education.php
 * =====================================================================
 * Active residents with their highest educational attainment, the list the
 * barangay hands to ALS (the Alternative Learning System, DepEd) so its
 * teachers can decide who to enrol. The barangay does NOT decide who is
 * out of school (docs/plans/CENSUS_FIELDS_PLAN.md 7.2): it supplies accurate
 * attainment, and ALS takes it from there.
 *
 * Deliberately minimal columns (RA 10173, data minimisation): name, age,
 * education, sitio and contact number. No date of birth, address or ID.
 * Sharing the list with ALS / DepEd is sharing personal data with a third
 * party: the Chairman or Secretary decides who receives it, and every export
 * is logged to the Audit Trail by handle_report_export().
 *
 * Option list: EDUCATION_LEVELS (and the older, unsplit EDUCATION_LEGACY
 * values) in includes/census-fields.php. Permission:
 * report_education.view (Chairman, Secretary, BHW; not the Administrator).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';

require_permission('report_education.view');

$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);

$level_order = array_merge(EDUCATION_LEVELS, EDUCATION_LEGACY);   // compile-time constants, never user input

$level_map = [];
$level_labels = [];
foreach ($level_order as $level) {
    $level_map[$level] = "educational_attainment = '" . $level . "'";
    $level_labels[$level] = in_array($level, EDUCATION_LEGACY, true) ? $level . ' (older entry)' : $level;
}
$level_map['unrecorded'] = 'educational_attainment IS NULL';
$level_labels['unrecorded'] = 'Not recorded';

$filters = report_filters([
    'name' => report_name_search_filter(),
    'education' => [
        'type'   => 'choice',
        'label'  => 'Education',
        'map'    => $level_map,
        'labels' => $level_labels,
    ],
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
    'age_group' => report_age_band_filter($age_expr),
    'sitio' => [
        'type'    => 'select',
        'label'   => 'Sitio / Purok',
        'options' => $sitio_options,
    ],
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

// Least schooling first, so the people ALS most often looks for lead the list; not recorded last.
$field_list = "'" . implode("','", $level_order) . "'";
$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, $age_expr AS age, educational_attainment, sitio, contact_no
     FROM resident_records
     WHERE $where
     ORDER BY educational_attainment IS NULL, FIELD(educational_attainment, $field_list), lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$by_level = [];
foreach ($residents as $r) {
    $k = $r['educational_attainment'] ?? 'Not recorded';
    $by_level[$k] = ($by_level[$k] ?? 0) + 1;
}
$bits = [];
foreach (array_merge($level_order, ['Not recorded']) as $level) {
    if (isset($by_level[$level])) {
        $bits[] = $level . ': ' . $by_level[$level];
    }
}
$summary = $bits ? implode(' · ', $bits) : 'No residents match.';

$columns = ['First Name', 'Middle Name', 'Last Name', 'Age', 'Highest Educational Attainment', 'Sitio', 'Contact Number'];
$rows = [];
$ids = [];   // resident id behind each row: lets the Name column link to the record
foreach ($residents as $r) {
    $ids[] = (int) $r['id'];
    $rows[] = [
        $r['firstname'],
        $r['midname'] ?? '',
        $r['lastname'],
        $r['age'] === null ? '' : (string) $r['age'],
        $r['educational_attainment'] ?? 'Not recorded',
        $r['sitio'] ?? '',
        $r['contact_no'] ?? '',
    ];
}

// On-screen view: names merged, ?sort applied (includes/report-view.php).
$view = report_view($columns, $rows, ['merge' => ['Name' => ['Last Name', 'First Name', 'Middle Name']], 'ids' => $ids]);

$meta = report_meta('Educational Attainment Report', $filters['meta'], count($rows), $summary);

handle_report_export('educational-attainment-report', $meta, $columns, $view['rows'], report_print_view($view));

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Educational Attainment Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
            <?php render_admin_sidebar('report_education'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => ['resident', 'residents']]); ?>
                <div class="report-actions no-print">
                    <?php render_report_export_buttons(); ?>
                </div>

                <div class="alert alert-info no-print">
                    This list holds residents' names and contact numbers. Share it with ALS or DepEd only when the Chairman or Secretary
                    has agreed to, and only the rows ALS needs (use the filters). Every export is recorded in the Audit Trail.
                </div>

                <?php render_report_filters('education.php', $filters); ?>

                <?php render_report_table($view, $display_rows, $meta, 'No residents match the current filters.', report_resident_link($view, $pagination)); ?>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
