<?php
/**
 * =====================================================================
 * EMPLOYMENT REPORT  modules/admin/reports/employment.php
 * =====================================================================
 * Active residents by employment status, with a count for each status.
 * Opens on the Unemployed list (the actionable subset, same convention as
 * the other list pages); choose "All" to see everybody. 2026-10: the
 * unemployed list the paper promised. Follows the Voter Status Report
 * pattern.
 *
 * employment_status is the column added by scripts/migrate-census-fields.php
 * (option list: EMPLOYMENT_STATUSES in includes/census-fields.php). Students,
 * retirees and homemakers are NOT counted as unemployed; residents whose
 * status was never recorded are shown as "Not recorded".
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';

require_permission('report_employment.view');

// First visit: show the unemployed list. A submitted filter form always
// carries the key (empty = All), so choosing "All" is respected.
if (!isset($_GET['employment'])) {
    $_GET['employment'] = 'Unemployed';
}

$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);

$status_map = [];
$status_labels = [];
foreach (EMPLOYMENT_STATUSES as $s) {
    $status_map[$s] = "employment_status = '" . $s . "'";   // compile-time constants from EMPLOYMENT_STATUSES, never user input
    $status_labels[$s] = $s;
}
$status_map['unrecorded'] = 'employment_status IS NULL';
$status_labels['unrecorded'] = 'Not recorded';

$filters = report_filters([
    'employment' => [
        'type'   => 'choice',
        'label'  => 'Employment status',
        'map'    => $status_map,
        'labels' => $status_labels,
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
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status, sitio,
            contact_no, occupation, employment_status, educational_attainment
     FROM resident_records
     WHERE $where
     ORDER BY employment_status IS NULL, employment_status, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$by_status = [];
foreach ($residents as $r) {
    $k = $r['employment_status'] ?? 'Not recorded';
    $by_status[$k] = ($by_status[$k] ?? 0) + 1;
}
$bits = [];
foreach (array_merge(EMPLOYMENT_STATUSES, ['Not recorded']) as $s) {
    if (isset($by_status[$s])) {
        $bits[] = $s . ': ' . $by_status[$s];
    }
}
$summary = $bits ? implode(' · ', $bits) : 'No residents match.';

$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age', 'Gender', 'Civil Status', 'Sitio', 'Contact Number', 'Occupation', 'Employment Status', 'Education'];
$rows = [];
foreach ($residents as $r) {
    $rows[] = [
        $r['firstname'],
        $r['midname'] ?? '',
        $r['lastname'],
        format_date($r['dob']),
        $r['age'] === null ? '' : (string) $r['age'],
        $r['gender'] ?? '',
        $r['civil_status'] ?? '',
        $r['sitio'] ?? '',
        $r['contact_no'] ?? '',
        $r['occupation'] ?? '',
        $r['employment_status'] ?? 'Not recorded',
        $r['educational_attainment'] ?? '',
    ];
}

$meta = report_meta('Employment Report', $filters['meta'], count($rows), $summary);

handle_report_export('employment-report', $meta, $columns, $rows);

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employment Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
            <?php render_admin_sidebar('report_employment'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <?php render_report_filters('employment.php', $filters); ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($display_rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No residents match the current filter.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($display_rows as $row): ?>
                                <tr><?php foreach ($row as $cell): ?><td><?= esc((string) $cell) ?></td><?php endforeach; ?></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
