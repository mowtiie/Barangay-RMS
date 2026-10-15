<?php
/**
 * The BHW's check of a pending registration (resident_records.bhw_check_*). A BHW who knows the
 * household looks at the ID and location and recommends approval or rejection; only the Secretary or
 * Chairman decides (resident_verification.decide). The check is kept after the decision as the audit
 * record. Permission: resident_verification.recommend.
 */

const BHW_CHECK_APPROVE = 'Approve';
const BHW_CHECK_REJECT = 'Reject';
const BHW_CHECK_NOTE_MAX = 255;

/** A small badge for the queue and the review page; "Not checked" when there is no check. */
function registration_check_badge(?string $result): string
{
    if ($result === BHW_CHECK_APPROVE) {
        return '<span class="badge" style="background-color: var(--color-success);">BHW: looks fine</span>';
    }
    if ($result === BHW_CHECK_REJECT) {
        return '<span class="badge" style="background-color: var(--color-danger);">BHW: recommends rejecting</span>';
    }
    return '<span class="text-muted">Not checked</span>';
}
