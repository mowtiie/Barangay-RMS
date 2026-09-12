<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — HOME — modules/resident/index.php
 * =====================================================================
 * Public landing page (MODULE_SPEC.md 1.0). No login required to view.
 * Shows Register/Login when logged out, or a welcome + notification
 * bell when a resident session is active (see partials/header.php for
 * how that check works and why it's forward-compatible plumbing —
 * resident login itself isn't built yet).
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

// A short preview of the latest announcements for the "Quick Links"
// section below — full list lives on announcements.php.
$latest_announcements = $pdo->query(
    "SELECT id, announcement_title, date_added FROM announcements
     WHERE archive IS NULL ORDER BY date_added DESC LIMIT 3"
)->fetchAll();

$page_title = 'Barangay Balibago — Home';
require __DIR__ . '/partials/header.php';
?>

<section class="hero">
    <div class="hero-logo-placeholder">LOGO</div>
    <h1>Barangay Balibago</h1>
    <p class="hero-tagline">Lian, Batangas</p>
    <p class="hero-welcome">
        Welcome to the Barangay Balibago E-Services Portal — request
        documents, track your applications, reserve the barangay court,
        and stay updated on community announcements, all in one place.
    </p>

    <div class="hero-actions">
        <?php if ($is_resident): ?>
            <p style="color: var(--color-white); margin-bottom: 0;">
                Welcome back, <strong><?= esc($_SESSION['username'] ?? 'Resident') ?></strong>!
            </p>
        <?php else: ?>
            <a href="register.php" class="btn btn-primary">Register</a>
            <a href="login.php" class="btn btn-secondary">Login</a>
        <?php endif; ?>
    </div>
</section>

<div class="grid grid-cols-3">
    <div class="card feature-card">
        <div class="card-body">
            <div class="feature-card-icon">&#128221;</div>
            <h3>Services</h3>
            <p>Document requests, request tracking, the resident survey, and court reservations.</p>
            <a href="services.php" class="btn btn-primary">View Services</a>
        </div>
    </div>
    <div class="card feature-card">
        <div class="card-body">
            <div class="feature-card-icon">&#128276;</div>
            <h3>Announcements</h3>
            <p>
                <?php if ($is_resident): ?>
                    <?php // Logged-in residents already see the latest posts via the
                    // notification bell above — repeating the same title here
                    // would just be an echo of it, not new information. ?>
                    Catch up on news and updates from the barangay — check the bell above for anything new.
                <?php elseif (empty($latest_announcements)): ?>
                    Stay updated with the latest news from the barangay.
                <?php else: ?>
                    Latest: <em><?= esc($latest_announcements[0]['announcement_title']) ?></em>
                <?php endif; ?>
            </p>
            <a href="announcements.php" class="btn btn-primary">View Announcements</a>
        </div>
    </div>
    <div class="card feature-card">
        <div class="card-body">
            <div class="feature-card-icon">&#8505;&#65039;</div>
            <h3>About</h3>
            <p>Learn about Barangay Balibago's history, mission, and vision.</p>
            <a href="about.php" class="btn btn-primary">Learn More</a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
