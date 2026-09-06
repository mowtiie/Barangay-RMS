<?php
/**
 * =====================================================================
 * AUDIT TRAIL REPORT — modules/admin/reports/audit-trail.php
 * =====================================================================
 * Activity logs: login activity, data changes, document processing.
 * STRICT role check: System Administrator and Barangay Chairman ONLY.
 * Follows the Population Report pattern (print-friendly, filters, sidebar).
 *
 * This is the ONE operational-side screen the System Administrator can
 * still reach after the 2026-09 revision (adviser: the Administrator is
 * an IT role and must not have full system access). The Administrator
 * keeps it for troubleshooting; the Chairman keeps it for independent
 * oversight — including of the Administrator's own actions.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

// STRICT: Admin + Chairman only (Secretary and BHW never; every other
// report is Chairman + Secretary and does NOT include the Admin).
require_role([ROLE_ADMIN, ROLE_CHAIRMAN]);

$username_filter = trim($_GET['username'] ?? '');
$from_date = $_GET['from'] ?? '';
$to_date = $_GET['to'] ?? '';

// Get list of all usernames for dropdown
$usernames = $pdo->query(
    "SELECT DISTINCT u.username FROM user_logs ul JOIN users u ON ul.user_id = u.id ORDER BY u.username"
)->fetchAll(PDO::FETCH_COLUMN);

$where = '';
$params = [];

if ($username_filter !== '') {
    $where .= ' AND u.username = ?';
    $params[] = $username_filter;
}
if ($from_date !== '') {
    $where .= ' AND DATE(ul.log_date) >= ?';
    $params[] = $from_date;
}
if ($to_date !== '') {
    $where .= ' AND DATE(ul.log_date) <= ?';
    $params[] = $to_date;
}

$query = "SELECT ul.id, ul.log_date, u.username, ul.description
          FROM user_logs ul
          JOIN users u ON ul.user_id = u.id
          WHERE 1=1 $where
          ORDER BY ul.log_date DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll();
$total_logs = count($logs);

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
    <title>Audit Trail Report — Barangay Balibago RMS</title>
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
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/court-reservations/index.php">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="audit-trail.php" class="active">Audit Trail</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php" class="btn btn-secondary">&larr; Back to Dashboard</a>
                    <button type="button" class="btn btn-primary" onclick="window.print()">Print Report</button>
                </div>

                <div class="report-header">
                    <div class="report-brand">
                        <div class="report-logo">LOGO</div>
                        <div class="report-brand-text"><strong>Barangay Balibago</strong><br>Lian, Batangas</div>
                    </div>
                    <h1>Audit Trail Report</h1>
                    <p class="report-meta">Generated on: <?= esc($generated_on) ?><br>Generated by: <?= esc($generated_by) ?> (Admin/Chairman Only)<br>
                    <?php if ($username_filter !== '' || $from_date !== '' || $to_date !== ''): ?>
                        Filters:
                        <?= $username_filter !== '' ? 'User = ' . esc($username_filter) : '' ?>
                        <?= ($username_filter !== '' && ($from_date !== '' || $to_date !== '')) ? ' | ' : '' ?>
                        <?php if ($from_date !== '' || $to_date !== ''): ?>
                            <?= $from_date !== '' ? 'From ' . esc($from_date) : '' ?>
                            <?= ($from_date !== '' && $to_date !== '') ? ' to ' : '' ?>
                            <?= $to_date !== '' ? esc($to_date) : '' ?>
                        <?php endif; ?>
                    <?php endif; ?>
                    </p>
                </div>

                <form method="get" action="audit-trail.php" class="report-toolbar no-print">
                    <div class="form-group">
                        <label for="username">User</label>
                        <select id="username" name="username" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($usernames as $un): ?>
                                <option value="<?= esc($un) ?>" <?= $username_filter === $un ? 'selected' : '' ?>>
                                    <?= esc($un) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="from">From Date</label>
                        <input type="date" id="from" name="from" class="form-input" value="<?= esc($from_date) ?>">
                    </div>
                    <div class="form-group">
                        <label for="to">To Date</label>
                        <input type="date" id="to" name="to" class="form-input" value="<?= esc($to_date) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <?php if ($username_filter !== '' || $from_date !== '' || $to_date !== ''): ?>
                        <a href="audit-trail.php" class="btn btn-secondary">Clear</a>
                    <?php endif; ?>
                </form>

                <p class="report-summary"><strong>Total Logged Actions: <?= (int)$total_logs ?></strong></p>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><th>Date/Time</th><th>User</th><th>Action Description</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr><td colspan="3" class="text-center">No audit entries found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><?= esc(format_date($log['log_date'], 'M d, Y h:i A')) ?></td>
                                    <td><?= esc($log['username']) ?></td>
                                    <td><?= esc($log['description']) ?></td>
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
