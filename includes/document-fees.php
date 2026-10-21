<?php
/**
 * The peso fee of each of the 4 documents, read from document_type.fee_amount (2.6.1 Document Fee
 * Settings), so the Chairman/Secretary can change it without a deploy. The System Administrator
 * deliberately cannot (CLAUDE.md). docreq_fee() is the one function every caller uses.
 * PayMongo's Links API has a minimum charge of PHP 100 and cannot process PHP 0, so a document priced
 * below that cannot be paid through PayMongo checkout; the resident controller catches the API error
 * and falls back to "pay at the counter". The Fees page warns about this but does not block saving.
 */

/**
 * Fee for a document_type id, in pesos, or 0.00 if the id doesn't exist.
 *
 * Cached per-request (a static array, not persisted), this can be
 * called several times rendering one page (once per dropdown option
 * plus once for the total), and the fee schedule never changes mid-
 * request.
 */
function docreq_fee_centavos(int $docTypeId): int
{
    static $fees = null;

    if ($fees === null) {
        global $pdo;
        $fees = [];
        foreach ($pdo->query('SELECT id, fee_amount FROM document_type') as $row) {
            $fees[(int) $row['id']] = money_to_centavos($row['fee_amount']);
        }
    }

    return $fees[$docTypeId] ?? 0;
}

function docreq_fee(int $docTypeId): float
{
    return docreq_fee_centavos($docTypeId) / 100;
}

/**
 * The earlier walk-in-is-free plan (replaced, docs/plans/DOCREQ_REVISION_PLAN.md 5.2), confirmed with barangay officials:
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
