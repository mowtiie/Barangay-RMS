<?php
/**
 * =====================================================================
 * VOTER STATUS REPORT  modules/admin/reports/voter-status.php
 * =====================================================================
 * Residents filtered by voter registration status (Registered / Not Registered),
 * with subtotals for each. Follows the Population Report pattern.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';   // employment / education / sector filters

require_permission('report_voter.view');

// Base scope: the current population (weeded residents excluded  see
// population.php). Every filter below narrows within this.
$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options    = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);
$precinct_options = report_distinct_options($pdo, 'resident_records', 'precinct_no', $active_scope);

$filters = report_filters([
    'name' => report_name_search_filter(),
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
    'precinct_no' => [
        'type'    => 'select',
        'label'   => 'Precinct No.',
        'options' => $precinct_options,
    ],
    'sitio' => [
        'type'    => 'select',
        'label'   => 'Sitio / Purok',
        'options' => $sitio_options,
    ],
    'age' => [
        'type'   => 'range',
        'label'  => 'Age',
        'column' => $age_expr,
    ],
    'eligible_unregistered' => [
        'type'  => 'flag',
        'label' => 'Eligible & not yet registered',
        'sql'   => "$age_expr >= 18 AND (voter_status IS NULL OR voter_status NOT IN ('Voter', 'Registered'))",
    ],
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT id, firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status,
            email, contact_no, precinct_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY voter_status DESC, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$voter_count = 0;
$non_voter_count = 0;
$unencoded_count = 0;
$voters_by_precinct = [];
foreach ($residents as $r) {
    if (in_array($r['voter_status'], ['Voter', 'Registered'], true)) {
        $voter_count++;
        $p = trim((string) $r['precinct_no']) !== '' ? $r['precinct_no'] : '(no precinct)';
        $voters_by_precinct[$p] = ($voters_by_precinct[$p] ?? 0) + 1;
    } elseif (in_array($r['voter_status'], ['Non-Voter', 'Not Registered'], true)) {
        $non_voter_count++;
    } else {
        $unencoded_count++;
    }
}
ksort($voters_by_precinct);

$summary = 'Voters: ' . $voter_count . ' · Non-Voters: ' . $non_voter_count;
if ($unencoded_count > 0) {
    $summary .= ' · Not encoded: ' . $unencoded_count;
}
// Per-precinct registered-voter subtotals, when the list spans a few
// precincts (skip when one is filtered in, or when there are so many the
// line would be unreadable).
if (empty($filters['values']['precinct_no']) && count($voters_by_precinct) > 1 && count($voters_by_precinct) <= 12) {
    $bits = [];
    foreach ($voters_by_precinct as $p => $n) {
        $bits[] = $p . ': ' . $n;
    }
    $summary .= '  |  Voters by precinct  ' . implode(', ', $bits);
}

// Export rows  shared by the on-screen table, CSV and print-to-PDF.
$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age', 'Gender', 'Civil Status', 'Email', 'Contact Number', 'Precinct No.', 'Voter Status'];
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
        $r['precinct_no'] ?? '',
        $r['voter_status'] ?? '',
    ];
}

// On-screen view: names merged, optional columns hidden, ?sort applied (includes/report-view.php).
// $view['rows'] keeps every export column in the chosen sort order.
$view = report_view($columns, $rows, ['merge' => ['Name' => ['Last Name', 'First Name', 'Middle Name']], 'optional' => ['Email'], 'ids' => $ids]);

$meta = report_meta(
    'Voter Status Report',
    $filters['meta'],
    count($rows),
    $summary
);

handle_report_export('voter-status-report', $meta, $columns, $view['rows'], report_print_view($view));

// On-screen pagination  CSV/PDF export above already got every row.
$pagination = report_paginate($view['screen_rows']);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter Status Report | <?= esc(BARANGAY_NAME) ?> RMS</title>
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
            <?php render_admin_sidebar('report_voter'); ?>

            <div class="main-content">
                <?php render_report_header($meta, $filters, ['noun' => ['resident', 'residents']]); ?>
                <div class="report-actions no-print">
                    <?php render_report_export_buttons(); ?>
                    <?php render_report_columns_picker($view); ?>
                </div>

                <?php render_report_filters('voter-status.php', $filters); ?>

                <?php render_report_table($view, $display_rows, $meta, 'No residents match the current filters.', report_resident_link($view, $pagination)); ?>

                <?php render_report_pagination($pagination); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
