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

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

$status_filter = trim($_GET['status'] ?? '');

$where = 'archive IS NULL';
$params = [];
if ($status_filter !== '') {
    $where .= ' AND status = ?';
    $params[] = $status_filter;
}

$stmt = $pdo->prepare("SELECT id, blotter_owner, blotter_to, blotter_title, blotter_desc, status, date_filed FROM blotters WHERE $where ORDER BY date_filed DESC");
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

$generated_on = date('F d, Y h:i A');
$gb_stmt = $pdo->prepare('SELECT fname, mname, lname FROM users WHERE id = ?');
$gb_stmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
$gb = $gb_stmt->fetch();
$generated_by = $gb ? trim($gb['fname'] . ' ' . ($gb['mname'] ? $gb['mname'] . ' ' : '') . $gb['lname']) : ($_SESSION['username'] ?? 'Unknown');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blotter Report — Barangay Balibago RMS</title>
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
            <button class="hamburger" aria-label="Toggle menu"><span></span><span></span><span></span></button>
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
                        <div class="report-brand-text"><strong>Barangay Balibago</strong><br>Lian, Batangas</div>
                    </div>
                    <h1>Blotter Report</h1>
                    <p class="report-meta">Generated on: <?= esc($generated_on) ?><br>Generated by: <?= esc($generated_by) ?><?php if ($status_filter !== ''): ?><br>Filters: Status = <?= esc($status_filter) ?><?php endif; ?></p>
                </div>

                <form method="get" action="blotter.php" class="report-toolbar no-print">
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status" class="form-select">
                            <option value="">All</option>
                            <option value="Scheduled" <?= $status_filter === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                            <option value="Active" <?= $status_filter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Settled" <?= $status_filter === 'Settled' ? 'selected' : '' ?>>Settled</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Apply Filter</button>
                    <?php if ($status_filter !== ''): ?>
                        <a href="blotter.php" class="btn btn-secondary">Clear</a>
                    <?php endif; ?>
                </form>

                <p class="report-summary"><strong>Total Cases: <?= (int)$total_count ?> (Active: <?= (int)$active_count ?>, Settled: <?= (int)$settled_count ?>, Scheduled: <?= (int)$scheduled_count ?>)</strong></p>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><th>Complainant</th><th>Complainee</th><th>Title</th><th>Description</th><th>Status</th><th>Date Filed</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($blotters)): ?>
                                <tr><td colspan="6" class="text-center">No cases found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($blotters as $b): ?>
                                <tr>
                                    <td><?= esc($b['blotter_owner']) ?></td>
                                    <td><?= esc($b['blotter_to']) ?></td>
                                    <td><?= esc($b['blotter_title']) ?></td>
                                    <td><?= esc(substr($b['blotter_desc'] ?? '', 0, 100) . (strlen($b['blotter_desc'] ?? '') > 100 ? '...' : '')) ?></td>
                                    <td><?= esc($b['status']) ?></td>
                                    <td><?= esc(format_date($b['date_filed'])) ?></td>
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
