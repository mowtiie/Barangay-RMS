<?php
/**
 * =====================================================================
 * VIEW HOUSEHOLD MEMBERS — modules/admin/households/view-members.php
 * =====================================================================
 * READ-ONLY page: shows all residents assigned to a household.
 * No adding/removing from here — that's done in Resident Records.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_permission('households.view');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing household id.');
}

$stmt = $pdo->prepare('SELECT * FROM households WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$household = $stmt->fetch();

if (!$household) {
    http_response_code(404);
    die('Household not found or already archived.');
}

$stmt = $pdo->prepare(
    'SELECT id, firstname, midname, lastname, dob, gender, contact_no, occupation
     FROM resident_records
     WHERE household_id = ? AND archive IS NULL
     ORDER BY lastname, firstname'
);
$stmt->execute([$id]);
$members = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Members — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('households'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to households</a></p>
                <div class="page-header">
                    <h1>Members of <?= esc($household['household_number']) ?></h1>
                    <p class="text-muted"><?= esc($household['address'] ?? '') ?></p>
                </div>

                <div class="alert alert-info">
                    This is a read-only view. To add/remove residents, edit the resident record and assign/unassign them to this household.
                </div>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>First Name</th>
                                <th>Middle Name</th>
                                <th>Last Name</th>
                                <th>DOB</th>
                                <th>Gender</th>
                                <th>Contact</th>
                                <th>Occupation</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($members)): ?>
                                <tr><td colspan="8" class="text-center">No members in this household.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($members as $m): ?>
                                <tr>
                                    <td><?= (int)$m['id'] ?></td>
                                    <td><?= esc($m['firstname']) ?></td>
                                    <td><?= esc($m['midname'] ?? '') ?></td>
                                    <td><?= esc($m['lastname']) ?></td>
                                    <td><?= esc(format_date($m['dob'])) ?></td>
                                    <td><?= esc($m['gender'] ?? '') ?></td>
                                    <td><?= esc($m['contact_no'] ?? '') ?></td>
                                    <td><?= esc($m['occupation'] ?? '') ?></td>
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
