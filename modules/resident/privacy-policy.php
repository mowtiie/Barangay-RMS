<?php
/**
 * Public Privacy Policy page (RA 10173); the text is in partials/privacy-content.php. Placeholder to
 * flag for the adviser: check whether a Data Protection Officer has been designated (RA 10173 Sec. 21
 * requires one at this scale). Until one is, contact routes to the barangay hall.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$page_title = 'Privacy Policy | Barangay Balibago, Lian, Batangas';
$meta_description = 'How Barangay Balibago, Lian collects, uses, keeps and protects your personal information on this portal, under the Data Privacy Act of 2012 (RA 10173).';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Privacy Policy</h1>
    <p class="text-muted">Last updated: <?= esc(date('F Y')) ?></p>
</div>

<?php require __DIR__ . '/partials/privacy-content.php'; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
