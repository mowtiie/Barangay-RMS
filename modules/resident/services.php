<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — SERVICES — modules/resident/services.php
 * =====================================================================
 * Overview of the four e-services (MODULE_SPEC.md 1.1), plus Track Your
 * Request and Verify a Document as their own cards alongside them (see
 * the note below). Public — no login required to browse; actually
 * submitting a request will require an account once those pages exist.
 *
 * SCOPE NOTE: Document Request / Tracker (Phase 7A), Survey (Phase 7B),
 * Court Reservation (Phase 8A), and Verify a Document (Phase 14) are all
 * built and linked below. Nothing here still points at coming-soon.php —
 * the chatbot (1.2) is separate from this card set.
 *
 * Request Tracker and Verify a Document are their own cards, not tucked
 * under Document Request as secondary links (an earlier UX pass tried
 * that and it was reverted, 2026-09) — both stay reachable regardless of
 * eservice.document_request, since checking an existing/already-released
 * document doesn't depend on whether new requests are currently open
 * (hence no 'flag' on either below).
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

// 'flag' (optional) — a feature_flags key the System Administrator can
// switch off (module 2.8.4). When it's off, the card shows
// "temporarily unavailable" instead of the button, and the page itself
// redirects back here (includes/role-guard.php require_feature()).
// 'button' (optional) — button label; defaults to "Get Started".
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
        'title' => 'Track Your Request',
        'desc'  => 'Check the status of a document request you\'ve already filed using its reference code.',
        'href'  => 'document-request/tracker.php',
        'button' => 'Track Request',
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
    [
        'icon'  => '&#9989;',
        'title' => 'Verify a Document',
        'desc'  => 'Confirm a released barangay document is genuine using its QR code or reference code.',
        'href'  => '../verify-document.php',
        'button' => 'Verify Document',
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
                    <a href="<?= esc($service['href']) ?>" class="btn btn-primary"><?= esc($service['button'] ?? 'Get Started') ?></a>
                <?php else: ?>
                    <button class="btn btn-secondary" disabled>Temporarily unavailable</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
