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

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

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

$generated_on = date('F d, Y h:i A');
$gb_stmt = $pdo->prepare('SELECT fname, mname, lname FROM users WHERE id = ?');
$gb_stmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
$gb = $gb_stmt->fetch();
$generated_by = $gb
    ? trim($gb['fname'] . ' ' . ($gb['mname'] ? $gb['mname'] . ' ' : '') . $gb['lname'])
    : ($_SESSION['username'] ?? 'Unknown');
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
        .report-header { background-color: var(--color-white); padding: var(--spacing-24); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-24); text-align: center; }
        .report-brand { display: flex; align-items: center; justify-content: center; gap: var(--spacing-16); margin-bottom: var(--spacing-16); }
        .report-logo { width: 56px; height: 56px; border: 2px dashed var(--color-border); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: var(--font-size-small); color: var(--color-text-light); flex-shrink: 0; }
        .report-brand-text { text-align: left; line-height: 1.3; }
        .report-header h1 { margin-bottom: var(--spacing-8); }
        .report-meta { font-size: var(--font-size-small); color: var(--color-text-light); margin-bottom: 0; }
        .report-summary { font-size: var(--font-size-large); margin-bottom: var(--spacing-16); }
        .report-toolbar { display: flex; gap: var(--spacing-16); flex-wrap: wrap; align-items: flex-end; background-color: var(--color-white); padding: var(--spacing-16); border-radius: var(--border-radius-md); box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-24); }
        .report-toolbar .form-group { margin-bottom: 0; }
    </style>
    <style media="print">
        .navbar, .sidebar, .hamburger, .report-toolbar, .report-actions, .no-print { display: none !important; }
        body { background: #fff !important; }
        .admin-container, .admin-layout, .main-content { display: block !important; padding: 0 !important; margin: 0 !important; background: #fff !important; overflow: visible !important; }
        .report-header { box-shadow: none !important; border: none !important; padding: 0 0 12px 0 !important; margin-bottom: 12px !important; }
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
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/court-reservations/index.php">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="index.php" class="active">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="index.php" class="btn btn-secondary">&larr; Back to Reports</a>
                    <button type="button" class="btn btn-primary" onclick="window.print()">Print Report</button>
                </div>

                <div class="report-header">
                    <div class="report-brand">
                        <div class="report-logo">LOGO</div>
                        <div class="report-brand-text">
                            <strong>Barangay Balibago</strong><br>
                            Lian, Batangas
                        </div>
                    </div>
                    <h1>Voter Status Report</h1>
                    <p class="report-meta">
                        Generated on: <?= esc($generated_on) ?><br>
                        Generated by: <?= esc($generated_by) ?>
                        <?php if ($voter_filter !== ''): ?>
                            <br>Filter: Voter Status = <?= esc($voter_filter) ?>
                        <?php endif; ?>
                    </p>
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
