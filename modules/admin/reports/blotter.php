<?php
/**
 * =====================================================================
 * BLOTTER REPORT — modules/admin/reports/blotter.php
 * =====================================================================
 * Cases (blotters) with status breakdown and date filed.
 * Filter: status dropdown (Scheduled / Active / Settled / All)
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_blotter.view');

// Filters — see includes/report-filters.php.
$filters = report_filters([
    'status' => [
        'type'    => 'select',
        'label'   => 'Status',
        'options' => ['Scheduled', 'Active', 'Settled'],
    ],
    'filed' => [
        'type'   => 'daterange',
        'label'  => 'Date filed',
        'column' => 'date_filed',
    ],
    'party' => [
        'type'    => 'search',
        'label'   => 'Party / title',
        // Two concatenations per party (full name, and first+last
        // skipping the middle name) — same reasoning as Household
        // Records: a plain "juan dela cruz" search shouldn't miss
        // someone whose middle name sits in between.
        'columns' => [
            "CONCAT_WS(' ', blotter_owner_firstname, blotter_owner_midname, blotter_owner_lastname)",
            "CONCAT_WS(' ', blotter_owner_firstname, blotter_owner_lastname)",
            "CONCAT_WS(' ', blotter_to_firstname, blotter_to_midname, blotter_to_lastname)",
            "CONCAT_WS(' ', blotter_to_firstname, blotter_to_lastname)",
            'blotter_title',
        ],
        'placeholder' => 'complainant, complainee, or title',
    ],
]);

$where  = 'archive IS NULL' . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT id,
            blotter_owner_firstname, blotter_owner_midname, blotter_owner_lastname,
            blotter_to_firstname, blotter_to_midname, blotter_to_lastname,
            blotter_title, blotter_desc, status, date_filed
     FROM blotters
     WHERE $where
     ORDER BY date_filed DESC"
);
$stmt->execute($params);
$blotters = $stmt->fetchAll();

$total_count = count($blotters);
$active_count = 0;
$settled_count = 0;
$scheduled_count = 0;
foreach ($blotters as $b) {
    if ($b['status'] === 'Active') $active_count++;
    elseif ($b['status'] === 'Settled') $settled_count++;
    elseif ($b['status'] === 'Scheduled') $scheduled_count++;
}

// Export rows — shared by the on-screen table, CSV and print-to-PDF.
// (The description is kept in full here; the old on-screen 100-char clamp
// was cosmetic and is dropped so screen / CSV / PDF all match.)
$columns = [
    'Complainant First Name', 'Complainant Middle Name', 'Complainant Last Name',
    'Complainee First Name', 'Complainee Middle Name', 'Complainee Last Name',
    'Title', 'Description', 'Status', 'Date Filed',
];
$rows = [];
foreach ($blotters as $b) {
    $rows[] = [
        $b['blotter_owner_firstname'],
        $b['blotter_owner_midname'] ?? '',
        $b['blotter_owner_lastname'] ?? '',
        $b['blotter_to_firstname'],
        $b['blotter_to_midname'] ?? '',
        $b['blotter_to_lastname'] ?? '',
        $b['blotter_title'] ?? '',
        $b['blotter_desc'] ?? '',
        $b['status'] ?? '',
        format_date($b['date_filed']),
    ];
}

$meta = report_meta(
    'Blotter Report',
    $filters['meta'],
    $total_count,
    'Active: ' . $active_count . ' · Settled: ' . $settled_count . ' · Scheduled: ' . $scheduled_count
);

handle_report_export('blotter-report', $meta, $columns, $rows);

// On-screen pagination — CSV/PDF export above already got every row.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blotter Report — Barangay Balibago RMS</title>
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
            <button class="hamburger" aria-label="Toggle menu"><span></span><span></span><span></span></button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_blotter'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <?php render_report_filters('blotter.php', $filters); ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($display_rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No cases found.</td></tr>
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
