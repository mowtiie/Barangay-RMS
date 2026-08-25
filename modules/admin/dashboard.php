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
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="residents/index.php">Resident Records</a></li>
                        <li><a href="#officials">Officials & Staff</a></li>
                        <li><a href="#households">Household Records</a></li>
                        <li><a href="#blotters">Blotter Records</a></li>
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
                        <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                            <div class="grid grid-cols-2">
                                <a href="residents/index.php" class="btn btn-primary">👥 Resident Records</a>
                                <a href="#" class="btn btn-secondary" style="opacity:0.5;cursor:not-allowed;">📋 Officials & Staff (Coming Soon)</a>
                                <a href="#" class="btn btn-secondary" style="opacity:0.5;cursor:not-allowed;">🏠 Household Records (Coming Soon)</a>
                                <a href="#" class="btn btn-secondary" style="opacity:0.5;cursor:not-allowed;">📝 Blotter Records (Coming Soon)</a>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">No modules available for your role.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
