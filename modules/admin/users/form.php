<?php
/**
 * =====================================================================
 * ADD / EDIT SYSTEM USER  modules/admin/users/form.php
 * =====================================================================
 * One page for both: no ?id → add a staff account; ?id=N → edit user N.
 * Only displays the form; every write goes through controller.php.
 * System Administrator only (CLAUDE.md role table, module 2.8.1).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

require_role([ROLE_ADMIN]);

$id = (int) ($_GET['id'] ?? 0);
$is_edit = $id > 0;

if ($is_edit) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) {
        http_response_code(404);
        die('User not found or already archived.');
    }
    $form_action = 'controller.php?action=edit&id=' . $id;
    $heading = 'Edit User: ' . $user['fname'] . ' ' . $user['lname'];
} else {
    $user = [];
    $form_action = 'controller.php?action=add';
    $heading = 'Add System User';
}

$roles = $pdo->query('SELECT id, access_name FROM user_access ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);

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
            <?php render_admin_sidebar('system_users'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to list</a></p>

                <div class="page-header">
                    <h1><?= esc($heading) ?></h1>
                </div>

                <?php require __DIR__ . '/_form.php'; ?>

                <?php if ($is_edit): $device_count = count(trusted_devices_list($pdo, 'staff', $id)); ?>
                    <!-- docs/plans/OTP_PLAN.md: lost/stolen phone or laptop. Saving a new
                         email, mobile number or password above signs them out too. -->
                    <div class="section mt-24">
                        <h2>Remembered Devices</h2>
                        <p class="text-muted">
                            <?= $device_count ?> browser<?= $device_count === 1 ? '' : 's' ?> currently skip<?= $device_count === 1 ? 's' : '' ?> this account's login code.
                            Signing them out makes the next login on each one ask for a code again.
                        </p>
                        <?php if ($device_count > 0): ?>
                            <form method="post" action="controller.php?action=revoke_devices&id=<?= $id ?>">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-danger" data-confirm="Sign out all of this account's remembered devices?">Sign out remembered devices</button>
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
