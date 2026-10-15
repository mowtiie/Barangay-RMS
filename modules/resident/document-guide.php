<?php
/**
 * Public guide to the four documents (no login): what each is for, its fee and validity, the purposes
 * on offer and the steps. Fee, validity and purposes are read from the settings tables, never typed
 * here, so it cannot drift from what the request form charges.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/document-online.php';
require_once __DIR__ . '/../../includes/document-purposes.php';
require_once __DIR__ . '/../../includes/document-details.php'; // DOCREQ_DOCTYPE_*
require_once __DIR__ . '/../../includes/barangay-settings.php';

$about = [
    DOCREQ_DOCTYPE_CLEARANCE => 'States that you have no pending case on record in the barangay. Often asked for with job, business, or permit applications.',
    DOCREQ_DOCTYPE_INDIGENCY => 'Certifies that your household has a low income. Used when applying for financial, medical, or educational assistance.',
    DOCREQ_DOCTYPE_RESIDENCY => 'Certifies that you live in ' . BARANGAY_NAME . '. Used as proof of address.',
    DOCREQ_DOCTYPE_ID         => 'A barangay identification card with your photo, and an emergency contact on the back.',
];
$extra = [
    DOCREQ_DOCTYPE_CLEARANCE => 'Staff check the barangay records first. If one needs a closer look, you will be asked to request it at the barangay hall instead.',
    DOCREQ_DOCTYPE_ID        => 'Have a contact person and their phone number ready for the back of the card.',
];

$docs = $pdo->query('SELECT id, doctype_name FROM document_type ORDER BY id')->fetchAll();
$purposes = docreq_purposes_by_doctype($pdo);
$can_request = feature_enabled('eservice.document_request');
$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

$page_title = 'Documents Guide | Barangay Balibago, Lian, Batangas';
$meta_description = 'The four barangay documents you can get online from Barangay Balibago, Lian: what each is for, its fee, how long it stays valid and how to request it.';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Documents Guide</h1>
    <p class="text-muted">What you can get from <?= esc(BARANGAY_NAME) ?>, what it costs and how to request it.</p>
</div>

<section class="guide-steps" aria-labelledby="guide-steps-title">
    <h2 id="guide-steps-title">How it works</h2>
    <ol class="guide-step-list">
        <li><strong>Register and get verified.</strong> Upload a valid government ID and confirm your location. <a href="<?= esc($portal) ?>/register.php">Create an account</a>, then wait for the barangay to approve it. <a href="<?= esc($portal) ?>/registration-status.php">Check where yours is.</a></li>
        <li><strong>Choose the document and its purpose</strong> on the request form.</li>
        <li><strong>Pay if the document has a fee</strong>, online through PayMongo (GCash, other e-wallets or bank transfer).</li>
        <li><strong>Print your numbered copy.</strong> The document is issued right away, and its QR code lets anyone check it is genuine.</li>
    </ol>
    <p class="text-muted">Prefer to come in? Walk-in requests are issued at the barangay hall: <?= esc(barangay_setting('contact_address')) ?>, <?= esc(barangay_setting('office_hours')) ?>.</p>
</section>

<section class="guide-docs" aria-label="The four documents">
    <?php foreach ($docs as $d):
        $id = (int) $d['id'];
        $name = $d['doctype_name'];
        $availability = docreq_online_availability($id);
        $fee = docreq_fee($id);
        $months = docreq_validity_months($id);
        $presets = docreq_validity_presets();
        $validity = $presets[$months] ?? ($months . ' months');
        $labels = array_values($purposes[$id] ?? []);
        ?>
        <article class="guide-doc">
            <h2><?= esc($name) ?></h2>
            <p><?= esc($about[$name] ?? '') ?></p>
            <dl class="guide-facts">
                <div><dt>Fee</dt><dd><?= $fee > 0 ? 'PHP ' . esc(number_format($fee, 2)) : 'Free' ?></dd></div>
                <div><dt>Valid for</dt><dd><?= $months > 0 ? esc($validity) . " from the date issued" : "Never expires" ?></dd></div>
                <div><dt>Online</dt><dd><?= $availability['ok'] && $can_request ? 'Issued right away' : 'At the barangay hall' ?></dd></div>
            </dl>
            <?php if ($labels): ?>
                <p class="guide-purposes"><strong>Common purposes:</strong> <?= esc(implode(', ', $labels)) ?>, or type your own.</p>
            <?php endif; ?>
            <?php if (!empty($extra[$name])): ?>
                <p class="text-muted"><?= esc($extra[$name]) ?></p>
            <?php endif; ?>
            <?php if (!$availability['ok'] && $availability['message'] !== ''): ?>
                <p class="text-muted"><?= esc($availability['message']) ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>

<?php if ($can_request): ?>
    <p>
        <?php if ($is_resident): ?>
            <a class="btn btn-primary" href="<?= esc($portal) ?>/document-request/index.php">Request a document</a>
        <?php else: ?>
            <a class="btn btn-primary" href="<?= esc($portal) ?>/register.php">Register to request</a>
            <a class="btn btn-secondary" href="<?= esc($portal) ?>/login-page.php" data-login-modal-trigger>Login</a>
        <?php endif; ?>
    </p>
<?php else: ?>
    <div class="alert alert-info" role="status">Online document requests are temporarily unavailable. Please visit the barangay hall.</div>
<?php endif; ?>

<p class="text-muted">More questions? See the <a href="<?= esc($portal) ?>/faq.php">FAQ</a>.</p>

<?php require __DIR__ . '/partials/footer.php'; ?>
