<?php
/**
 * =====================================================================
 * NUMBERED DOCUMENT COPIES  includes/document-copies.php
 * =====================================================================
 * 2026-10 document request revision (docs/plans/DOCREQ_REVISION_PLAN.md §6).
 * Every printed copy the system produces is a `document_copies` row:
 * a copy number, its own QR token (so the verify page can say "Copy 2
 * of 3, printed ..."), and who printed it. Pre-revision documents have
 * no rows and verify by document_request.qr_code_value.
 *
 *   kind 'original'  copies made when the document was issued
 *                    (walk-in: the N printed at the counter)
 *   kind 'reprint'   a walk-in reprinted later
 *   kind 'granted'   an extra online copy staff granted (Phase 4/5)
 *
 * Loaded by includes/document-requests.php.
 * =====================================================================
 */

/**
 * Add $count copies to a request, numbered after its existing ones.
 * Run inside the caller's transaction; the UNIQUE (docreq_id, copy_no)
 * key turns a concurrent double-insert into an error, not a duplicate
 * number. Exactly one of $userId (staff) / $residentId should be set.
 *
 * @return int[] the new copy numbers, ascending
 */
function docreq_add_copies(PDO $pdo, int $docreqId, int $count, string $kind, ?int $userId, ?int $residentId = null): array
{
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(copy_no), 0) FROM document_copies WHERE docreq_id = ?');
    $stmt->execute([$docreqId]);
    $next = (int) $stmt->fetchColumn() + 1;

    $ins = $pdo->prepare(
        'INSERT INTO document_copies (docreq_id, copy_no, kind, qr_token, printed_by_user, printed_by_resident, printed_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    );
    $numbers = [];
    for ($i = 0; $i < $count; $i++, $next++) {
        // Same 128-bit hex shape as qr_code_token() (includes/qr.php),
        // which the verify page tells apart from a 6-char ref code by length.
        $ins->execute([$docreqId, $next, $kind, bin2hex(random_bytes(16)), $userId, $residentId]);
        $numbers[] = $next;
    }
    return $numbers;
}

/**
 * Copy rows of a request, optionally only copy numbers $from..$to.
 * Each row also carries `originals`: how many 'original' copies the
 * request has, which docreq_copy_label() needs.
 */
function docreq_copies(PDO $pdo, int $docreqId, ?int $from = null, ?int $to = null): array
{
    $sql = 'SELECT dc.*, (SELECT COUNT(*) FROM document_copies o WHERE o.docreq_id = dc.docreq_id AND o.kind = \'original\') AS originals
              FROM document_copies dc WHERE dc.docreq_id = ?';
    $params = [$docreqId];
    if ($from !== null && $to !== null) {
        $sql .= ' AND dc.copy_no BETWEEN ? AND ?';
        $params[] = $from;
        $params[] = $to;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY dc.copy_no');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * What a copy says about itself on the printout and the verify page.
 *
 * @param array $copy a docreq_copies() row (needs kind, copy_no, originals)
 * @param int|null $allowed online requests: copies_allowed, the limit frozen
 *        at issue, so an online copy reads "Copy 2 of 3" against the limit,
 *        not against how many happen to exist yet. NOT + copies_granted:
 *        what's printed on the paper must still match the verify page after
 *        staff grant an extra copy (those are 'granted', labelled
 *        "Extra copy"). NULL for walk-ins.
 */
function docreq_copy_label(array $copy, ?int $allowed = null): string
{
    $n = (int) $copy['copy_no'];
    return match ($copy['kind']) {
        'reprint' => "Reprint, Copy $n",
        'granted' => "Extra copy (Copy $n)",
        default   => "Copy $n of " . ($allowed ?? (int) $copy['originals']),
    };
}
