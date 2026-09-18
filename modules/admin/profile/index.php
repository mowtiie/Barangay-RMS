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

<!-- ===================================================================
     PLACEHOLDER MARKUP — frontend-ui redesigns everything below this
     line (down to </div></div></div> before the closing script). Every
     PHP variable it needs is already defined above:
       $staff  assoc array — ALL of these should be shown (2026-09
               revision: every available field, not a curated subset):
                 fname, mname, lname (name)
                 username, email, contact_no
                 role_label (e.g. "Barangay Secretary" — already a
                   display string, not the raw user_access id)
                 date_added ("Staff since")
                 date_modified ("Last updated" — nullable; this account
                   may never have been edited since creation, so render
                   a sensible placeholder like "—" when it's null rather
                   than omitting the field or printing an empty value)
     No form on this page — read-only display only.
     =================================================================== -->

                <style>
                    .profile-card {
                        background-color: var(--color-surface);
                        border-radius: var(--border-radius-lg);
                        box-shadow: var(--shadow-sm);
                        padding: var(--spacing-32);
                        margin-bottom: var(--spacing-24);
                    }

                    .profile-card h2 {
                        margin-top: 0;
                        margin-bottom: var(--spacing-24);
                        color: var(--color-text);
                    }

                    .profile-detail-grid {
                        display: grid;
                        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
                        gap: var(--spacing-32) var(--spacing-48);
                    }

                    .profile-detail-item {
                        display: flex;
                        flex-direction: column;
                    }

                    .profile-detail-label {
                        font-size: var(--font-size-small);
                        text-transform: uppercase;
                        color: var(--color-text-light);
                        font-weight: var(--font-weight-bold);
                        margin-bottom: var(--spacing-8);
                        letter-spacing: 0.3px;
                    }

                    .profile-detail-value {
                        font-size: var(--font-size-base);
                        color: var(--color-text);
                        font-weight: var(--font-weight-normal);
                        word-break: break-word;
                        line-height: 1.5;
                    }

                    .profile-detail-value.role-badge {
                        display: inline-block;
                        background-color: var(--color-primary);
                        color: var(--color-white);
                        padding: var(--spacing-4) var(--spacing-12);
                        border-radius: var(--border-radius-md);
                        font-size: var(--font-size-small);
                        font-weight: var(--font-weight-bold);
                        width: fit-content;
                    }

                    /* Set via System Users (modules/admin/users/) — this
                       page is read-only, same reason there's no edit
                       form for the fields below (see this file's header
                       comment). */
                    .profile-photo {
                        width: 96px;
                        height: 96px;
                        border-radius: 999px;
                        object-fit: cover;
                        margin-bottom: var(--spacing-24);
                        background: var(--color-surface-2) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%2394a3b8'%3E%3Ccircle cx='12' cy='8.5' r='4'/%3E%3Cpath d='M4 21c0-4.4 3.6-7.5 8-7.5s8 3.1 8 7.5z'/%3E%3C/svg%3E") center / 48px no-repeat;
                    }
                </style>

                <div class="profile-card">
                    <h2>Account Info</h2>
                    <?php if (!empty($staff['profile_pic'])): ?>
                        <img class="profile-photo" src="<?= esc(BASE_URL . '/uploads/' . $staff['profile_pic']) ?>" alt="">
                    <?php else: ?>
                        <div class="profile-photo" aria-hidden="true"></div>
                    <?php endif; ?>
                    <div class="profile-detail-grid">
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Name</div>
                            <div class="profile-detail-value"><?= esc(trim($staff['fname'] . ' ' . $staff['mname'] . ' ' . $staff['lname'])) ?></div>
                        </div>
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Username</div>
                            <div class="profile-detail-value"><?= esc($staff['username']) ?></div>
                        </div>
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Email</div>
                            <div class="profile-detail-value"><?= esc($staff['email'] ?? '—') ?></div>
                        </div>
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Contact Number</div>
                            <div class="profile-detail-value"><?= esc($staff['contact_no'] ?? '—') ?></div>
                        </div>
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Role</div>
                            <div class="profile-detail-value role-badge"><?= esc($staff['role_label']) ?></div>
                        </div>
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Staff Since</div>
                            <div class="profile-detail-value"><?= $staff['date_added'] ? esc(format_date($staff['date_added'], 'M d, Y')) : '—' ?></div>
                        </div>
                        <div class="profile-detail-item">
                            <div class="profile-detail-label">Last Updated</div>
                            <div class="profile-detail-value"><?= $staff['date_modified'] ? esc(format_date($staff['date_modified'], 'M d, Y')) : '—' ?></div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
