<?php
/**
 * =====================================================================
 * DOCUMENT FEE SCHEDULE — includes/document-fees.php
 * =====================================================================
 * The ONE place the peso fee for each of the 4 canonical documents is
 * defined. Extracted from includes/document-requests.php in Phase 10 so
 * the PayMongo layer (includes/paymongo-helper.php, the resident
 * document-request controller, the webhook) can pull a fee amount
 * WITHOUT dragging in the whole document-request workflow helper
 * (status flow, ref-code generation, badge colours...).
 *
 * includes/document-requests.php require_once's this file and re-exports
 * DOCREQ_FEES / docreq_fee(), so every existing caller keeps working
 * unchanged — nothing that already `require`s document-requests.php
 * needs to change.
 *
 * No dependencies, safe to require from anywhere.
 * =====================================================================
 */

/**
 * Fee per document, in pesos, keyed by document_type.id (1..4 per the
 * canonical list in CLAUDE.md / the DATABASE_SCHEMA.sql seed).
 *
 * DEMO VALUES — the real barangay fee schedule is set by ordinance and
 * should be confirmed before defense. Certificate of Indigency is free
 * by design (it is issued precisely to residents who can't pay fees).
 * A 0.00 fee still writes a transactions row on release, so Revenue
 * Records shows the full issuance history, not just the paid ones.
 *
 * NOTE (Phase 10 / PayMongo): PayMongo's Links API has a MINIMUM charge
 * of ₱100.00 and cannot process ₱0.00 at all. Any document whose fee
 * here is below ₱100 (or exactly ₱0) can't actually be paid through
 * PayMongo test checkout — create_payment_link() will return an API
 * error, which the resident controller catches and falls back to
 * "pay at the counter". For a clean end-to-end PayMongo demo, set the
 * demo fees for Clearance / Residency / Barangay ID to ₱100 or more.
 */
const DOCREQ_FEES = [
    1 => 150.00, // Barangay Clearance
    2 => 100.00, // Certificate of Indigency (normally free — bumped for PayMongo end-to-end testing, see docs/TESTING_GUIDE.md)
    3 => 150.00, // Certificate of Residency
    4 => 100.00, // Barangay ID
];

/**
 * Fee for a document_type id, or 0.00 if the id isn't one of the
 * canonical four (shouldn't happen — the column has an FK).
 */
function docreq_fee(int $docTypeId): float
{
    return DOCREQ_FEES[$docTypeId] ?? 0.00;
}
