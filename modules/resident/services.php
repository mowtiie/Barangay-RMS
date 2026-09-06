<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — SERVICES — modules/resident/services.php
 * =====================================================================
 * Overview of the four e-services (MODULE_SPEC.md 1.1). Public — no
 * login required to browse; actually submitting a request will require
 * an account once those pages exist.
 *
 * SCOPE NOTE: Document Request / Tracker (Phase 7A), Survey (Phase 7B),
 * and Court Reservation (Phase 8A) are all built and linked below.
 * Nothing here still points at coming-soon.php — the chatbot (1.2) is
 * separate from this card set.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

// 'flag' (optional) — a feature_flags key the System Administrator can
// switch off (module 2.8.4). When it's off, the card shows
// "temporarily unavailable" instead of a Get Started button, and the
// page itself redirects back here (includes/role-guard.php
// require_feature()). Request Tracker has no flag — residents can always
// check a request they already filed.
$services = [
    [
        'icon'  => '&#128196;',
        'title' => 'Document Request',
        'desc'  => 'Apply online for a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID.',
        'href'  => 'document-request/index.php',
        'flag'  => 'eservice.document_request',
    ],
    [
        'icon'  => '&#128269;',
        'title' => 'Request Tracker',
        'desc'  => 'Check the status of a document request you already submitted — Submission, Evaluation, or Completed.',
        'href'  => 'document-request/tracker.php',
    ],
    [
        'icon'  => '&#128203;',
        'title' => 'Survey',
        'desc'  => 'Help us keep barangay records accurate and up to date by answering the resident survey.',
        'href'  => 'survey/index.php',
        'flag'  => 'eservice.survey',
    ],
    [
        'icon'  => '&#127967;',
        'title' => 'Court Reservation',
        'desc'  => 'Reserve the barangay court/hall for your event — see open dates and submit a request.',
        'href'  => 'court-reservation/index.php',
        'flag'  => 'eservice.court_reservation',
    ],
];

$page_title = 'Services — Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Our E-Services</h1>
    <p class="text-muted">Everything you need from the barangay, available online.</p>
</div>

<div class="grid grid-cols-2">
    <?php foreach ($services as $service): ?>
        <?php $available = empty($service['flag']) || feature_enabled($service['flag']); ?>
        <div class="card feature-card">
            <div class="card-body">
                <div class="feature-card-icon"><?= $service['icon'] ?></div>
                <h3><?= esc($service['title']) ?></h3>
                <p><?= esc($service['desc']) ?></p>
                <?php if ($available): ?>
                    <a href="<?= esc($service['href']) ?>" class="btn btn-primary">Get Started</a>
                <?php else: ?>
                    <button class="btn btn-secondary" disabled>Temporarily unavailable</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
