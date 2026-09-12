<?php
/**
 * =====================================================================
 * VERIFICATION-REQUIRED NOTICE — modules/resident/partials/verification-notice.php
 * =====================================================================
 * Shared "you need a Verified account for this" block. Document Request
 * and Court Reservation each gate on verification_status = 'Verified'
 * and used to hand-copy this markup with near-identical wording — this
 * partial is the single source instead.
 *
 * In practice a Pending/Rejected resident can't reach this at all:
 * login.php only grants a session once Verified (see its header
 * comment). The only way to land here is a Verified resident whose
 * status gets revoked mid-session, before the next 60s
 * revalidate_resident_session() re-check logs them out — a real but
 * rare edge case, not a routine "browsing while unverified" path.
 *
 * Expects, set by the including page before requiring this file:
 *   $resident        array|false  the live resident_records row (or
 *                                 false/null if it couldn't be loaded)
 *   $notice_service  string       plural noun phrase, e.g. "Document
 *                                 requests" / "Court reservations"
 *   $notice_verb     string       base-form verb, e.g. "apply" / "book"
 *                                 (gerund is built by appending "ing")
 * =====================================================================
 */
?>
<div class="section text-center" style="max-width:560px;margin:0 auto;">
    <div class="feature-card-icon">&#9203;</div>
    <?php if (!$resident): ?>
        <h2>We couldn't load your resident profile</h2>
        <p class="text-muted">Please visit the barangay hall for assistance.</p>
    <?php elseif ($resident['verification_status'] === VERIFICATION_REJECTED): ?>
        <h2>Your registration was not approved</h2>
        <p class="text-muted"><?= esc(ucfirst($notice_service)) ?> need a verified resident profile. Please visit the barangay hall to resolve this before <?= esc($notice_verb) ?>ing.</p>
    <?php else: ?>
        <h2>Your account is pending verification</h2>
        <p class="text-muted">
            <?= esc(ucfirst($notice_service)) ?> open up once barangay staff verify your registration
            (government ID + address check). You'll be able to <?= esc($notice_verb) ?> here as soon as
            that's done — no need to submit anything again in the meantime.
        </p>
    <?php endif; ?>
    <a href="<?= esc(BASE_URL) ?>/modules/resident/services.php" class="btn btn-secondary">Back to Services</a>
</div>
