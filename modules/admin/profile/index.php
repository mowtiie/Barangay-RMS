<?php
/**
 * =====================================================================
 * MY PROFILE (staff side) — modules/admin/profile/index.php
 * =====================================================================
 * Phase 17. Read-only account info for the logged-in staff member —
 * name, email, username, contact number, role. No edit form: this
 * mirrors modules/resident/profile/index.php's choice to keep identity
 * fields read-only (staff account edits already have a dedicated,
 * audited flow — modules/admin/users/, Admin-only, logged via
 * log_activity() — a self-service edit here would bypass that).
 *
 * No Notification Preferences section here — unlike the resident
 * profile page, staff have no SMS notification channel today (only
 * residents do; see includes/sms-helper.php). Staff notifications are
 * the in-app queue-depth bell (includes/staff-notifications.php),
 * which isn't a per-user opt-in/out setting.
 *
 * ACCESS: require_login() only, not require_role()/require_permission()
 * — every staff role (Admin/Chairman/Secretary/BHW) can see their own
 * profile; this is the "rare page every logged-in role can see" case
 * that function's own doc comment calls out (includes/role-guard.php).
 *
 * Reached from the navbar's username link (now a real link on every
 * admin page — see components.css's .navbar-identity), not the
 * sidebar: this isn't an operational module, so it doesn't belong in
 * admin_nav_items().
 * =====================================================================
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
// (includes/auth-helpers.php) — simpler and just as correct as joining
// user_access for a role that can only ever be "my own, right now".
$staff['role_label'] = $_SESSION['user_access'] ?? '—';
$staff['role_badge_color'] = role_badge_color($staff['role_label']);

$page_title = 'My Profile — Barangay Balibago RMS';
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
            <?php render_admin_sidebar(''); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>My Profile</h1>
                    <p class="text-muted">Your account info.</p>
                </div>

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
                                <div class="profile-info-value"><?= esc($staff['email'] ?? '—') ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="profile-info-section">
                        <div class="profile-info-section-title">Contact Information</div>
                        <div class="profile-info-grid">
                            <div class="profile-info-item">
                                <div class="profile-info-label">Contact Number</div>
                                <div class="profile-info-value"><?= esc($staff['contact_no'] ?? '—') ?></div>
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
                                <div class="profile-info-value"><?= $staff['date_added'] ? esc(format_date($staff['date_added'], 'M d, Y')) : '—' ?></div>
                            </div>
                            <div class="profile-info-item">
                                <div class="profile-info-label">Last Updated</div>
                                <div class="profile-info-value"><?= $staff['date_modified'] ? esc(format_date($staff['date_modified'], 'M d, Y')) : '—' ?></div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
