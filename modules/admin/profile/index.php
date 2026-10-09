<?php
/**
 * Read-only account info for the logged-in staff member. No edit form: staff account changes have
 * their own audited flow (modules/admin/users/, Administrator only) and a self-service edit here would
 * bypass it. No notification preferences either: staff have no SMS channel, their notifications are
 * the queue-depth bell (includes/staff-notifications.php).
 * require_login() only: every staff role sees its own profile (the rare page every logged-in role can
 * open; see includes/role-guard.php). Reached from the navbar username link, not the sidebar, since it
 * is not an operational module.
 */

require_once __DIR__ . '/../../../includes/init.php';

require_login();

$stmt = $pdo->prepare(
    'SELECT fname, lname, mname, email, username, contact_no,
            profile_pic, date_added, date_modified
     FROM users WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$staff = $stmt->fetch();

if (!$staff) {
    http_response_code(404);
    die('We could not load your profile. Please log in again.');
}

// The session's own user_access is already the display label (e.g.
// "Barangay Secretary"), set as a string by create_session() at login
// (includes/auth-helpers.php)  simpler and just as correct as joining
// user_access for a role that can only ever be "my own, right now".
$staff['role_label'] = $_SESSION['user_access'] ?? '';
$staff['role_badge_color'] = role_badge_color($staff['role_label']);

$page_title = 'My Profile | ' . BARANGAY_NAME . ' RMS';
$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($page_title) ?></title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar(''); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>My Profile</h1>
                    <p class="text-muted">Your account info.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>

                <div class="section">
                    <h2>Account Info</h2>
                    <?php if (!empty($staff['profile_pic'])): ?>
                        <img class="profile-photo" src="<?= esc(BASE_URL . '/uploads/' . $staff['profile_pic']) ?>" alt="">
                    <?php else: ?>
                        <div class="profile-photo" aria-hidden="true"></div>
                    <?php endif; ?>

                    <div class="profile-info-section">
                        <div class="profile-info-section-title">Identity &amp; Account</div>
                        <div class="profile-info-grid">
                            <div class="profile-info-item">
                                <div class="profile-info-label">Full Name</div>
                                <div class="profile-info-value"><?= esc(trim($staff['fname'] . ' ' . $staff['mname'] . ' ' . $staff['lname'])) ?></div>
                            </div>
                            <div class="profile-info-item">
                                <div class="profile-info-label">Username</div>
                                <div class="profile-info-value"><?= esc($staff['username']) ?></div>
                            </div>
                            <div class="profile-info-item">
                                <div class="profile-info-label">Email</div>
                                <div class="profile-info-value"><?= esc($staff['email'] ?? '') ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="profile-info-section">
                        <div class="profile-info-section-title">Contact Information</div>
                        <div class="profile-info-grid">
                            <div class="profile-info-item">
                                <div class="profile-info-label">Contact Number</div>
                                <div class="profile-info-value"><?= esc($staff['contact_no'] ?? '') ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="profile-info-section">
                        <div class="profile-info-section-title">Role &amp; Account Status</div>
                        <div class="profile-info-grid">
                            <div class="profile-info-item">
                                <div class="profile-info-label">Role</div>
                                <div class="profile-info-value"><span class="badge" style="background-color:<?= esc($staff['role_badge_color']) ?>;"><?= esc($staff['role_label']) ?></span></div>
                            </div>
                            <div class="profile-info-item">
                                <div class="profile-info-label">Staff Since</div>
                                <div class="profile-info-value"><?= $staff['date_added'] ? esc(format_date($staff['date_added'], 'M d, Y')) : '' ?></div>
                            </div>
                            <div class="profile-info-item">
                                <div class="profile-info-label">Last Updated</div>
                                <div class="profile-info-value"><?= $staff['date_modified'] ? esc(format_date($staff['date_modified'], 'M d, Y')) : '' ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php render_trusted_devices_section($pdo, 'staff', (int) $_SESSION['user_id'], 'controller.php'); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
