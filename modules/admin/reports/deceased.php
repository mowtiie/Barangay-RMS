<?php
/**
 * =====================================================================
 * DECEASED RESIDENTS REPORT — modules/admin/reports/deceased.php
 * =====================================================================
 * Residents marked Deceased through Resident Records "weeding"
 * (residency_status = 'Deceased'). A barangay mortality list.
 * Follows the Senior Citizen / Population Report pattern exactly
 * (filters -> single SELECT -> $columns/$rows -> report_meta ->
 * handle_report_export -> on-screen table). Filter: date-of-death range.
 * Role: Barangay Chairman + Barangay Secretary (2.7 operational reports;
 * NOT the Administrator — IT role, no resident PII).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_deceased.view');

// ---------------------------------------------------------------------
// Filters — see includes/report-filters.php.
// ---------------------------------------------------------------------
$deceased_scope = "archive IS NULL AND residency_status = 'Deceased'";
$age_at_death_expr = 'TIMESTAMPDIFF(YEAR, dob, date_of_death)';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $deceased_scope);

$filters = report_filters([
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
]);

$where  = $deceased_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, $age_at_death_expr AS age_at_death, gender, sitio,
            date_of_death, place_of_death, cause_of_death, status_remarks
     FROM resident_records
     WHERE $where
     ORDER BY date_of_death DESC, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

// ---------------------------------------------------------------------
// Export rows — shared by the on-screen table, CSV and print-to-PDF.
// ---------------------------------------------------------------------
$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age at Death', 'Date of Death', 'Place of Death', 'Cause of Death', 'Gender', 'Sitio', 'Remarks'];
$rows = [];
foreach ($residents as $r) {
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

$meta = report_meta(
    'Deceased Residents Report',
    $filters['meta'],
    $total_deceased
);

handle_report_export('deceased-residents-report', $meta, $columns, $rows);

// On-screen pagination — CSV/PDF export above already got every row.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deceased Residents Report — Barangay Balibago RMS</title>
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
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span><span></span><span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_deceased'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <?php render_report_filters('deceased.php', $filters); ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($display_rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No deceased residents match the current filters.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($display_rows as $row): ?>
                                <tr><?php foreach ($row as $cell): ?><td><?= esc((string) $cell) ?></td><?php endforeach; ?></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php render_report_pagination($pagination['page'], $pagination['total_pages']); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
