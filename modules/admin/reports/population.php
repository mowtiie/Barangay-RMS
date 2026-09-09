<?php
/**
 * =====================================================================
 * POPULATION REPORT — modules/admin/reports/population.php
 * =====================================================================
 * REFERENCE PATTERN for every report in module 2.7. Later reports
 * (Gender List, Voter Status, Senior Citizen, Blotter, Audit Trail) copy
 * this file's structure: role check -> read filters from GET -> single
 * SELECT with archive IS NULL -> build $columns + $rows (flat, formatted)
 * -> report_meta() -> handle_report_export() (CSV / print-to-PDF, no-op
 * unless ?export=) -> the on-screen table (driven by the same
 * $columns/$rows). Export lives in includes/report-export.php.
 *
 * The on-screen letterhead/metadata panel was removed 2026-09-10; the
 * letterhead + who/when/filters/totals block is now export-only.
 * $meta is still built on every report page for those exports.
 *
 * READ-ONLY. No add/edit/archive. Filters are GET parameters so a
 * filtered view is a shareable, bookmarkable, printable URL — and the
 * CSV / PDF export links just carry those same GET params.
 *
 * Role check: System Administrator, Barangay Secretary, Barangay
 * Chairman (MODULE_SPEC.md 2.7 — all reports except Audit Trail).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('report_population.view');

// ---------------------------------------------------------------------
// Filters (GET) — both optional
// ---------------------------------------------------------------------
$sitio_filter = trim($_GET['sitio'] ?? '');
$civil_filter = trim($_GET['civil_status'] ?? '');

// Fixed civil-status list — same set the resident form uses, so the
// filter can't offer a value that was never a valid entry.
$civil_options = ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'];

// Sitio list is data-driven: whatever distinct sitios actually exist on
// active resident records.
$sitio_options = $pdo->query(
    "SELECT DISTINCT sitio
     FROM resident_records
     WHERE archive IS NULL AND residency_status = 'Active' AND sitio IS NOT NULL AND sitio <> ''
     ORDER BY sitio"
)->fetchAll(PDO::FETCH_COLUMN);

// ---------------------------------------------------------------------
// Report query — the WHERE clause text is built here from fixed
// strings; only the filter VALUES go through `?` placeholders.
// ---------------------------------------------------------------------
// residency_status = 'Active' excludes weeded residents (deceased / moved
// out) — a population report is the CURRENT population.
$where = "archive IS NULL AND residency_status = 'Active'";
$params = [];

if ($sitio_filter !== '') {
    $where .= ' AND sitio = ?';
    $params[] = $sitio_filter;
}
if ($civil_filter !== '') {
    $where .= ' AND civil_status = ?';
    $params[] = $civil_filter;
}

$stmt = $pdo->prepare(
    "SELECT firstname, midname, lastname, dob, gender, civil_status,
            email, contact_no, house_no, voter_status
     FROM resident_records
     WHERE $where
     ORDER BY lastname, firstname"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

// ---------------------------------------------------------------------
// Export rows — one flat, already-formatted array per row, shared by the
// on-screen table, the CSV download and the print-to-PDF page.
// ---------------------------------------------------------------------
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
$total_residents = count($rows);

$meta = report_meta(
    'Population Report',
    ['Sitio / Purok' => $sitio_filter, 'Civil Status' => $civil_filter],
    $total_residents
);

// No-op unless ?export=csv|pdf — must run before any output.
handle_report_export('population-report', $meta, $columns, $rows);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Population Report — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">

    <!-- =================================================================
       PRINT LAYOUT
       Hides the app chrome (navbar, sidebar, filter controls, action
       buttons) so only the summary line + table print.
       ================================================================= -->
    <style media="print">
        .navbar,
        .sidebar,
        .hamburger,
        .report-toolbar,
        .report-actions,
        .no-print {
            display: none !important;
        }
        body {
            background: #fff !important;
        }
        .admin-container,
        .admin-layout,
        .main-content {
            display: block !important;
            padding: 0 !important;
            margin: 0 !important;
            background: #fff !important;
            overflow: visible !important;
        }
        .table-container {
            overflow: visible !important;
        }
        table {
            box-shadow: none !important;
            font-size: 11px;
            border: 1px solid #000;
        }
        thead {
            background: #e5e7eb !important;
            color: #000 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        th {
            color: #000 !important;
        }
        tbody tr:nth-child(odd) {
            background: #f5f5f5 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        @page {
            margin: 1.5cm;
        }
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
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('report_population'); ?>

            <div class="main-content">
                <div class="report-actions no-print">
                    <a href="<?= esc(admin_landing_url()) ?>" class="btn btn-secondary">&larr; Back</a>
                    <?php render_report_export_buttons(); ?>
                </div>

                <!-- FILTERS (hidden in print) -->
                <form method="get" action="population.php" class="report-toolbar no-print">
                    <div class="form-group">
                        <label for="sitio">Sitio / Purok</label>
                        <select id="sitio" name="sitio" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($sitio_options as $sitio): ?>
                                <option value="<?= esc($sitio) ?>" <?= $sitio_filter === $sitio ? 'selected' : '' ?>>
                                    <?= esc($sitio) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="civil_status">Civil Status</label>
                        <select id="civil_status" name="civil_status" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($civil_options as $cs): ?>
                                <option value="<?= esc($cs) ?>" <?= $civil_filter === $cs ? 'selected' : '' ?>>
                                    <?= esc($cs) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <?php if ($sitio_filter !== '' || $civil_filter !== ''): ?>
                        <a href="population.php" class="btn btn-secondary">Clear</a>
                    <?php endif; ?>
                </form>

                <!-- REPORT TABLE -->
                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr><?php foreach ($columns as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr><td colspan="<?= count($columns) ?>" class="text-center">No residents match the current filters.</td></tr>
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
