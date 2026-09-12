<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — HOME — modules/resident/index.php
 * =====================================================================
 * Public landing page (MODULE_SPEC.md 1.0). No login required to view.
 * Navigation to Services/Announcements/About/Register/Login all lives in
 * the top bar (partials/header.php) — this page is just the welcome
 * copy, not a second set of the same links.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

$page_title = 'Barangay Balibago — Home';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Barangay Balibago</h1>
    <p class="text-muted">Lian, Batangas</p>
</div>

<p>
    Welcome to the Barangay Balibago E-Services Portal — request
    documents, track your applications, reserve the barangay court,
    and stay updated on community announcements, all in one place.
</p>

<?php if ($is_resident): ?>
    <p>Welcome back, <strong><?= esc($_SESSION['username'] ?? 'Resident') ?></strong>!</p>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
