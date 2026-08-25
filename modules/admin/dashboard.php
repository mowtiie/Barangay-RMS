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
    <title>Dashboard — Barangay Balibago RMS</title>
</head>
<body>
    <h1>Welcome, <?= esc($_SESSION['username']) ?></h1>
    <p>Role: <?= esc($_SESSION['user_access']) ?></p>

    <ul>
        <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
            <li><a href="residents/index.php">Resident Records</a></li>
        <?php endif; ?>
    </ul>

    <p><a href="login.php?logout=1">Log out</a></p>
</body>
</html>
