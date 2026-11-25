<?php
/**
 * My Profile for every staff role, in two tabs (?tab=details|signin) laid out like the resident's. My Details is read-only (the
 * Administrator manages the name, username and role in Staff Accounts); Security lets the person change their own password, email
 * and phone, and sign out remembered devices (includes/staff-self-service.php). require_login() only: every staff role sees its
 * own profile. Reached from the navbar username link and as the landing page after login.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/staff-self-service.php';
require_once __DIR__ . '/../../../includes/profile-ui.php';

require_login();

$stmt = $pdo->prepare(
    'SELECT fname, lname, mname, email, username, contact_no, profile_pic, date_added, date_modified
     FROM users WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$staff = $stmt->fetch();

if (!$staff) {
    http_response_code(404);
    die('We could not load your profile. Please log in again.');
}

$role_label = (string) ($_SESSION['user_access'] ?? '');
$role_color = role_badge_color($role_label);
$full_name = trim(preg_replace('/\s+/', ' ', $staff['fname'] . ' ' . $staff['mname'] . ' ' . $staff['lname']));
$initials = mb_strtoupper(mb_substr((string) $staff['fname'], 0, 1) . mb_substr((string) $staff['lname'], 0, 1));

$tab = ($_GET['tab'] ?? 'details') === 'signin' ? 'signin' : 'details';
$self = BASE_URL . '/modules/admin/profile/index.php';
$ask = 'Add it from the Security tab, or ask the System Administrator to add';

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
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/profile.css">
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar(''); ?>

            <div class="main-content">
                <div class="profile-wrap">

                    <div class="page-header">
                        <h1>My Profile</h1>
                    </div>

                    <div class="profile-head">
                        <?php if (!empty($staff['profile_pic'])): ?>
                            <img class="profile-photo" src="<?= esc(BASE_URL . '/uploads/' . $staff['profile_pic']) ?>" alt="">
                        <?php else: ?>
                            <div class="profile-initials" aria-hidden="true"><?= esc($initials) ?></div>
                        <?php endif; ?>
                        <div>
                            <h2><?= esc($full_name) ?></h2>
                            <div class="profile-head-line">
                                <span class="badge" style="background-color:<?= esc($role_color) ?>;"><?= esc($role_label) ?></span>
                                <span class="profile-dot">@<?= esc($staff['username']) ?></span>
                                <?php if ($staff['date_added']): ?>
                                    <span class="profile-dot">Staff since <?= esc(format_date($staff['date_added'], 'F Y')) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <nav class="page-tabs" aria-label="My Profile">
                        <a href="<?= esc($self) ?>?tab=details" class="page-tab<?= $tab === 'details' ? ' is-active" aria-current="page' : '' ?>">My Details</a>
                        <a href="<?= esc($self) ?>?tab=signin" class="page-tab<?= $tab === 'signin' ? ' is-active" aria-current="page' : '' ?>">Security</a>
                    </nav>

                    <?php if ($message): ?>
                        <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                    <?php endif; ?>

                    <?php if ($tab === 'details'): ?>
                        <?php
                        render_profile_group('Contact', [
                            'Email' => $staff['email'] ?? '',
                            'Phone number' => $staff['contact_no'] ?? '',
                        ], false, [
                            'Email' => $self . '?tab=signin#change-email',
                            'Phone number' => $self . '?tab=signin#change-phone',
                        ], $ask);
                        render_profile_group('Role and account', [
                            'Role' => $role_label,
                            'Username' => $staff['username'],
                            'Staff since' => $staff['date_added'] ? format_date($staff['date_added'], 'M d, Y') : '',
                            'Last updated' => $staff['date_modified'] ? format_date($staff['date_modified'], 'M d, Y') : '',
                        ], false, [], $ask);
                        ?>
                        <p class="profile-card-intro">Your name, username and role are managed by the System Administrator in Staff Accounts.</p>
                    <?php else: ?>
                        <?php render_profile_security($staff['email'] ?? '', $staff['contact_no'] ?? '', 'This is the contact number the Barangay has on record for you.'); ?>
                        <?php render_trusted_devices_section($pdo, 'staff', (int) $_SESSION['user_id'], 'controller.php'); ?>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
