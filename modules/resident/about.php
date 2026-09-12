<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — ABOUT — modules/resident/about.php
 * =====================================================================
 * Static barangay info (MODULE_SPEC.md 1.4): history, mission, vision,
 * purpose of the portal. Public — no login required.
 *
 * CONTENT NOTE: the copy below is placeholder text written for this
 * scaffold — swap it for Barangay Balibago's actual history/mission/
 * vision statements before the defense. Nothing else on the page
 * depends on the wording.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$page_title = 'About — Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>About Barangay Balibago</h1>
    <p class="text-muted">Lian, Batangas</p>
</div>

<div class="section">
    <h2>Our History</h2>
    <p>
        Barangay Balibago is one of the barangays of the Municipality of
        Lian, in the Province of Batangas. Like many barangays in the
        region, it has grown from a small farming and fishing community
        into an increasingly connected part of the municipality, while
        keeping the close-knit, community-first character that has
        always defined it.
    </p>
    <p>
        <em>(Placeholder — replace with Barangay Balibago's actual
        founding history and milestones.)</em>
    </p>
</div>

<div class="section">
    <h2>Mission</h2>
    <p>
        To deliver responsive, transparent, and accessible public
        service to every resident of Barangay Balibago — safeguarding
        the welfare of our constituents and promoting the sustainable
        development of our community.
    </p>
</div>

<div class="section">
    <h2>Vision</h2>
    <p>
        A progressive, peaceful, and self-reliant barangay where every
        resident has access to efficient government services, quality
        education, a safe environment, and opportunities to thrive.
    </p>
</div>

<div class="section">
    <h2>About This Portal</h2>
    <p>
        This E-Services Portal was built to bring Barangay Balibago's
        census records and everyday transactions online — so residents
        can request documents, track applications, take part in the
        community survey, reserve the barangay court, and stay informed
        through announcements, without needing to make a trip to the
        barangay hall for every step.
    </p>
    <p>
        It was developed as a capstone project by BSIT students of STI
        College Balayan, in partnership with the officials and staff of
        Barangay Balibago.
    </p>
</div>

<div class="section">
    <h2>Contact Us</h2>
    <p><?= esc(barangay_setting('contact_address')) ?></p>
    <p>Phone: <?= esc(barangay_setting('contact_phone')) ?></p>
    <p>Email: <?= esc(barangay_setting('contact_email')) ?></p>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
