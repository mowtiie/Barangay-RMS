<?php
/**
 * =====================================================================
 * VOTER STATUS REPORT — modules/admin/reports/voter-status.php
 * =====================================================================
 * Residents filtered by voter registration status (Registered / Not Registered),
 * with subtotals for each. Follows the Population Report pattern.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_voter.view');

// Base scope: the current population (weeded residents excluded — see
// population.php). Every filter below narrows within this.
$active_scope = "archive IS NULL AND residency_status = 'Active'";
$age_expr = 'TIMESTAMPDIFF(YEAR, dob, CURDATE())';

$sitio_options    = report_distinct_options($pdo, 'resident_records', 'sitio', $active_scope);
$precinct_options = report_distinct_options($pdo, 'resident_records', 'precinct_no', $active_scope);

$filters = report_filters([
    'voter_status' => [
        'type'    => 'select',
        'label'   => 'Voter Status',
        'options' => ['Voter', 'Non-Voter'],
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
        'sql'   => "$age_expr >= 18 AND (voter_status IS NULL OR voter_status <> 'Voter')",
    ],
]);

$where  = $active_scope . $filters['sql'];
$params = $filters['params'];

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, $age_expr AS age, gender, civil_status,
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
    if ($r['voter_status'] === 'Voter') {
        $voter_count++;
        $p = trim((string) $r['precinct_no']) !== '' ? $r['precinct_no'] : '(no precinct)';
        $voters_by_precinct[$p] = ($voters_by_precinct[$p] ?? 0) + 1;
    } elseif ($r['voter_status'] === 'Non-Voter') {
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
    $summary .= '  |  Voters by precinct — ' . implode(', ', $bits);
}

// Export rows — shared by the on-screen table, CSV and print-to-PDF.
$columns = ['First Name', 'Middle Name', 'Last Name', 'DOB', 'Age', 'Gender', 'Civil Status', 'Email', 'Contact Number', 'Precinct No.', 'Voter Status'];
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
        $r['precinct_no'] ?? '',
        $r['voter_status'] ?? '',
    ];
}

$meta = report_meta(
    'Voter Status Report',
    $filters['meta'],
    count($rows),
    $summary
);

handle_report_export('voter-status-report', $meta, $columns, $rows);

// On-screen pagination — CSV/PDF export above already got every row.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter Status Report — Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('report_voter'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <?php render_report_filters('voter-status.php', $filters); ?>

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

                <?php render_report_pagination($pagination['page'], $pagination['total_pages']); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
