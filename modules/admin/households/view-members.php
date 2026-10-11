<?php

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
    "SELECT id, firstname, midname, lastname, dob, gender, position_in_family, family_no
     FROM resident_records
     WHERE household_id = ? AND archive IS NULL
     ORDER BY family_no, (position_in_family = 'Head') DESC, lastname, firstname"
);
$stmt->execute([$id]);
$members = $stmt->fetchAll();
require_once __DIR__ . '/../../../includes/survey-rounds.php';
require_once __DIR__ . '/../../../includes/round-assignments.php';
$can_open_resident = has_permission('residents.view')
    || (has_permission('residents.detail') && staff_covers_household($pdo, (int) $_SESSION['user_id'], $household));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Members | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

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
                                <th>Position</th>
                                <th>Family</th>
                                <th>DOB</th>
                                <th>Gender</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($members)): ?>
                                <tr><td colspan="8" class="text-center">No members in this household.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($members as $m): ?>
                                <tr>
                                    <td><?= (int)$m['id'] ?></td>
                                    <td><?php if ($can_open_resident): ?><a href="../residents/view.php?id=<?= (int) $m['id'] ?>"><?= esc($m['firstname']) ?></a><?php else: ?><?= esc($m['firstname']) ?><?php endif; ?></td>
                                    <td><?= esc($m['midname'] ?? '') ?></td>
                                    <td><?= esc($m['lastname']) ?></td>
                                    <td><?= esc($m['position_in_family'] ?? '') ?></td>
                                    <td><?= (int)$m['family_no'] ?></td>
                                    <td><?= esc(format_date($m['dob'])) ?></td>
                                    <td><?= esc($m['gender'] ?? '') ?></td>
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
