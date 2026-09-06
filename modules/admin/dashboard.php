<?php
/**
 * Placeholder staff dashboard — just enough to prove the login flow
 * lands somewhere real and is role-gated. Phase 3+ replaces this with
 * actual module content/navigation.
 */

require_once __DIR__ . '/../../includes/init.php';

// Every one of the 4 staff roles can reach the dashboard itself; which
// MODULES they see from here is what actually differs per role (that
// gating happens on each module's own page, not here).
require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY, ROLE_BHW]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Barangay Balibago RMS</title>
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
                    <li><a href="dashboard.php" class="active">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY], true)): ?>
                        <li><a href="resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN], true)): ?>
                        <li><a href="officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="blotters/index.php">Blotter Records</a></li>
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
                        <li><a href="users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/audit-trail.php">Audit Trail</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Welcome, <?= esc($_SESSION['username']) ?></h1>
                    <p class="text-muted">Role: <?= esc($_SESSION['user_access']) ?></p>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2>Available Modules</h2>
                    </div>
                    <div class="card-body">
                        <div class="grid grid-cols-2">
                            <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                                <a href="residents/index.php" class="btn btn-primary">👥 Resident Records</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">👥 Resident Records (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN], true)): ?>
                                <a href="officials/index.php" class="btn btn-primary">📋 Officials & Staff</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">📋 Officials & Staff (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                                <a href="households/index.php" class="btn btn-primary">🏠 Household Records</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">🏠 Household Records (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                                <a href="blotters/index.php" class="btn btn-primary">📝 Blotter Records</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">📝 Blotter Records (Restricted)</button>
                            <?php endif; ?>

                            <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                                <a href="users/index.php" class="btn btn-primary">🔑 System Users</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">🔑 System Users (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY, ROLE_BHW], true)): ?>
                                <a href="survey-review/index.php" class="btn btn-primary">🩺 Survey Review</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">🩺 Survey Review (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_SECRETARY], true)): ?>
                                <a href="court-reservations/index.php" class="btn btn-primary">🏀 Court Reservations</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">🏀 Court Reservations (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                                <a href="announcements/index.php" class="btn btn-primary">📢 Announcements</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">📢 Announcements (Restricted)</button>
                            <?php endif; ?>

                            <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                                <a href="reports/audit-trail.php" class="btn btn-primary">🕓 Audit Trail</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">🕓 Audit Trail (Restricted)</button>
                            <?php endif; ?>

                            <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                                <a href="utilities/backup-restore.php" class="btn btn-primary">💾 Backup &amp; Restore</a>
                            <?php else: ?>
                                <button class="btn btn-secondary" disabled style="opacity:0.5;cursor:not-allowed;">💾 Backup &amp; Restore (Restricted)</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
