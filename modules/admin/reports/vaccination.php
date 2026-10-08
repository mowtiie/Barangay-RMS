<?php
/**
 * =====================================================================
 * VACCINATION REPORT  modules/admin/reports/vaccination.php
 * =====================================================================
 * Active residents by vaccination status (vaccinated / partially /
 * not vaccinated / not recorded), with a count for each. Follows the
 * Voter Status Report pattern. 2026-10: the vaccinated / unvaccinated list
 * the paper promised the DILG, PNP and DSWD could ask for.
 *
 * vaccination_status is the INT already on resident_records (0 none,
 * 1 partial, 2 full, 3 full + booster, NULL not recorded), see
 * VACCINATION_LABELS in includes/census-fields.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';

require_permission('report_vaccination.view');

$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);

$filters = report_filters([
    'vaccination' => [
        'type'   => 'choice',
        'label'  => 'Vaccination',
        'map'    => [
            'vaccinated'     => 'vaccination_status >= 2',
            'partial'        => 'vaccination_status = 1',
            'not_vaccinated' => 'vaccination_status = 0',
            'unrecorded'     => 'vaccination_status IS NULL',
        ],
        'labels' => [
            'vaccinated'     => 'Fully vaccinated (with or without booster)',
            'partial'        => 'Partially vaccinated',
            'not_vaccinated' => 'Not vaccinated',
            'unrecorded'     => 'Not recorded',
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
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, $age_expr AS age, gender, sitio, contact_no, vaccination_status
     FROM resident_records
     WHERE $where
     ORDER BY vaccination_status IS NULL, vaccination_status DESC, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$counts = ['full' => 0, 'partial' => 0, 'none' => 0, 'unrecorded' => 0];
foreach ($residents as $r) {
    if ($r['vaccination_status'] === null) {
        $counts['unrecorded']++;
    } elseif ((int) $r['vaccination_status'] >= 2) {
        $counts['full']++;
    } elseif ((int) $r['vaccination_status'] === 1) {
        $counts['partial']++;
    } else {
        $counts['none']++;
    }
}
$summary = 'Fully vaccinated: ' . $counts['full'] . ' · Partially: ' . $counts['partial']
         . ' · Not vaccinated: ' . $counts['none'] . ' · Not recorded: ' . $counts['unrecorded'];

$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age', 'Gender', 'Sitio', 'Contact Number', 'Vaccination Status'];
$rows = [];
foreach ($residents as $r) {
    $rows[] = [
        $r['firstname'],
        $r['midname'] ?? '',
        $r['lastname'],
        format_date($r['dob']),
        $r['age'] === null ? '' : (string) $r['age'],
        $r['gender'] ?? '',
        $r['sitio'] ?? '',
        $r['contact_no'] ?? '',
        $r['vaccination_status'] === null ? 'Not recorded' : (VACCINATION_LABELS[(int) $r['vaccination_status']] ?? 'Not recorded'),
    ];
}

$meta = report_meta('Vaccination Report', $filters['meta'], count($rows), $summary);

handle_report_export('vaccination-report', $meta, $columns, $rows);

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vaccination Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
            <?php render_admin_sidebar('report_vaccination'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <?php render_report_filters('vaccination.php', $filters); ?>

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
