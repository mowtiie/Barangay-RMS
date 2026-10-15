<?php
/**
 * The Privacy Policy text without page chrome: the single source for privacy-policy.php and the
 * consent modal in register.php. Edit the wording here.
 */

require_once __DIR__ . '/../../../includes/barangay-settings.php';
require_once __DIR__ . '/../../../includes/trusted-devices.php'; // TRUSTED_DEVICE_DAYS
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
        <li><strong>Account &amp; identity:</strong> name, date of birth, gender, civil status, religion, nationality, place of birth, email, contact number, username/password, and a record of which version of these Terms and this Privacy Policy you agreed to and when.</li>
        <li><strong>Residency verification:</strong> a photo/scan of one government-issued ID and a one-time GPS location capture at registration (your coordinates and how accurate your device said they were, plus whether that point is inside the <?= esc(BARANGAY_NAME) ?> boundary), reviewed by the Barangay Secretary before your account is activated. The location is shown on a map inside this system; map images are loaded from OpenStreetMap, which sees the general area being viewed but not your exact coordinates.</li>
        <li><strong>Household &amp; census details:</strong> address (house no., sitio), household membership, occupation, employment status, highest education reached, voter status and precinct, and yes/no sector markers (solo parent, overseas Filipino worker, out-of-school youth)  where you provide these (e.g. through the census or in-person census). Barangay Health Workers also record facts about a household (for example its toilet, water source and garbage disposal) and each member&rsquo;s position in the family.</li>
        <li><strong>Sensitive personal information:</strong> RA 10173 gives extra protection to health information, government-issued ID numbers and similar data. We collect only: your government ID number and the photo of your ID; your vaccination status; and a yes/no marker for a person with disability. They are seen only by the staff roles that need them. The disability marker is never printed on a document or shown on the portal. Totals reported to the health office (such as the quarterly community report) are counts only and do not name anyone.</li>
        <li><strong>Barangay ID:</strong> if you request a Barangay ID we also keep a photo for the card (optional with the census, or taken or uploaded at the Barangay Hall), your address, and an emergency contact (name and number). Give an emergency contact only with that person&rsquo;s knowledge.</li>
        <li><strong>Details of people in your household:</strong> if you are a verified resident you may tell us a household member&rsquo;s name, date of birth, gender, civil status, position in the family, occupation, employment, education and, optionally, mobile number. We never ask for ID numbers, photos, voter or health information this way. Barangay staff review every such report before anything in the official record changes, and the report is deleted from the review queue after the review, like any census submission.</li>
        <li><strong>Service records:</strong> document requests and released documents, court reservations, blotter and dispute-settlement entries you file or are named in, census responses, and any payment reference for document fees.</li>
        <li><strong>Usage &amp; security data:</strong> login timestamps and IP-level login attempts (fraud/abuse prevention), and a system-wide audit trail of actions taken on your record by staff. The portal uses a session cookie to keep you signed in. If you tick &ldquo;Remember this device&rdquo;, it also keeps a cookie on that browser for <?= (int) TRUSTED_DEVICE_DAYS ?> days so you are not asked for a login code each time. You can remove it by clearing your browser cookies or signing out your devices in My Profile. We use no advertising or tracking cookies.</li>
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
        <li>To process the services you request: document issuance, court reservations, blotter filing, and the community census.</li>
        <li>To maintain the Barangay's census and official records, as required of a local government unit under the Local Government Code.</li>
        <li>To notify you about your requests/reservations (SMS/email) and about barangay announcements.</li>
        <li>To detect fraud, prevent abuse (e.g. repeated failed logins, duplicate census submissions), and maintain an audit trail of who accessed or changed a record.</li>
    </ul>
</div>

<div class="section">
    <h2>Who Can See Your Data</h2>
    <p>
        Access inside the Record Management System is role-gated  staff
        only see what their role needs, not the whole database:
    </p>
    <ul>
        <li><strong>Barangay Secretary</strong>  resident, household, blotter and dispute records; documents and revenue; court reservations and announcements; resident verification; census review and merging.</li>
        <li><strong>Barangay Chairman</strong>  everything the Secretary can see, plus officials/staff records and the audit trail.</li>
        <li><strong>Barangay Health Worker (BHW)</strong>  collects census and household information: they can add and edit households and enter census forms, and they open a limited, read-only view of a resident (name, birth date, sex, civil status, address, household, family role, work, education and sector markers) for the households of the sitios they cover. They cannot see contact details, ID numbers, voter or health records, and they cannot merge a census. They can also open a pending registration to look at its government ID photo and location and add a recommendation, but only the Secretary or Chairman approves or rejects it. One BHW is designated the Head BHW, who assigns a Health Worker to each sitio.</li>
        <li><strong>System Administrator</strong>  <em>cannot</em> view resident, household, blotter, document, or revenue records. This role is IT-support only (staff accounts, backups, and the audit trail for troubleshooting).</li>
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

<div class="section" id="staff">
    <h2>Barangay Staff and Employees</h2>
    <p>
        This section is for the Barangay's own staff and employees, who use the Record Management System behind the portal.
    </p>
    <ul>
        <li><strong>Staff accounts:</strong> your name, email, username, contact number, role, an optional photo and a hashed password. We also record when you log in, failed login attempts, and the date you agreed to the staff responsibilities notice.</li>
        <li><strong>Employee records:</strong> the Chairman keeps a record of barangay officials and employees: name, date and place of birth, sex, civil status, religion, nationality, contact details, address, position and term, occupation, government ID number, voter and vaccination status, and a photo.</li>
        <li><strong>Your password:</strong> the System Administrator sets a temporary password when your account is created. You must replace it the first time you log in, and after that nobody, including the administrator, knows it. Login codes are sent to your email.</li>
        <li><strong>Who can see it:</strong> the System Administrator manages staff accounts but cannot see resident records. The Chairman sees employee records, reviews the Audit Trail (including the administrator's own actions), and is emailed whenever a staff account is created, changed or archived.</li>
        <li><strong>How long we keep it:</strong> when someone leaves, their account is archived, not deleted, so the activity log can still show who did what. Employee records and the activity log are kept as official records; see the schedule below.</li>
        <li><strong>Your rights:</strong> the rights listed below apply to you as well. Contact the person named in that section.</li>
    </ul>
</div>

<div class="section">
    <h2>How We Protect It</h2>
    <ul>
        <li>Passwords are one-way hashed and never stored in plain text. A resident's password is never visible to staff. Staff accounts are covered in the Barangay Staff and Employees section.</li>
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
    <?php
    $pc_name  = trim(barangay_setting('privacy_contact_name'));
    $pc_phone = trim(barangay_setting('privacy_contact_phone'));
    $pc_email = trim(barangay_setting('contact_email'));
    ?>
    <p>
        To use any of these rights, or to ask how your data is handled, contact
        <?php if ($pc_name !== ''): ?>
            <strong><?= esc($pc_name) ?></strong>, the Barangay&rsquo;s contact person for data privacy<?= $pc_phone !== '' ? ', on <strong>' . esc($pc_phone) . '</strong>' : '' ?><?= $pc_email !== '' ? ' or at <strong>' . esc($pc_email) . '</strong>' : '' ?>,
            or visit the Barangay Hall.
        <?php else: ?>
            the Barangay Hall. The address, phone number and email are in the footer of every page of the Portal.
        <?php endif; ?>
        Please say which right you want to use and give your full name so we
        can find your record. We may ask you to prove who you are before we
        show or change anything.
    </p>
</div>
