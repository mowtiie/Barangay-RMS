<?php
/**
 * =====================================================================
 * PRIVACY POLICY BODY  modules/resident/partials/privacy-content.php
 * =====================================================================
 * The policy text itself, with no page chrome. Single source of truth,
 * included by:
 *   - privacy-policy.php (the standalone public page, footer link)
 *   - register.php (the read-before-you-register consent modal)
 * Edit the wording HERE  both places update together.
 * =====================================================================
 */
?>
<div class="section">
    <p>
        Barangay Balibago, Lian, Batangas ("the Barangay") operates this
        E-Services Portal to digitize census records and deliver barangay
        services online. This policy explains what personal data we
        collect through the portal, why, who can see it, and the rights
        you have over it under the <strong>Data Privacy Act of 2012
        (Republic Act No. 10173)</strong>.
    </p>
    <p>
        By registering an account or using any service on this portal,
        you acknowledge this policy. If you do not agree, please do not
        submit personal data through the portal  you can still transact
        in person at the Barangay Hall.
    </p>
</div>

<div class="section">
    <h2>What We Collect</h2>
    <ul>
        <li><strong>Account &amp; identity:</strong> name, date of birth, gender, civil status, religion, nationality, place of birth, email, contact number, username/password.</li>
        <li><strong>Residency verification:</strong> a photo/scan of one government-issued ID and a one-time GPS location capture at registration (your coordinates and how accurate your device said they were, plus whether that point is inside the <?= esc(BARANGAY_NAME) ?> boundary), reviewed by the Barangay Secretary before your account is activated. The location is shown on a map inside this system; map images are loaded from OpenStreetMap, which sees the general area being viewed but not your exact coordinates.</li>
        <li><strong>Household &amp; census details:</strong> address (house no., sitio), household membership, occupation, employment status, highest education reached, voter status and precinct, national ID number, vaccination status, and yes/no sector markers (person with disability, solo parent, overseas Filipino worker, out-of-school youth)  where you provide these (e.g. through the survey or in-person census). Disability is sensitive personal information: it is only a yes/no marker, it is seen only by authorized barangay staff, and it is never printed on a document or shown on the portal.</li>
        <li><strong>Details of people in your household:</strong> if you are a verified resident you may tell us a household member&rsquo;s name, date of birth, gender, civil status, position in the family, occupation, employment, education and, optionally, mobile number. We never ask for ID numbers, photos, voter or health information this way. Barangay staff review every such report before anything in the official record changes, and the report is deleted from the review queue after the review, like any survey submission.</li>
        <li><strong>Service records:</strong> document requests and released documents, court reservations, blotter entries you file or are named in, survey responses, and any payment reference for document fees.</li>
        <li><strong>Usage &amp; security data:</strong> login timestamps and IP-level login attempts (fraud/abuse prevention), and a system-wide audit trail of actions taken on your record by staff.</li>
    </ul>
    <p class="form-help">
        We only ask for what a given service needs  for example, the
        chatbot and public announcements pages require no personal data
        at all.
    </p>
</div>

<div class="section">
    <h2>Why We Collect It</h2>
    <ul>
        <li>To verify you are an actual resident of <?= esc(BARANGAY_NAME) ?> before granting portal access.</li>
        <li>To process the services you request: document issuance, court reservations, blotter filing, and the community survey.</li>
        <li>To maintain the Barangay's census and official records, as required of a local government unit under the Local Government Code.</li>
        <li>To notify you about your requests/reservations (SMS/email) and about barangay announcements.</li>
        <li>To detect fraud, prevent abuse (e.g. repeated failed logins, duplicate survey submissions), and maintain an audit trail of who accessed or changed a record.</li>
    </ul>
</div>

<div class="section">
    <h2>Who Can See Your Data</h2>
    <p>
        Access inside the Record Management System is role-gated  staff
        only see what their role needs, not the whole database:
    </p>
    <ul>
        <li><strong>Barangay Secretary</strong>  resident, household, blotter, document, and revenue records; resident verification; survey review.</li>
        <li><strong>Barangay Chairman</strong>  everything the Secretary can see, plus officials/staff records and the audit trail.</li>
        <li><strong>Barangay Health Worker (BHW)</strong>  survey intake and review only.</li>
        <li><strong>System Administrator</strong>  <em>cannot</em> view resident, household, blotter, document, or revenue records. This role is IT-support only (staff accounts, backups, and the audit trail for troubleshooting)  see the role table in this project's module specification.</li>
    </ul>
    <p>
        We do not sell your data or share it with unrelated third
        parties. Two service providers process a limited slice of data
        on our behalf, strictly to deliver the feature you used:
    </p>
    <ul>
        <li><strong>PayMongo</strong>  processes document-fee payments. The Barangay does not receive or store your card/e-wallet details, only a payment reference and status.</li>
        <li><strong>Our SMS gateway (Semaphore)</strong>  delivers SMS notifications about your document requests and court reservations to the mobile number you provided.</li>
    </ul>
    <p>
        When you pay a fee online, we email an <strong>Electronic Payment
        Acknowledgement</strong> to your account email. It contains only
        your name, the reference code, what you paid for, the amount, and
        the payment date and reference. It is sent from the Barangay's own
        mailbox on our web hosting, not through a separate email company.
    </p>
</div>

<div class="section">
    <h2>How We Protect It</h2>
    <ul>
        <li>Passwords are one-way hashed  never stored in plain text and never visible to staff.</li>
        <li>When you register, we email you a one-time code to confirm your email address. When you log in, we send a one-time code to your email (or, only if you ask, by SMS to your mobile number) unless you chose "Remember this device" on that browser. Codes expire after 10 minutes and are stored only in a form nobody can read back.</li>
        <li>ID photos and other uploads are stored outside the public web folder and cannot be executed as code.</li>
        <li>Every add/update/archive/verification/document-release/reservation decision is written to an audit trail, viewable only by the Chairman and, for troubleshooting, the System Administrator.</li>
        <li>All database queries use parameterized statements to prevent SQL injection, and every state-changing form is protected against cross-site request forgery (CSRF).</li>
    </ul>
</div>

<div class="section" id="retention">
    <h2>How Long We Keep It</h2>
    <?php require __DIR__ . '/retention-policy.php'; ?>
</div>

<div class="section">
    <h2>Your Rights Under RA 10173</h2>
    <p>As a data subject, you have the right to:</p>
    <ul>
        <li>Be informed that your personal data is being processed (this notice);</li>
        <li>Access the personal data we hold about you;</li>
        <li>Request correction of inaccurate or outdated data;</li>
        <li>Object to processing, and request suspension, withdrawal, blocking, removal, or destruction of your data, subject to the Barangay's legal recordkeeping duties;</li>
        <li>Be indemnified for damages from inaccurate, unlawfully obtained, or unauthorized use of your data;</li>
        <li>Lodge a complaint with the <strong>National Privacy Commission</strong> if you believe your rights have been violated.</li>
    </ul>
    <?php // The standalone "Contact Us" card was removed (2026-10): the portal footer already carries the address, phone and email. ?>
    <p>
        To exercise any of these rights, contact the Barangay Hall. The
        address, phone number and email are in the footer of every page of
        the Portal.
    </p>
</div>
