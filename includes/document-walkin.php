<?php
/**
 * Walk-in Issuance helpers (docs/plans/DOCREQ_REVISION_PLAN.md 3.2, 5.2): who can be autofilled, which
 * payment methods the counter takes, how many copies. Shared by the Walk-in tab, its resident search
 * endpoint and the controller's issue_walkin / reprint actions. Loaded by
 * includes/document-requests.php.
 */

require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/money.php';

const DOCREQ_WALKIN_MAX_COPIES = 10;
const DOCREQ_PAYMENT_CASH = 'Cash';      // payment_type row added by scripts/migrations/migrate-docreq-revision.php
const DOCREQ_PAYMENT_BANK = 'Bank Transfer';

/** What a walk-in copy costs, whatever the document (Fees & Validity, setting walkin_copy_fee). */
function docreq_walkin_copy_fee_centavos(): int
{
    return money_parse((string) barangay_setting('walkin_copy_fee')) ?? 0;
}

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
 * PayMongo and Credit/Debit Card (online checkout, not taken at the hall), Cash
 * first.
 *
 * @return array<int, string> id => name
 */
function docreq_walkin_payment_types(PDO $pdo): array
{
    $out = [];
    $stmt = $pdo->prepare('SELECT id, type_name FROM payment_type WHERE type_name NOT IN (?, ?, ?) ORDER BY type_name = ? DESC, id');
    $stmt->execute([...paymongo_type_names(), PAYMENT_TYPE_CARD, DOCREQ_PAYMENT_CASH]);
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
