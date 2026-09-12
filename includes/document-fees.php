<?php
/**
 * =====================================================================
 * DOCUMENT FEE SCHEDULE — includes/document-fees.php
 * =====================================================================
 * The peso fee for each of the 4 canonical documents, read from
 * `document_type.fee_amount`. Originally a hardcoded DOCREQ_FEES
 * constant (Phase 10); moved into the database (2.6.1 Document Fee
 * Settings, docs/MODULE_SPEC.md) so the Chairman/Secretary can change a
 * fee without a code deploy — an Administrator explicitly does NOT get
 * this, per the 2026-09 "not a super-user" revision (CLAUDE.md).
 *
 * docreq_fee() is still the one function every caller uses — the
 * PayMongo layer, both document-request controllers, both detail
 * views, and the two "pick a document" dropdowns (resident + admin
 * walk-in form). Signature is unchanged from the constant-array days,
 * so no caller needed to change.
 *
 * NOTE (Phase 10 / PayMongo): PayMongo's Links API has a MINIMUM charge
 * of ₱100.00 and cannot process ₱0.00 at all. Any document whose fee is
 * below ₱100 (or exactly ₱0) can't actually be paid through PayMongo
 * test checkout — create_payment_link() will return an API error, which
 * the resident controller catches and falls back to "pay at the
 * counter". The Document Fee Settings form (modules/admin/document-
 * settings/) warns about this but does not block saving — a barangay
 * may legitimately want a document free and paid at the counter only.
 * =====================================================================
 */

/**
 * Fee for a document_type id, in pesos, or 0.00 if the id doesn't exist.
 *
 * Cached per-request (a static array, not persisted) — this can be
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
