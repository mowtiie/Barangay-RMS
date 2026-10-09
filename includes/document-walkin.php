<?php
/**
 * =====================================================================
 * WALK-IN ISSUANCE HELPERS  includes/document-walkin.php
 * =====================================================================
 * 2026-10 document request revision, Phase 3 (docs/plans/DOCREQ_REVISION_PLAN.md
 * §3.2, §5.2). Shared by the Walk-in Issuance tab
 * (modules/admin/document-requests/walkin.php), its resident search
 * endpoint (resident-search.php) and the controller's issue_walkin /
 * reprint actions, so "who can be autofilled", "which payment methods
 * the counter takes" and "how many copies" are decided in one place.
 *
 * Loaded by includes/document-requests.php.
 * =====================================================================
 */

const DOCREQ_WALKIN_MAX_COPIES = 10;
const DOCREQ_WALKIN_RECENT_LIMIT = 10;   // the "Issued today" strip
const DOCREQ_PAYMENT_CASH = 'Cash';      // payment_type row added by scripts/migrations/migrate-docreq-revision.php

/**
 * SQL condition (alias `rr`) for a resident the walk-in search may offer
 * and autofill: an active census record of a current resident. Excludes
 * archived, deceased and moved-out residents (no Certificate of Residency
 * for someone who left), and portal self-registrations staff haven't
 * verified (verification_status 'Pending' / 'Rejected'); staff-encoded
 * census records have NULL there.
 */
const DOCREQ_WALKIN_RESIDENT_WHERE =
    "rr.archive IS NULL AND rr.residency_status = 'Active'
     AND (rr.verification_status IS NULL OR rr.verification_status = 'Verified')";

/**
 * The details a walk-in document is issued with, straight from Resident
 * Records, or null if that resident can't be autofilled. The controller
 * uses THIS (never the posted copies of these fields) whenever a
 * resident was picked.
 */
function docreq_walkin_resident(PDO $pdo, int $residentId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT rr.id, rr.firstname, rr.midname, rr.lastname, rr.dob, rr.pob_city, rr.pob_province,
                rr.contact_no, rr.email, rr.sitio, rr.house_no, rr.gender, rr.civil_status, rr.image
           FROM resident_records rr
          WHERE rr.id = ? AND ' . DOCREQ_WALKIN_RESIDENT_WHERE
    );
    $stmt->execute([$residentId]);
    return $stmt->fetch() ?: null;
}

/**
 * Payment methods offered at the counter: every payment_type except
 * PayMongo (an online checkout, not something taken at the hall), Cash
 * first.
 *
 * @return array<int, string> id => name
 */
function docreq_walkin_payment_types(PDO $pdo): array
{
    $out = [];
    $stmt = $pdo->prepare('SELECT id, type_name FROM payment_type WHERE type_name <> ? ORDER BY type_name = ? DESC, id');
    $stmt->execute([PAYMENT_TYPE_PAYMONGO, DOCREQ_PAYMENT_CASH]);
    foreach ($stmt as $row) {
        $out[(int) $row['id']] = $row['type_name'];
    }
    return $out;
}

/**
 * A resident's issued, still-valid documents (online or walk-in), for the
 * walk-in form's soft "already has this" warning (plan §7: walk-ins don't
 * apply the duplicate rule, staff decide, but they should know).
 *
 * @return array<int, array{ref: string, doc_type: int, purpose_id: ?int, purpose: string, valid_until: ?string}>
 */
function docreq_valid_documents_for_resident(PDO $pdo, int $residentId): array
{
    $stmt = $pdo->prepare(
        'SELECT dr.* FROM document_request dr
           JOIN document_request_status s ON s.id = dr.docreq_status
          WHERE dr.resident_id = ? AND dr.archive IS NULL AND s.status_name = ?
          ORDER BY dr.issued_at DESC'
    );
    $stmt->execute([$residentId, DOCREQ_STATUS_COMPLETED]);

    $out = [];
    foreach ($stmt as $r) {
        $until = docreq_valid_until($r);
        if (docreq_is_past_validity($until)) {
            continue;
        }
        $out[] = [
            'ref'         => $r['ref_code'],
            'doc_type'    => (int) $r['doc_type'],
            'purpose_id'  => $r['purpose_id'] !== null ? (int) $r['purpose_id'] : null,
            'purpose'     => (string) $r['docreq_purpose'],
            'valid_until' => $until,
        ];
    }
    return $out;
}

/** Whole years between $dob and today, or null. */
function docreq_age(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime('today'))->y;
    } catch (Exception $e) {
        return null;
    }
}
