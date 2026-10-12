<?php
/**
 * Public Terms of Service page; the text is in partials/terms-content.php. See privacy-policy.php for
 * what is still a placeholder pending adviser sign-off.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$page_title = 'Terms of Service | Barangay Balibago, Lian, Batangas';
$meta_description = 'The terms for using the Barangay Balibago, Lian online portal: document requests, court reservations, the community census and announcements.';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Terms of Service</h1>
    <p class="text-muted">Last updated: <?= esc(POLICY_LAST_UPDATED) ?></p>
</div>

<?php require __DIR__ . '/partials/terms-content.php'; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
