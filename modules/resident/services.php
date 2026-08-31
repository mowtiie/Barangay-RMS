<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — SERVICES — modules/resident/services.php
 * =====================================================================
 * Overview of the four e-services (MODULE_SPEC.md 1.1). Public — no
 * login required to browse; actually submitting a request will require
 * an account once those pages exist.
 *
 * SCOPE NOTE: Document Request / Tracker / Survey / Court Reservation
 * are Phase 7-8 work (see docs/ROADMAP.md). Their buttons link to
 * coming-soon.php for now — swap each href for the real page as it's
 * built, nothing else on this page needs to change.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$services = [
    [
        'icon'  => '&#128196;',
        'title' => 'Document Request',
        'desc'  => 'Apply online for a Barangay Clearance, Certificate of Indigency, Certificate of Residency, or Barangay ID.',
        'href'  => 'coming-soon.php?feature=' . urlencode('Document Request'),
    ],
    [
        'icon'  => '&#128269;',
        'title' => 'Request Tracker',
        'desc'  => 'Check the status of a document request you already submitted — Submission, Evaluation, or Completed.',
        'href'  => 'coming-soon.php?feature=' . urlencode('Request Tracker'),
    ],
    [
        'icon'  => '&#128203;',
        'title' => 'Survey',
        'desc'  => 'Help us keep barangay records accurate and up to date by answering the resident survey.',
        'href'  => 'coming-soon.php?feature=' . urlencode('Survey'),
    ],
    [
        'icon'  => '&#127967;',
        'title' => 'Court Reservation',
        'desc'  => 'Reserve the barangay court/hall for your event — see open dates and submit a request.',
        'href'  => 'coming-soon.php?feature=' . urlencode('Court Reservation'),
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
        <div class="card feature-card">
            <div class="card-body">
                <div class="feature-card-icon"><?= $service['icon'] ?></div>
                <h3><?= esc($service['title']) ?></h3>
                <p><?= esc($service['desc']) ?></p>
                <a href="<?= esc($service['href']) ?>" class="btn btn-primary">Get Started</a>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
