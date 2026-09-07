<?php
/**
 * =====================================================================
 * DECEASED RESIDENTS REPORT — modules/admin/reports/deceased.php
 * =====================================================================
 * Residents marked Deceased through Resident Records "weeding"
 * (residency_status = 'Deceased'). A barangay mortality list.
 * Follows the Senior Citizen / Population Report pattern exactly
 * (filters -> single SELECT -> $columns/$rows -> report_meta ->
 * handle_report_export -> on-screen table). Filter: date-of-death range.
 * Role: Barangay Chairman + Barangay Secretary (2.7 operational reports;
 * NOT the Administrator — IT role, no resident PII).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_deceased.view');

// ---------------------------------------------------------------------
// Filters (GET) — date-of-death range, both optional
// ---------------------------------------------------------------------
$from = trim($_GET['from'] ?? '');
$to   = trim($_GET['to'] ?? '');

$valid_date = static function (string $v): bool {
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
};

$where = "archive IS NULL AND residency_status = 'Deceased'";
$params = [];

if ($from !== '' && $valid_date($from)) {
    $where .= ' AND date_of_death >= ?';
    $params[] = $from;
} else {
    $from = '';
}
if ($to !== '' && $valid_date($to)) {
    $where .= ' AND date_of_death <= ?';
    $params[] = $to;
} else {
    $to = '';
}

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, gender, sitio,
            date_of_death, place_of_death, cause_of_death, status_remarks
     FROM resident_records
     WHERE $where
     ORDER BY date_of_death DESC, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

// ---------------------------------------------------------------------
// Export rows — shared by the on-screen table, CSV and print-to-PDF.
// ---------------------------------------------------------------------
$columns = ['Full Name', 'DOB', 'Age at Death', 'Date of Death', 'Place of Death', 'Cause of Death', 'Gender', 'Sitio', 'Remarks'];
$rows = [];
foreach ($residents as $r) {
    $age = '';
    if ($r['dob'] && $r['date_of_death']) {
        try {
            $age = (string) (new DateTime($r['dob']))->diff(new DateTime($r['date_of_death']))->y;
        } catch (Exception $e) {
            $age = '';
        }
    }
    $rows[] = [
        trim($r['firstname'] . ' ' . ($r['midname'] ?? '') . ' ' . $r['lastname']),
        format_date($r['dob']),
        $age,
        format_date($r['date_of_death']),
        $r['place_of_death'] ?? '',
        $r['cause_of_death'] ?? '',
        $r['gender'] ?? '',
        $r['sitio'] ?? '',
        $r['status_remarks'] ?? '',
    ];
}

$total_deceased = count($rows);

$meta = report_meta(
    'Deceased Residents Report',
    ['Date of death from' => $from, 'Date of death to' => $to],
    $total_deceased
);

handle_report_export('deceased-residents-report', $meta, $columns, $rows);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deceased Residents Report — Barangay Balibago RMS</title>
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
            <button class="hamburger" aria-label="Toggle menu">
                <span></span><span></span><span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_deceased'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <form method="get" action="deceased.php" class="report-toolbar no-print">
                    <div class="form-group">
                        <label for="from">Date of death from</label>
                        <input type="date" id="from" name="from" class="form-input" value="<?= esc($from) ?>" max="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label for="to">Date of death to</label>
                        <input type="date" id="to" name="to" class="form-input" value="<?= esc($to) ?>" max="<?= date('Y-m-d') ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <?php if ($from !== '' || $to !== ''): ?>
                        <a href="deceased.php" class="btn btn-secondary">Clear</a>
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
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No deceased residents on record for this range.</td></tr>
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
