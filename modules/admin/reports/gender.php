<?php
/**
 * =====================================================================
 * GENDER LIST REPORT — modules/admin/reports/gender.php
 * =====================================================================
 * Residents filtered by gender (Male / Female), with subtotals for each.
 * Follows the Population Report pattern exactly (same filters/layout/print).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_gender.view');

$gender_filter = trim($_GET['gender'] ?? '');

$gender_options = ['Male', 'Female'];

// Exclude weeded residents (deceased / moved out) — see population.php.
$where = "archive IS NULL AND residency_status = 'Active'";
$params = [];

if ($gender_filter !== '') {
    $where .= ' AND gender = ?';
    $params[] = $gender_filter;
}

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, gender, civil_status, email, contact_no, house_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY gender, lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$male_count = 0;
$female_count = 0;
foreach ($residents as $r) {
    if ($r['gender'] === 'Male') {
        $male_count++;
    } elseif ($r['gender'] === 'Female') {
        $female_count++;
    }
}

// Export rows — shared by the on-screen table, CSV and print-to-PDF.
$columns = ['Full Name', 'DOB', 'Gender', 'Civil Status', 'Email', 'Contact Number', 'House No.', 'Voter Status'];
$rows = [];
foreach ($residents as $r) {
    $rows[] = [
        trim($r['firstname'] . ' ' . ($r['midname'] ?? '') . ' ' . $r['lastname']),
        format_date($r['dob']),
        $r['gender'] ?? '',
        $r['civil_status'] ?? '',
        $r['email'] ?? '',
        $r['contact_no'] ?? '',
        $r['house_no'] ?? '',
        $r['voter_status'] ?? '',
    ];
}

$meta = report_meta(
    'Gender List Report',
    ['Gender' => $gender_filter],
    count($rows),
    'Male: ' . $male_count . ' · Female: ' . $female_count
);

handle_report_export('gender-list-report', $meta, $columns, $rows);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gender List Report — Barangay Balibago RMS</title>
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
            <?php render_admin_sidebar('report_gender'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <form method="get" action="gender.php" class="report-toolbar no-print">
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($gender_options as $g): ?>
                                <option value="<?= esc($g) ?>" <?= $gender_filter === $g ? 'selected' : '' ?>>
                                    <?= esc($g) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Apply Filter</button>
                    <?php if ($gender_filter !== ''): ?>
                        <a href="gender.php" class="btn btn-secondary">Clear</a>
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
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No residents match the current filter.</td></tr>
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
