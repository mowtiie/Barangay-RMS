<?php
/**
 * =====================================================================
 * BACKUP & RESTORE — IN PROGRESS — modules/admin/utilities/backup-restore.php
 * =====================================================================
 * Module 2.8.3. Placeholder — no export/import logic exists yet, and
 * `backup_logs` (the table that will record each run) is unused so far.
 *
 * Same role gating this page will keep once built: Admin only, per
 * CLAUDE.md's role table.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup &amp; Restore — Barangay Balibago RMS</title>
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
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="backup-restore.php" class="active">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Backup &amp; Restore</h1>
                    <p class="text-muted">Database export, import, and restore history.</p>
                </div>

                <div class="section text-center">
                    <div class="feature-card-icon">&#128736;&#65039;</div>
                    <h2>This module isn't built yet</h2>
                    <p class="text-muted">
                        Database export/import and the restore-history log
                        (<code>backup_logs</code>) haven't been implemented
                        — module 2.8.3 on the roadmap. Until it's ready,
                        back up <code>census_db</code> manually through
                        phpMyAdmin's own Export tab.
                    </p>
                    <a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
