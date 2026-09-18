<?php
/**
 * =====================================================================
 * POPULATION REPORT — modules/admin/reports/population.php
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
 * filtered view is a shareable, bookmarkable, printable URL — and the
 * CSV / PDF export links just carry those same GET params.
 *
 * Role check: System Administrator, Barangay Secretary, Barangay
 * Chairman (MODULE_SPEC.md 2.7 — all reports except Audit Trail).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_population.view');

// ---------------------------------------------------------------------
// Filters — see includes/report-filters.php. residency_status = 'Active'
// excludes weeded residents (deceased / moved out): a population report
// is the CURRENT population.
// ---------------------------------------------------------------------
$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);

$filters = report_filters([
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
        // Fixed list — the same set the resident form uses.
        'options' => ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'],
    ],
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
    'voter_status' => [
        'type'    => 'select',
        'label'   => 'Voter Status',
        'options' => ['Voter', 'Non-Voter'],
    ],
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status,
            email, contact_no, house_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

// ---------------------------------------------------------------------
// Export rows — one flat, already-formatted array per row, shared by the
// on-screen table, the CSV download and the print-to-PDF page.
// ---------------------------------------------------------------------
$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age', 'Gender', 'Civil Status', 'Email', 'Contact Number', 'House No.', 'Voter Status'];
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
        $r['email'] ?? '',
        $r['contact_no'] ?? '',
        $r['house_no'] ?? '',
        $r['voter_status'] ?? '',
    ];
}
$total_residents = count($rows);

$meta = report_meta(
    'Population Report',
    $filters['meta'],
    $total_residents
);

// No-op unless ?export=csv|pdf — must run before any output.
handle_report_export('population-report', $meta, $columns, $rows);

// On-screen pagination — CSV/PDF export above already got every row.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Population Report — Barangay Balibago RMS</title>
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
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_population'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <!-- FILTERS (hidden in print) -->
                <?php render_report_filters('population.php', $filters); ?>

                <!-- REPORT TABLE -->
                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($display_rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No residents match the current filters.</td></tr>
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
