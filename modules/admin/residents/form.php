<?php

require_once __DIR__ . '/../../../includes/init.php';

$id = (int) ($_GET['id'] ?? 0);
require_permission('residents.edit');

// Edit only: there is no Add (a resident enters through Census Review, BHW intake or Walk-in Registration).
// archive IS NULL: an archived resident cannot be edited.
$stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$resident = $stmt->fetch();
if (!$resident) {
    http_response_code(404);
    die('Resident not found or already archived.');
}
$form_action = 'controller.php?action=edit&id=' . $id;
$heading = 'Edit Resident: ' . $resident['firstname'] . ' ' . $resident['lastname'];

$households = $pdo->query(
    'SELECT id, household_number, address, sitio FROM households WHERE archive IS NULL ORDER BY household_number'
)->fetchAll();

// If we just bounced back here from controller.php after a failed
// validation, this pulls back the error list and what the user typed.
// On a normal first visit both come back empty.
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($heading) ?> | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('residents'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to list</a></p>

                <div class="page-header">
                    <h1><?= esc($heading) ?></h1>
                </div>

                <?php require __DIR__ . '/_form.php'; ?>

                <?php if ($resident['username'] !== null): $device_count = count(trusted_devices_list($pdo, 'resident', $id)); ?>
                    <!-- docs/plans/OTP_PLAN.md: a resident who lost their phone. Saving a new
                         email or mobile number above signs them out too. -->
                    <div class="section mt-24">
                        <h2>Portal Login: Remembered Devices</h2>
                        <p class="text-muted">
                            <?= $device_count ?> browser<?= $device_count === 1 ? '' : 's' ?> currently skip<?= $device_count === 1 ? 's' : '' ?> this resident's login code.
                            Email <?= $resident['email_verified_at'] ? 'confirmed on ' . esc(format_date($resident['email_verified_at'], 'M d, Y')) : 'not yet confirmed (their next login code confirms it)' ?>.
                        </p>
                        <?php if ($device_count > 0): ?>
                            <form method="post" action="controller.php?action=revoke_devices&id=<?= $id ?>">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-danger" data-confirm="Sign out all of this resident's remembered devices?">Sign out remembered devices</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
