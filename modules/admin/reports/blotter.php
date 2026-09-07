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

// Export rows — shared by the on-screen table, CSV and print-to-PDF.
// (The description is kept in full here; the old on-screen 100-char clamp
// was cosmetic and is dropped so screen / CSV / PDF all match.)
$columns = ['Complainant', 'Complainee', 'Title', 'Description', 'Status', 'Date Filed'];
$rows = [];
foreach ($blotters as $b) {
    $rows[] = [
        $b['blotter_owner'] ?? '',
        $b['blotter_to'] ?? '',
        $b['blotter_title'] ?? '',
        $b['blotter_desc'] ?? '',
        $b['status'] ?? '',
        format_date($b['date_filed']),
    ];
}

$meta = report_meta(
    'Blotter Report',
    ['Status' => $status_filter],
    $total_count,
    'Active: ' . $active_count . ' · Settled: ' . $settled_count . ' · Scheduled: ' . $scheduled_count
);

handle_report_export('blotter-report', $meta, $columns, $rows);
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
            <button class="hamburger" aria-label="Toggle menu"><span></span><span></span><span></span></button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_blotter'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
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

                <?php render_report_meta_panel($meta); ?>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No cases found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $row): ?>
                                <tr><?php foreach ($row as $cell): ?><td><?= esc((string) $cell) ?></td><?php endforeach; ?></tr>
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
