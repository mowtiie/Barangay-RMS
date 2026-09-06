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

$voter_filter = trim($_GET['voter_status'] ?? '');

$voter_options = ['Voter', 'Non-Voter'];

$where = 'archive IS NULL';
$params = [];

if ($voter_filter !== '') {
    $where .= ' AND voter_status = ?';
    $params[] = $voter_filter;
}

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, gender, civil_status, email, contact_no, precinct_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY voter_status DESC, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$voter_count = 0;
$non_voter_count = 0;
foreach ($residents as $r) {
    if ($r['voter_status'] === 'Voter') {
        $voter_count++;
    } elseif ($r['voter_status'] === 'Non-Voter') {
        $non_voter_count++;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter Status Report — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .report-summary { font-size: var(--font-size-large); margin-bottom: var(--spacing-16); }
        .report-toolbar { display: flex; gap: var(--spacing-16); flex-wrap: wrap; align-items: flex-end; background-color: var(--color-white); padding: var(--spacing-16); border-radius: var(--border-radius-md); box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-24); }
        .report-toolbar .form-group { margin-bottom: 0; }
    </style>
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
                <span><?= esc($_SESSION['username']) ?></span>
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
                    <button type="button" class="btn btn-primary" onclick="window.print()">Print Report</button>
                </div>

                <form method="get" action="voter-status.php" class="report-toolbar no-print">
                    <div class="form-group">
                        <label for="voter_status">Voter Status</label>
                        <select id="voter_status" name="voter_status" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($voter_options as $vo): ?>
                                <option value="<?= esc($vo) ?>" <?= $voter_filter === $vo ? 'selected' : '' ?>>
                                    <?= esc($vo) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Apply Filter</button>
                    <?php if ($voter_filter !== ''): ?>
                        <a href="voter-status.php" class="btn btn-secondary">Clear</a>
                    <?php endif; ?>
                </form>

                <p class="report-summary"><strong>Total Voters: <?= (int)$voter_count ?> | Total Non-Voters: <?= (int)$non_voter_count ?></strong></p>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>DOB</th>
                                <th>Gender</th>
                                <th>Civil Status</th>
                                <th>Email</th>
                                <th>Contact Number</th>
                                <th>Precinct No.</th>
                                <th>Voter Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($residents)): ?>
                                <tr><td colspan="8" class="text-center">No residents match the current filter.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($residents as $r): ?>
                                <tr>
                                    <td><?= esc(trim($r['firstname'] . ' ' . ($r['midname'] ?? '') . ' ' . $r['lastname'])) ?></td>
                                    <td><?= esc(format_date($r['dob'])) ?></td>
                                    <td><?= esc($r['gender'] ?? '') ?></td>
                                    <td><?= esc($r['civil_status'] ?? '') ?></td>
                                    <td><?= esc($r['email'] ?? '') ?></td>
                                    <td><?= esc($r['contact_no'] ?? '') ?></td>
                                    <td><?= esc($r['precinct_no'] ?? '') ?></td>
                                    <td><?= esc($r['voter_status'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
