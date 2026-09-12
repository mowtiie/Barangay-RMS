<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — TERMS OF SERVICE — modules/resident/terms-of-service.php
 * =====================================================================
 * Public, no login required. Companion to privacy-policy.php — see
 * that file's header comment for why these exist and what's still a
 * placeholder pending adviser sign-off.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$page_title = 'Terms of Service — Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Terms of Service</h1>
    <p class="text-muted">Last updated: <?= esc(date('F Y')) ?></p>
</div>

<div class="section">
    <p>
        These Terms of Service govern your use of Barangay Balibago's
        E-Services Portal ("the Portal"). By creating an account or using
        any service on the Portal, you agree to these terms. If you do
        not agree, please do not use the Portal — you can still transact
        in person at the Barangay Hall.
    </p>
</div>

<div class="section">
    <h2>1. Eligibility &amp; Accounts</h2>
    <ul>
        <li>The Portal is for residents of Barangay Balibago, Lian, Batangas. Registration requires a valid government ID and a one-time device location check to confirm residency.</li>
        <li>A new account is <strong>pending verification</strong> until an Admin or Secretary reviews and approves it; access to services is granted only once verified. We may reject an account if the ID or location cannot be confirmed.</li>
        <li>One account per resident. You're responsible for keeping your username and password confidential and for all activity under your account.</li>
        <li>Information you submit must be true, accurate, and your own — impersonating another resident or submitting a fraudulent ID is grounds for account rejection or termination, and may be reported to barangay officials or the police.</li>
    </ul>
</div>

<div class="section">
    <h2>2. Services Offered</h2>
    <ul>
        <li><strong>Document Request</strong> — Barangay Clearance, Certificate of Indigency, Certificate of Residency, and Barangay ID. Requests are reviewed by staff before release; some documents carry a fee.</li>
        <li><strong>Court Reservation</strong> — booking the barangay court for a date/time, subject to availability and staff approval. The barangay may block dates for its own use.</li>
        <li><strong>Survey</strong> — voluntary participation in the community survey; submissions are reviewed and may be merged with your existing resident record by a Barangay Health Worker or the Secretary.</li>
        <li><strong>Announcements &amp; Chatbot</strong> — informational only; the chatbot answers common questions with pre-set rules and is not a substitute for official confirmation from barangay staff.</li>
    </ul>
    <p class="form-help">
        Any of these services may be temporarily disabled by the Barangay
        (shown on the Services page as "Temporarily unavailable") without
        affecting requests you already filed — you can still track,
        view, or download those, and still see your existing court
        reservations.
    </p>
</div>

<div class="section">
    <h2>3. Fees &amp; Payment</h2>
    <p>
        Where a document carries a fee, payment is processed through
        <strong>PayMongo</strong>. During development and demonstration,
        payments run in PayMongo's <strong>test mode</strong> — no real
        money is charged. A document is not released until payment (when
        required) is confirmed. The Barangay does not store your card or
        e-wallet details; see our <a href="<?= esc($portal) ?>/privacy-policy.php">Privacy Policy</a>.
    </p>
</div>

<div class="section">
    <h2>4. Acceptable Use</h2>
    <ul>
        <li>Do not submit false information, forged IDs, or spoofed location data.</li>
        <li>Do not attempt to access another resident's account or data, or to bypass the Portal's verification or access controls.</li>
        <li>Do not use the document request, blotter, or court reservation features for harassment, fraud, or any unlawful purpose.</li>
        <li>Do not attempt to disrupt, overload, or probe the Portal's systems.</li>
    </ul>
    <p>
        Violation of these terms may result in your account being
        suspended, rejected, or reported, at the Barangay's discretion.
    </p>
</div>

<div class="section">
    <h2>5. Accuracy &amp; Availability</h2>
    <p>
        We make reasonable efforts to keep records and announcements
        accurate and the Portal available, but the Portal is provided
        "as is" without warranty of uninterrupted or error-free
        operation. Official, final copies of any document remain those
        released and stamped by the Barangay in person or via the
        Portal's release process — not a self-printed draft.
    </p>
</div>

<div class="section">
    <h2>6. Changes to These Terms</h2>
    <p>
        We may update these Terms and the Privacy Policy from time to
        time. Continued use of the Portal after an update means you
        accept the revised terms. Material changes will be announced on
        the Portal's Announcements page.
    </p>
</div>

<div class="section">
    <h2>7. Governing Law</h2>
    <p>
        These Terms are governed by the laws of the Republic of the
        Philippines, including the Data Privacy Act of 2012 (RA 10173)
        and the Local Government Code.
    </p>
</div>

<div class="section">
    <h2>Contact Us</h2>
    <p><?= esc(barangay_setting('contact_address')) ?></p>
    <p>Phone: <?= esc(barangay_setting('contact_phone')) ?></p>
    <p>Email: <?= esc(barangay_setting('contact_email')) ?></p>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
