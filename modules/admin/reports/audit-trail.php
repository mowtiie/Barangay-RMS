<?php
/**
 * =====================================================================
 * AUDIT TRAIL REPORT  modules/admin/reports/audit-trail.php
 * =====================================================================
 * Activity logs: login activity, data changes, document processing.
 * STRICT role check: System Administrator and Barangay Chairman ONLY.
 * Follows the Population Report pattern (print-friendly, filters, sidebar).
 *
 * This is the ONE operational-side screen the System Administrator can
 * still reach after the 2026-09 revision (adviser: the Administrator is
 * an IT role and must not have full system access). The Administrator
 * keeps it for troubleshooting; the Chairman keeps it for independent
 * oversight  including of the Administrator's own actions.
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

// Export rows  shared by the on-screen table, CSV and print-to-PDF.
$columns = ['Date/Time', 'User', 'Action Description'];
$rows = [];
foreach ($logs as $log) {
    $rows[] = [
        format_date($log['log_date'], 'M d, Y h:i A'),
        $log['username'] ?? '',
        $log['description'] ?? '',
    ];
}

$meta = report_meta(
    'Audit Trail Report',
    ['User' => $username_filter, 'From date' => $from_date, 'To date' => $to_date],
    $total_logs
);

// No-op unless ?export=csv|pdf  must run before any output.
handle_report_export('audit-trail-report', $meta, $columns, $rows);

// On-screen pagination  CSV/PDF export above already got every row.
// Same shared helper every other 2.7 report uses (see population.php),
// swapped in here so a long audit trail gets numbered pages instead of
// one unbounded scrolling table.
$pagination = report_paginate($rows);
$display_rows = $pagination['rows'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Trail Report  Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('audit_trail'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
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

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($display_rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No audit entries found.</td></tr>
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
