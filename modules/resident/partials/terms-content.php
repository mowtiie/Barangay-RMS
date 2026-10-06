<?php
/**
 * =====================================================================
 * TERMS OF SERVICE BODY  modules/resident/partials/terms-content.php
 * =====================================================================
 * The policy text itself, with no page chrome. Single source of truth,
 * included by:
 *   - terms-of-service.php (the standalone public page, footer link)
 *   - register.php (the read-before-you-register consent modal)
 * Edit the wording HERE  both places update together. Expects
 * includes/barangay-settings.php to be loaded (contact block below).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/data-retention.php'; // section 6's periods
require_once __DIR__ . '/../../../includes/court-reservations.php'; // section 3's reservation policy (court_policy_items())
?>
<div class="section">
    <p>
        These Terms of Service govern your use of the <?= esc(BARANGAY_NAME) ?> E-Services Portal ("the Portal"). By creating an account or using
        any service on the Portal, you agree to these terms. If you do
        not agree, please do not use the Portal  you can still transact
        in person at the Barangay Hall.
    </p>
</div>

<div class="section">
    <h2>1. Eligibility &amp; Accounts</h2>
    <ul>
        <li>The Portal is for residents of Barangay Balibago, Lian, Batangas. Registration requires a valid government ID and a one-time device location check to confirm residency.</li>
        <li>A new account is <strong>pending verification</strong> until an Admin or Secretary reviews and approves it; access to services is granted only once verified. We may reject an account if the ID or location cannot be confirmed.</li>
        <li>One account per resident. You're responsible for keeping your username and password confidential and for all activity under your account.</li>
        <li>Information you submit must be true, accurate, and your own  impersonating another resident or submitting a fraudulent ID is grounds for account rejection or termination, and may be reported to barangay officials or the police.</li>
    </ul>
</div>

<div class="section">
    <h2>2. Services Offered</h2>
    <ul>
        <li><strong>Document Request</strong>  Barangay Clearance, Certificate of Indigency, Certificate of Residency, and Barangay ID. Online requests from verified residents are issued right away (free documents immediately, others once payment is confirmed), with a set number of printable copies; some documents carry a fee. The Barangay may revoke a document issued in error.</li>
        <li><strong>Court Reservation</strong>  booking the barangay court for a date/time, subject to availability. A reservation is confirmed as soon as its fee is paid; see the reservation policy in section 3. The barangay may block dates for its own use.</li>
        <li><strong>Survey</strong>  voluntary participation in the community survey; submissions are reviewed and may be merged with your existing resident record by a Barangay Health Worker or the Secretary.</li>
        <li><strong>Announcements &amp; Chatbot</strong>  informational only; the chatbot answers common questions with pre-set rules and is not a substitute for official confirmation from barangay staff.</li>
    </ul>
    <p class="form-help">
        Any of these services may be temporarily disabled by the Barangay
        (shown on the Services page as "Temporarily unavailable") without
        affecting documents you already have  you can still view and
        print those, and still see your existing court reservations.
    </p>
</div>

<div class="section">
    <h2>3. Fees &amp; Payment</h2>
    <p>
        Where a document carries a fee, payment is processed through
        <strong>PayMongo</strong>. During development and demonstration,
        payments run in PayMongo's <strong>test mode</strong>  no real
        money is charged. A paid document is issued only once payment is
        confirmed, and a request cancelled before paying is never issued.
        The Barangay does not store your card or
        e-wallet details; see our <a href="<?= esc($portal) ?>/privacy-policy.php">Privacy Policy</a>.
    </p>
    <h3 id="court-policy">Court reservation policy</h3>
    <p>
        You agree to this policy each time you book the court, before you pay:
    </p>
    <ul>
        <?php foreach (court_policy_items() as $item): ?>
            <li><?= esc($item) ?></li>
        <?php endforeach; ?>
    </ul>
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
        operation. A document you print from the Portal is valid as
        printed: each copy is numbered and carries a QR code anyone can
        scan to confirm it is genuine, not revoked, and still valid.
        Reproducing a copy beyond those issued to you is not allowed.
    </p>
</div>

<div class="section">
    <h2>6. Data Retention &amp; Automatic Deletion</h2>
    <p>
        To keep your information secure and to store no more than the
        Barangay needs, personal data on the Portal is <strong>kept only
        for a limited time and then permanently deleted
        automatically</strong>. In particular:
    </p>
    <ul>
        <li>
            An issued document's copies can be printed for
            <strong><?= docreq_retention_days() ?> days</strong>. After that,
            the personal details on the request (date and place of birth,
            email, contact number, and purpose) are permanently erased and
            no more copies can be printed — print your copies within that time.
            A minimal record (reference code, document type, your name, the
            release date, and the fee) is kept so the document's QR code can
            still be verified and barangay transactions remain auditable.
        </li>
        <li>
            Your government ID photo and registration location are deleted
            <?= (int) retention_rules()['resident_id_evidence']['days'] ?> days
            after your registration is reviewed.
        </li>
        <li>
            Rejected or withdrawn requests, rejected registrations, reviewed
            survey forms, and unpaid court reservations are also deleted
            after a set period.
        </li>
    </ul>
    <p>
        Deleted data cannot be recovered. The full schedule — what is
        deleted, when, what is kept, and how backups are handled — is in
        the <a href="<?= esc(BASE_URL) ?>/modules/resident/privacy-policy.php#retention" target="_blank" rel="noopener">Privacy Policy</a>.
        Official census, blotter, and financial records are kept as required
        by law.
    </p>
</div>

<div class="section">
    <h2>7. Changes to These Terms</h2>
    <p>
        We may update these Terms and the Privacy Policy from time to
        time. Continued use of the Portal after an update means you
        accept the revised terms. Material changes will be announced on
        the Portal's Announcements page.
    </p>
</div>

<div class="section">
    <h2>8. Governing Law</h2>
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
