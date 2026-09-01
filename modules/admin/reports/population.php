<?php
/**
 * =====================================================================
 * POPULATION REPORT — modules/admin/reports/population.php
 * =====================================================================
 * REFERENCE PATTERN for every report in module 2.7. Later reports
 * (Gender List, Voter Status, Senior Citizen, Blotter) copy this file's
 * structure: role check -> read filters from GET -> single SELECT with
 * archive IS NULL -> summary line -> print-friendly layout.
 *
 * READ-ONLY. No add/edit/archive. Filters are GET parameters so a
 * filtered view is a shareable, bookmarkable, printable URL.
 *
 * Role check: System Administrator, Barangay Secretary, Barangay
 * Chairman (MODULE_SPEC.md 2.7 — all reports except Audit Trail).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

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
     WHERE archive IS NULL AND sitio IS NOT NULL AND sitio <> ''
     ORDER BY sitio"
)->fetchAll(PDO::FETCH_COLUMN);

// ---------------------------------------------------------------------
// Report query — the WHERE clause text is built here from fixed
// strings; only the filter VALUES go through `?` placeholders.
// ---------------------------------------------------------------------
$where = 'archive IS NULL';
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
$total_residents = count($residents);

// ---------------------------------------------------------------------
// Report header details
// ---------------------------------------------------------------------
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
    <title>Population Report — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        /* On-screen report header */
        .report-header {
            background-color: var(--color-white);
            padding: var(--spacing-24);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-sm);
            margin-bottom: var(--spacing-24);
            text-align: center;
        }
        .report-brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: var(--spacing-16);
            margin-bottom: var(--spacing-16);
        }
        .report-logo {
            width: 56px;
            height: 56px;
            border: 2px dashed var(--color-border);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: var(--font-size-small);
            color: var(--color-text-light);
            flex-shrink: 0;
        }
        .report-brand-text {
            text-align: left;
            line-height: 1.3;
        }
        .report-header h1 {
            margin-bottom: var(--spacing-8);
        }
        .report-meta {
            font-size: var(--font-size-small);
            color: var(--color-text-light);
            margin-bottom: 0;
        }
        .report-summary {
            font-size: var(--font-size-large);
            margin-bottom: var(--spacing-16);
        }
        .report-toolbar {
            display: flex;
            gap: var(--spacing-16);
            flex-wrap: wrap;
            align-items: flex-end;
            background-color: var(--color-white);
            padding: var(--spacing-16);
            border-radius: var(--border-radius-md);
            box-shadow: var(--shadow-sm);
            margin-bottom: var(--spacing-24);
        }
        .report-toolbar .form-group {
            margin-bottom: 0;
        }
    </style>

    <!-- =================================================================
       PRINT LAYOUT
       Hides the app chrome (navbar, sidebar, filter controls, action
       buttons) so only the report header + table print.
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
        .report-header {
            box-shadow: none !important;
            border: none !important;
            padding: 0 0 12px 0 !important;
            margin-bottom: 12px !important;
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

                <!-- REPORT HEADER (visible on-screen AND in print) -->
                <div class="report-header">
                    <div class="report-brand">
                        <div class="report-logo">LOGO</div>
                        <div class="report-brand-text">
                            <strong>Barangay Balibago</strong><br>
                            Lian, Batangas
                        </div>
                    </div>
                    <h1>Population Report</h1>
                    <p class="report-meta">
                        Generated on: <?= esc($generated_on) ?><br>
                        Generated by: <?= esc($generated_by) ?>
                        <?php if ($sitio_filter !== '' || $civil_filter !== ''): ?>
                            <br>Filters:
                            <?= $sitio_filter !== '' ? 'Sitio = ' . esc($sitio_filter) : '' ?>
                            <?= ($sitio_filter !== '' && $civil_filter !== '') ? ' | ' : '' ?>
                            <?= $civil_filter !== '' ? 'Civil Status = ' . esc($civil_filter) : '' ?>
                        <?php endif; ?>
                    </p>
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

                <!-- SUMMARY -->
                <p class="report-summary"><strong>Total Residents: <?= (int)$total_residents ?></strong></p>

                <!-- REPORT TABLE -->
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
                                <th>House No.</th>
                                <th>Voter Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($residents)): ?>
                                <tr><td colspan="8" class="text-center">No residents match the current filters.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($residents as $r): ?>
                                <tr>
                                    <td><?= esc(trim($r['firstname'] . ' ' . ($r['midname'] ?? '') . ' ' . $r['lastname'])) ?></td>
                                    <td><?= esc(format_date($r['dob'])) ?></td>
                                    <td><?= esc($r['gender'] ?? '') ?></td>
                                    <td><?= esc($r['civil_status'] ?? '') ?></td>
                                    <td><?= esc($r['email'] ?? '') ?></td>
                                    <td><?= esc($r['contact_no'] ?? '') ?></td>
                                    <td><?= esc($r['house_no'] ?? '') ?></td>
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
