<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — COMING SOON — modules/resident/coming-soon.php
 * =====================================================================
 * Shared placeholder for any resident-facing feature that doesn't
 * exist yet (Document Request / Tracker / Survey / Court Reservation —
 * Phase 7-8; resident Login — not yet built). Linked to from
 * services.php and partials/header.php so nothing 404s in the
 * meantime. As each real page is built, point its link/button there
 * directly and this page just stops being reachable from the nav.
 *
 * ?feature= is display-only text, escaped on output — never trusted
 * for any logic.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$feature = trim($_GET['feature'] ?? 'This feature');

$page_title = esc($feature) . ' — Coming Soon';
require __DIR__ . '/partials/header.php';
?>

<div class="section text-center">
    <div class="feature-card-icon">&#128736;&#65039;</div>
    <h1><?= esc($feature) ?> is Coming Soon</h1>
    <p class="text-muted">
        We're still building this feature. Please check back later, or
        visit the barangay hall in the meantime for assistance.
    </p>
    <a href="services.php" class="btn btn-primary">Back to Services</a>
    <a href="index.php" class="btn btn-secondary">Back to Home</a>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
