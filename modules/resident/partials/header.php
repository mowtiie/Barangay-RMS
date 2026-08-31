<?php
/**
 * =====================================================================
 * RESIDENT PORTAL HEADER — modules/resident/partials/header.php
 * =====================================================================
 * Shared <head> + top navbar for every public-facing page (Home,
 * Services, About, Announcements, ...). Include this right after
 * includes/init.php, set $page_title first, and close the page with
 * partials/footer.php.
 *
 * Deliberately a real PHP include (unlike the admin side, where every
 * page currently inlines its own copy of the sidebar — see the
 * "sidebar sync debt" note in CLAUDE.md / project memory). Five-plus
 * resident pages sharing one nav is exactly the case that debt warns
 * about, so this establishes the include pattern from the start here
 * instead of repeating the copy-paste.
 *
 * PUBLIC pages using this partial do NOT call require_login()/
 * require_role() — Home/Services/About/Announcements are open to
 * everyone per docs/MODULE_SPEC.md 1.1/1.3/1.4. The "logged in as
 * resident" branch below is forward-compatible plumbing: no resident
 * login page exists yet (only register.php), so this only actually
 * lights up once that's built. It checks the session the same way
 * includes/role-guard.php documents a future resident session should
 * be set up (user_id + user_access = ROLE_RESIDENT), so it'll work
 * as-is once login exists.
 *
 * Expects (all optional):
 *   $page_title   string  — shown in <title>; defaults below
 * =====================================================================
 */

$page_title = $page_title ?? 'Barangay Balibago Portal';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

// -----------------------------------------------------------------
// Unread-announcements bell (resident, logged in, only)
// -----------------------------------------------------------------
// There's no per-resident "read" tracking table in the schema, and
// CLAUDE.md flags new tables as something to confirm with the adviser
// first — so this uses a session timestamp instead of a schema change.
// "Unread" = posted after the last time this resident viewed the
// announcements list (or the whole session, if they haven't yet).
// Fine for a single-tab session; a real cross-device "seen" state
// would need its own table later if the panel wants to go further.
$unread_count = 0;
$bell_announcements = [];
if ($is_resident) {
    $last_seen = $_SESSION['announcements_last_seen'] ?? '1970-01-01 00:00:00';

    $count_stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM announcements WHERE archive IS NULL AND date_added > ?'
    );
    $count_stmt->execute([$last_seen]);
    $unread_count = (int)$count_stmt->fetchColumn();

    $bell_stmt = $pdo->prepare(
        'SELECT id, announcement_title, date_added FROM announcements
         WHERE archive IS NULL ORDER BY date_added DESC LIMIT 5'
    );
    $bell_stmt->execute();
    $bell_announcements = $bell_stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($page_title) ?></title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
</head>
<body>
    <div class="resident-container">
        <header class="resident-header">
            <div class="resident-navbar">
                <a href="index.php" class="resident-navbar-brand">
                    <span class="resident-logo-placeholder">LOGO</span>
                    Barangay Balibago
                </a>
                <button class="hamburger" aria-label="Toggle menu">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                <nav class="resident-nav-menu">
                    <a href="index.php">Home</a>
                    <a href="services.php">Services</a>
                    <a href="announcements.php">Announcements</a>
                    <a href="about.php">About</a>

                    <div class="resident-nav-auth">
                        <?php if ($is_resident): ?>
                            <div class="notification-bell">
                                <button type="button" class="bell-toggle" aria-label="Notifications">
                                    &#128276;
                                    <?php if ($unread_count > 0): ?>
                                        <span class="badge-count"><?= $unread_count > 9 ? '9+' : (int)$unread_count ?></span>
                                    <?php endif; ?>
                                </button>
                                <div class="notification-dropdown">
                                    <div class="notification-dropdown-header">Announcements</div>
                                    <?php if (empty($bell_announcements)): ?>
                                        <p class="notification-empty">No announcements yet.</p>
                                    <?php else: ?>
                                        <?php foreach ($bell_announcements as $ann): ?>
                                            <a href="announcements.php" class="notification-item">
                                                <div class="notification-item-title"><?= esc($ann['announcement_title']) ?></div>
                                                <div class="notification-item-date"><?= esc(format_date($ann['date_added'], 'M d, Y')) ?></div>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <a href="announcements.php" class="notification-dropdown-footer">View all announcements</a>
                                </div>
                            </div>
                            <span class="resident-welcome">Hi, <?= esc($_SESSION['username'] ?? 'Resident') ?></span>
                            <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1" class="btn btn-secondary btn-sm">Log out</a>
                        <?php else: ?>
                            <a href="register.php" class="btn btn-primary btn-sm">Register</a>
                            <a href="coming-soon.php?feature=Login" class="btn btn-secondary btn-sm">Login</a>
                        <?php endif; ?>
                    </div>
                </nav>
            </div>
        </header>

        <main class="resident-content">
            <div class="resident-content-inner">
