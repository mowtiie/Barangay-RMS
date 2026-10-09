<?php
/**
 * =====================================================================
 * DOCUMENT FEE SCHEDULE  includes/document-fees.php
 * =====================================================================
 * The peso fee for each of the 4 canonical documents, read from
 * `document_type.fee_amount`. Originally a hardcoded DOCREQ_FEES
 * constant (Phase 10); moved into the database (2.6.1 Document Fee
 * Settings, docs/MODULE_SPEC.md) so the Chairman/Secretary can change a
 * fee without a code deploy  an Administrator explicitly does NOT get
 * this, per the 2026-09 "not a super-user" revision (CLAUDE.md).
 *
 * docreq_fee() is still the one function every caller uses  the
 * PayMongo layer, both document-request controllers, both detail
 * views, and the two "pick a document" dropdowns (resident + admin
 * walk-in form). Signature is unchanged from the constant-array days,
 * so no caller needed to change.
 *
 * NOTE (Phase 10 / PayMongo): PayMongo's Links API has a MINIMUM charge
 * of ₱100.00 and cannot process ₱0.00 at all. Any document whose fee is
 * below ₱100 (or exactly ₱0) can't actually be paid through PayMongo
 * test checkout  create_payment_link() will return an API error, which
 * the resident controller catches and falls back to "pay at the
 * counter". The Document Fee Settings form (modules/admin/document-
 * settings/) warns about this but does not block saving  a barangay
 * may legitimately want a document free and paid at the counter only.
 * =====================================================================
 */

/**
 * Fee for a document_type id, in pesos, or 0.00 if the id doesn't exist.
 *
 * Cached per-request (a static array, not persisted)  this can be
 * called several times rendering one page (once per dropdown option
 * plus once for the total), and the fee schedule never changes mid-
 * request.
 */
function docreq_fee(int $docTypeId): float
{
    static $fees = null;

    if ($fees === null) {
        global $pdo;
        $fees = [];
        foreach ($pdo->query('SELECT id, fee_amount FROM document_type') as $row) {
            $fees[(int) $row['id']] = (float) $row['fee_amount'];
        }
    }

    return $fees[$docTypeId] ?? 0.00;
}

/**
 * The earlier walk-in-is-free plan (replaced, docs/plans/DOCREQ_REVISION_PLAN.md 5.2)  confirmed with barangay officials:
 * a document requested IN PERSON at the barangay hall is free; only an
 * online (resident-portal) request owes document_type.fee_amount.
 *
 * Pass document_request.channel (DOCREQ_CHANNEL_*), straight from the
 * row already fetched. It used to take resident_id (NULL = walk-in), but
 * walk-ins can now link to a resident (2026-10 revision, plan S1).
 *
 * SUPERSEDED in the 2026-10 revision's Phase 3: walk-ins then record the
 * amount actually collected (fee x copies, editable), and this function
 * goes away with the old release flow (docs/plans/DOCREQ_REVISION_PLAN.md §5.2).
 */
function docreq_effective_fee(string $channel, int $docTypeId): float
{
    return $channel === DOCREQ_CHANNEL_WALKIN ? 0.00 : docreq_fee($docTypeId);
}
