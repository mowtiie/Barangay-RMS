<?php
/**
 * =====================================================================
 * DOCUMENT VALIDITY  includes/document-validity.php
 * =====================================================================
 * 2026-10, per adviser: how long an ISSUED document stays valid for its
 * purpose, per document_type.validity_months, counted from the request's
 * release date. A policy/legal question about the paper document itself
 * ("this Certificate is valid for six (6) months from the date of
 * issue") -- NOT the same thing as data retention (how long WE keep the
 * request's personal data on our side; includes/data-retention.php).
 * Keep the two concepts and their wording separate wherever both appear
 * on the same page (e.g. the resident's own request view).
 *
 * Editable by Chairman/Secretary on the Fees & Validity page
 * (modules/admin/document-settings/), same table/permission as
 * includes/document-fees.php's fee_amount  not the System Administrator,
 * same reasoning (resident-facing service content, not IT config).
 *
 * Required by includes/document-requests.php, so every existing caller
 * of that file already has this.
 * =====================================================================
 */

const DOCREQ_VALIDITY_MIN_MONTHS = 0;   // 0 = never expires
const DOCREQ_VALIDITY_MAX_MONTHS = 120; // 10 years

/**
 * The validity dropdown on Fees & Validity (modules/admin/document-settings/).
 * Any other value within MIN..MAX is entered there as "Custom…" months.
 *
 * @return array<int, string> months => label (0 = never expires)
 */
function docreq_validity_presets(): array
{
    return [
        0  => 'Never expires',
        1  => '1 month',
        3  => '3 months',
        6  => '6 months',
        12 => '1 year',
        24 => '2 years',
        36 => '3 years',
    ];
}

/**
 * Validity period for a document_type id, in months (0 = never expires),
 * or the DB column default if the id doesn't exist. Cached per-request,
 * same convention as docreq_fee().
 */
function docreq_validity_months(int $docTypeId): int
{
    static $months = null;

    if ($months === null) {
        global $pdo;
        $months = [];
        foreach ($pdo->query('SELECT id, validity_months FROM document_type') as $row) {
            $months[(int) $row['id']] = (int) $row['validity_months'];
        }
    }

    return $months[$docTypeId] ?? 6;
}

/**
 * Pure date math: $releasedOn (any strtotime()-parsable date/datetime)
 * plus $validityMonths, or null if $validityMonths is 0 (never expires).
 * Separated from docreq_valid_until() below so modules/verify-document.php
 * (which joins validity_months directly rather than looking it up by
 * doc_type id -- see that file) can use the same math without a DB hit.
 */
function docreq_valid_until_from_months(string $releasedOn, int $validityMonths): ?string
{
    if ($validityMonths <= 0) {
        return null;
    }
    $ts = strtotime($releasedOn);
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d H:i:s', strtotime("+{$validityMonths} months", $ts));
}

/**
 * When a document_request row's document was issued (released): the
 * issued_at column (2026-10, plan S3), falling back to COALESCE(
 * date_modified, date_added) for a row selected without that column.
 * Every "release date" read goes through here. date_modified alone was
 * the old answer, but any later UPDATE to the row (revoke, granting a
 * copy) would move it, and with it the document's valid-until date.
 * The SQL equivalent is COALESCE(dr.issued_at, dr.date_modified, dr.date_added).
 */
function docreq_issued_on(array $r): ?string
{
    return ($r['issued_at'] ?? null) ?: (($r['date_modified'] ?? null) ?: ($r['date_added'] ?? null));
}

/**
 * Convenience wrapper for a document_request row ($r, from `dr.*`): uses
 * the period FROZEN at release (validity_months_at_release  see that
 * column's comment in docs/DATABASE_SCHEMA.sql for why a later policy
 * change must not retroactively change an already-issued document's
 * validity) if present, falling back to the live document_type setting
 * only for a pre-migration row that was never backfilled. Release date
 * comes from docreq_issued_on(), the same helper data-retention,
 * the printout and the verify page use, so it never drifts between them.
 */
function docreq_valid_until(array $r): ?string
{
    $released = docreq_issued_on($r);
    if (!$released) {
        return null;
    }
    $months = array_key_exists('validity_months_at_release', $r) && $r['validity_months_at_release'] !== null
        ? (int) $r['validity_months_at_release']
        : docreq_validity_months((int) $r['doc_type']);
    return docreq_valid_until_from_months($released, $months);
}

/** True if $validUntil (a docreq_valid_until*() result) is in the past. False for null (never expires). */
function docreq_is_past_validity(?string $validUntil): bool
{
    return $validUntil !== null && strtotime($validUntil) < time();
}
