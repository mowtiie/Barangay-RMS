<?php
/**
 * =====================================================================
 * REPORTS — modules/admin/reports/index.php
 * =====================================================================
 * Menu linking to the report types (MODULE_SPEC.md 2.7).
 *
 * Role check: Barangay Chairman + Barangay Secretary. The System
 * Administrator does NOT reach this page after the 2026-09 revision
 * (adviser: the Administrator is an IT role, no operational-records
 * access) — the Administrator gets to the Audit Trail through its own
 * sidebar link (reports/audit-trail.php), which stays Admin + Chairman.
 * The Secretary sees the five operational reports but not Audit Trail.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

// The Reports menu opens for anyone who can view at least one report
// (module 2.8.4 — the Admin can toggle each report per role). Each card
// below is then shown only if the role holds that report's key.
require_login();
if (!has_any_permission(REPORT_VIEW_KEYS)) {
    http_response_code(403);
    die('403 Forbidden — you do not have permission to view this page.');
}

// Chairman also sees an Audit Trail card here; the Secretary does not.
$can_see_audit = in_array($_SESSION['user_access'], [ROLE_CHAIRMAN], true);

// Report definitions, each tied to its 2.8.4 permission key.
$all_reports = [
    ['key' => 'report_population.view', 'file' => 'population.php',     'title' => 'Population Report',      'desc' => 'Full resident list with demographics. Filterable by sitio and civil status.'],
    ['key' => 'report_gender.view',     'file' => 'gender.php',         'title' => 'Gender List Report',     'desc' => 'Residents filtered by gender (Male / Female). Shows male and female subtotals.'],
    ['key' => 'report_voter.view',      'file' => 'voter-status.php',   'title' => 'Voter Status Report',    'desc' => 'Residents filtered by voter registration status. Voter and non-voter subtotals.'],
    ['key' => 'report_senior.view',     'file' => 'senior-citizen.php', 'title' => 'Senior Citizen Report',  'desc' => 'Residents aged 60 and above, with age, demographics, and voter status.'],
    ['key' => 'report_blotter.view',    'file' => 'blotter.php',        'title' => 'Blotter Report',         'desc' => 'Cases: complainant, complainee, title, status breakdown, and date filed.'],
];

$reports = array_values(array_filter($all_reports, fn ($r) => has_permission($r['key'])));

if ($can_see_audit) {
    $reports[] = [
        'file'  => 'audit-trail.php',
        'title' => 'Audit Trail Report',
        'desc'  => 'Login activity, data changes and document processing. Chairman and System Administrator only.',
    ];
}

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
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
                        <li><a href="index.php" class="active">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/audit-trail.php">Audit Trail</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Reports</h1>
                    <p class="text-muted">Generated from stored data — filterable and printable.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-3">
                    <?php foreach ($reports as $report): ?>
                        <div class="card">
                            <div class="card-header">
                                <h2><?= esc($report['title']) ?></h2>
                            </div>
                            <div class="card-body">
                                <p><?= esc($report['desc']) ?></p>
                                <a href="<?= esc($report['file']) ?>" class="btn btn-primary">View Report</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
