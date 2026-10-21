<?php
/**
 * Shared "you need a Verified account" block for Document Request and Court Reservation. In practice
 * only a Verified resident whose status is revoked mid-session sees it, before the next
 * revalidate_resident_session() check logs them out.
 * Expects $resident (the live row, or false), $notice_service (plural noun phrase, e.g. "Document
 * requests") and $notice_verb (base-form verb, e.g. "apply"; the gerund is built by appending "ing").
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
            that's done. There is no need to submit anything again in the meantime.
        </p>
    <?php endif; ?>
    <a href="<?= esc(resident_landing_url()) ?>" class="btn btn-secondary">Back to Portal</a>
</div>
