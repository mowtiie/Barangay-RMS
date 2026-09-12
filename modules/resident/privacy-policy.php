<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — PRIVACY POLICY — modules/resident/privacy-policy.php
 * =====================================================================
 * Public, no login required. Added so registration (and every other
 * PII-collecting form: document requests, blotter, survey, court
 * reservation) can point to a real disclosure instead of none, per
 * RA 10173 (Data Privacy Act of 2012) — see CLAUDE.md "Security &
 * compliance". This is a legal/compliance document, not a UI mock:
 * the specifics below (what's collected, who can see it, retention)
 * are drawn from docs/DATABASE_SCHEMA.sql and the role table in
 * CLAUDE.md, not invented copy — keep it in sync if either changes.
 *
 * PLACEHOLDERS — flagged for the adviser/panel, same convention as
 * about.php's history section:
 *   - No Data Protection Officer has been designated yet (RA 10173
 *     Sec. 21 requires one for entities processing personal data at
 *     this scale). Contact routes to the barangay hall in the
 *     meantime.
 *   - Retention periods are stated in general terms (LGU records
 *     retention practice) — confirm exact schedules with the adviser
 *     / barangay records officer before defense.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/barangay-settings.php';

$page_title = 'Privacy Policy — Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Privacy Policy</h1>
    <p class="text-muted">Last updated: <?= esc(date('F Y')) ?></p>
</div>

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
        submit personal data through the portal — you can still transact
        in person at the Barangay Hall.
    </p>
</div>

<div class="section">
    <h2>What We Collect</h2>
    <ul>
        <li><strong>Account &amp; identity:</strong> name, date of birth, gender, civil status, religion, nationality, place of birth, email, contact number, username/password.</li>
        <li><strong>Residency verification:</strong> a photo/scan of one government-issued ID and a one-time GPS location capture at registration, reviewed by an Admin or Secretary before your account is activated.</li>
        <li><strong>Household &amp; census details:</strong> address (house no., sitio), household membership, occupation, voter status and precinct, national ID number, vaccination status — where you provide these (e.g. through the survey or in-person census).</li>
        <li><strong>Service records:</strong> document requests and released documents, court reservations, blotter entries you file or are named in, survey responses, and any payment reference for document fees.</li>
        <li><strong>Usage &amp; security data:</strong> login timestamps and IP-level login attempts (fraud/abuse prevention), and a system-wide audit trail of actions taken on your record by staff.</li>
    </ul>
    <p class="form-help">
        We only ask for what a given service needs — for example, the
        chatbot and public announcements pages require no personal data
        at all.
    </p>
</div>

<div class="section">
    <h2>Why We Collect It</h2>
    <ul>
        <li>To verify you are an actual resident of Barangay Balibago before granting portal access.</li>
        <li>To process the services you request: document issuance, court reservations, blotter filing, and the community survey.</li>
        <li>To maintain the Barangay's census and official records, as required of a local government unit under the Local Government Code.</li>
        <li>To notify you about your requests/reservations (SMS/email) and about barangay announcements.</li>
        <li>To detect fraud, prevent abuse (e.g. repeated failed logins, duplicate survey submissions), and maintain an audit trail of who accessed or changed a record.</li>
    </ul>
</div>

<div class="section">
    <h2>Who Can See Your Data</h2>
    <p>
        Access inside the Record Management System is role-gated — staff
        only see what their role needs, not the whole database:
    </p>
    <ul>
        <li><strong>Barangay Secretary</strong> — resident, household, blotter, document, and revenue records; resident verification; survey review.</li>
        <li><strong>Barangay Chairman</strong> — everything the Secretary can see, plus officials/staff records and the audit trail.</li>
        <li><strong>Barangay Health Worker (BHW)</strong> — survey intake and review only.</li>
        <li><strong>System Administrator</strong> — <em>cannot</em> view resident, household, blotter, document, or revenue records. This role is IT-support only (staff accounts, backups, and the audit trail for troubleshooting) — see the role table in this project's module specification.</li>
    </ul>
    <p>
        We do not sell your data or share it with unrelated third
        parties. Two service providers process a limited slice of data
        on our behalf, strictly to deliver the feature you used:
    </p>
    <ul>
        <li><strong>PayMongo</strong> — processes document-fee payments. The Barangay does not receive or store your card/e-wallet details, only a payment reference and status.</li>
        <li><strong>Our SMS gateway (Semaphore)</strong> — delivers SMS notifications about your document requests and court reservations to the mobile number you provided.</li>
    </ul>
</div>

<div class="section">
    <h2>How We Protect It</h2>
    <ul>
        <li>Passwords are one-way hashed — never stored in plain text and never visible to staff.</li>
        <li>ID photos and other uploads are stored outside the public web folder and cannot be executed as code.</li>
        <li>Every add/update/archive/verification/document-release/reservation decision is written to an audit trail, viewable only by the Chairman and, for troubleshooting, the System Administrator.</li>
        <li>All database queries use parameterized statements to prevent SQL injection, and every state-changing form is protected against cross-site request forgery (CSRF).</li>
    </ul>
</div>

<div class="section">
    <h2>How Long We Keep It</h2>
    <p>
        Records are retained for as long as needed to fulfill the
        purposes above and to comply with the Barangay's records-keeping
        obligations as a local government unit. Removing a record from
        active use (e.g. a resident who moved out or passed away, or an
        archived request) marks it inactive rather than deleting it
        immediately, so official records stay auditable.
        <em>(Placeholder — exact retention schedules to be confirmed with
        the barangay records officer / adviser before defense.)</em>
    </p>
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
    <p>
        To exercise any of these rights, contact us using the details
        below.
    </p>
</div>

<div class="section">
    <h2>Contact Us</h2>
    <p><?= esc(barangay_setting('contact_address')) ?></p>
    <p>Phone: <?= esc(barangay_setting('contact_phone')) ?></p>
    <p>Email: <?= esc(barangay_setting('contact_email')) ?></p>
    <p class="form-help">
        <em>(Placeholder — no Data Protection Officer has been formally
        designated yet; requests are routed through the barangay hall in
        the meantime.)</em>
    </p>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
