<?php
/**
 * =====================================================================
 * ONLINE DOCUMENT ISSUANCE  includes/document-online.php
 * =====================================================================
 * 2026-10 document request revision, Phase 5 (docs/plans/DOCREQ_REVISION_PLAN.md
 * §3.1, §6, §7). A verified resident's online request is issued instantly:
 * on submit when the document is free, or the moment PayMongo confirms
 * payment (the webhook). No staff review. The resident then prints up to
 * N numbered copies themselves.
 *
 * Shared by the resident controller and pages
 * (modules/resident/document-request/), the PayMongo webhook
 * (modules/webhooks/paymongo-webhook.php) and the staff controller
 * (notify_resident_of_docreq() for revokes). Loaded explicitly, not by
 * init.php: the webhook doesn't use init.php.
 * =====================================================================
 */

require_once __DIR__ . '/document-requests.php';
require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/paymongo-helper.php';
require_once __DIR__ . '/sms-helper.php';
require_once __DIR__ . '/data-retention.php'; // docreq_is_expired(): the print window ends when details are erased
require_once __DIR__ . '/document-signatory.php'; // current_signatory_id(): frozen onto the document at issue

/** How long a just-printed copy can be reopened (a cancelled print dialog, a jammed printer) before it counts as handed out. */
const DOCREQ_COPY_REOPEN_MINUTES = 15;

/** Printable copies per online document (Barangay Settings, plan D5b). Frozen onto each request at issue. */
function docreq_online_copy_limit(): int
{
    return max(1, (int) barangay_setting('docreq_online_copies'));
}

/**
 * Can this document be requested online right now? Free documents always
 * can. A paid one needs PayMongo configured and a fee at or above
 * PayMongo's ₱100 minimum: there is no pay-at-the-counter fallback for an
 * online request any more (plan D1), so anything else is "request it at
 * the barangay hall" instead of a form that would fail at the end.
 *
 * @return array{ok: bool, fee: float, message: string}
 */
function docreq_online_availability(int $docTypeId): array
{
    $fee = docreq_fee($docTypeId);
    if ($fee <= 0) {
        return ['ok' => true, 'fee' => 0.0, 'message' => ''];
    }
    if (!paymongo_is_configured()) {
        return ['ok' => false, 'fee' => $fee, 'message' => 'Online payment isn\'t available right now. Request it at the barangay hall.'];
    }
    if ($fee * 100 < PAYMONGO_MIN_AMOUNT_CENTAVOS) {
        return ['ok' => false, 'fee' => $fee, 'message' => 'Its fee is below the ₱' . number_format(PAYMONGO_MIN_AMOUNT_CENTAVOS / 100, 0) . ' online-payment minimum, so it can only be requested at the barangay hall.'];
    }
    return ['ok' => true, 'fee' => $fee, 'message' => ''];
}

/**
 * Issue an online request: Completed, QR token, issue date, validity,
 * copy limit and signatory (includes/document-signatory.php) frozen now. Run inside the caller's transaction. Guarded on
 * the current status so a repeated webhook delivery can't re-issue.
 *
 * @return bool true if this call issued it
 */
function docreq_issue_online(PDO $pdo, int $id, int $docTypeId, string $transacStatus): bool
{
    $stmt = $pdo->prepare(
        'UPDATE document_request
            SET docreq_status = ?, transac_status = ?, qr_code_value = COALESCE(qr_code_value, ?),
                issued_at = NOW(), validity_months_at_release = ?, copies_allowed = ?, signatory_id = ?, date_modified = NOW()
          WHERE id = ? AND docreq_status = ?'
    );
    $stmt->execute([
        docreq_status_id($pdo, DOCREQ_STATUS_COMPLETED), $transacStatus, bin2hex(random_bytes(16)),
        docreq_validity_months($docTypeId), docreq_online_copy_limit(), current_signatory_id($pdo),
        $id, docreq_status_id($pdo, DOCREQ_STATUS_AWAITING_PAYMENT),
    ]);
    return $stmt->rowCount() > 0;
}

function docreq_norm_purpose(?string $s): string
{
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $s)));
}

/**
 * A resident's requests that block a new one for the same document +
 * purpose (plan §7): an issued, still-valid document they can still print
 * copies of (online) or hold on paper (walk-in), or one still Awaiting
 * Payment. Revoked, expired, used-up and data-erased ones don't block.
 *
 * @return array<int, array{id: int, ref: string, doc_type: int, purpose_id: ?int, purpose: string, kind: string}>
 *         kind: 'issued' | 'awaiting'
 */
function docreq_blocking_requests(PDO $pdo, int $residentId): array
{
    $stmt = $pdo->prepare(
        'SELECT dr.*, s.status_name,
                (SELECT COUNT(*) FROM document_copies c WHERE c.docreq_id = dr.id) AS used
           FROM document_request dr
           JOIN document_request_status s ON s.id = dr.docreq_status
          WHERE dr.resident_id = ? AND dr.archive IS NULL AND s.status_name IN (?, ?)'
    );
    $stmt->execute([$residentId, DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_AWAITING_PAYMENT]);

    $out = [];
    foreach ($stmt as $r) {
        if ($r['status_name'] === DOCREQ_STATUS_COMPLETED) {
            if (docreq_is_past_validity(docreq_valid_until($r)) || docreq_is_expired($r)) {
                continue;
            }
            if ($r['channel'] === DOCREQ_CHANNEL_ONLINE && $r['copies_allowed'] !== null
                && (int) $r['used'] >= (int) $r['copies_allowed'] + (int) $r['copies_granted']) {
                continue; // all copies used: a new request is the way to get more
            }
        }
        $out[] = [
            'id'         => (int) $r['id'],
            'ref'        => $r['ref_code'],
            'doc_type'   => (int) $r['doc_type'],
            'purpose_id' => $r['purpose_id'] !== null ? (int) $r['purpose_id'] : null,
            'purpose'    => docreq_norm_purpose($r['docreq_purpose']),
            'kind'       => $r['status_name'] === DOCREQ_STATUS_COMPLETED ? 'issued' : 'awaiting',
        ];
    }
    return $out;
}

/**
 * The request blocking this exact document + purpose, or null. "Other"
 * purposes match only on the same text (trimmed, case-insensitive), so
 * "Other" can't be used to get around the rule with a different label.
 */
function docreq_duplicate_block(PDO $pdo, int $residentId, int $docTypeId, ?int $purposeId, ?string $purposeText): ?array
{
    $norm = docreq_norm_purpose($purposeText);
    foreach (docreq_blocking_requests($pdo, $residentId) as $b) {
        if ($b['doc_type'] !== $docTypeId) {
            continue;
        }
        $same = $purposeId !== null
            ? $b['purpose_id'] === $purposeId
            : ($b['purpose_id'] === null && $b['purpose'] !== '' && $b['purpose'] === $norm);
        if ($same) {
            return $b;
        }
    }
    return null;
}

/**
 * Whether the resident can print another copy of their issued online
 * document, and why not.
 *
 * @param array $r   document_request row with status_name
 * @param int $used  copies printed so far
 * @return array{can: bool, allowed: int, left: int, reason: string}
 */
function docreq_print_state(array $r, int $used): array
{
    $allowed = (int) $r['copies_allowed'] + (int) $r['copies_granted'];
    $left = max(0, $allowed - $used);
    $reason = '';
    if (($r['status_name'] ?? '') !== DOCREQ_STATUS_COMPLETED || $r['channel'] !== DOCREQ_CHANNEL_ONLINE || $r['copies_allowed'] === null) {
        $reason = 'This document can\'t be printed here.';
    } elseif (docreq_is_past_validity(docreq_valid_until($r))) {
        $reason = 'This document has passed its validity period. File a new request for a fresh one.';
    } elseif (docreq_is_expired($r)) {
        $reason = 'The printing period for this document has ended and its details were erased under the data retention policy. File a new request if you need it again.';
    } elseif ($left <= 0) {
        $reason = 'You have printed all ' . $allowed . ' copies. File a new request if you need more.';
    }
    return ['can' => $reason === '', 'allowed' => $allowed, 'left' => $left, 'reason' => $reason];
}

/**
 * How a resident's own request reads on My Documents and its detail page:
 * badge label + colour, a one-line note, and whether it belongs under
 * Active (awaiting payment, or issued and still valid) or History. One
 * place so the list and view.php can't drift apart. The resident palette
 * is deliberately not docreq_status_badge_color() (the staff queue's).
 *
 * @param array $r    document_request row with status_name (+ issued_at, validity, copy columns)
 * @param int   $used copies printed so far
 * @return array{state: string, label: string, color: string, note: string, active: bool}
 *         state: awaiting | ready | issued | expired | revoked | closed
 */
function docreq_resident_summary(array $r, int $used): array
{
    $status = $r['status_name'] ?? null;
    $out = fn (string $state, string $label, string $color, string $note, bool $active): array
        => compact('state', 'label', 'color', 'note', 'active');

    if ($status === DOCREQ_STATUS_REVOKED) {
        $on = !empty($r['revoked_at']) ? ' on ' . format_date($r['revoked_at'], 'M d, Y') : '';
        return $out('revoked', 'Revoked', 'var(--color-danger)', 'Revoked by the barangay' . $on . ' · no longer valid', false);
    }
    if ($status === DOCREQ_STATUS_AWAITING_PAYMENT) {
        return $out('awaiting', 'Awaiting payment', 'var(--color-warning)', 'Requested ' . format_date($r['date_added'], 'M d, Y') . ' · waiting for your payment', true);
    }
    if ($status !== DOCREQ_STATUS_COMPLETED) {
        return $out('closed', docreq_status_label($status), 'var(--color-text-light)', 'Filed before online documents became instant · being closed by the barangay', false);
    }

    $issued = format_date(docreq_issued_on($r), 'M d, Y');
    $until = docreq_valid_until($r);
    $valid = $until ? 'valid until ' . format_date($until, 'M d, Y') : 'does not expire';
    if (docreq_is_past_validity($until)) {
        return $out('expired', 'Expired', 'var(--color-text-light)', 'Issued ' . $issued . ' · expired ' . format_date($until, 'M d, Y'), false);
    }
    if ($r['channel'] === DOCREQ_CHANNEL_WALKIN) {
        return $out('issued', 'Issued', 'var(--color-success)', 'Issued at the barangay hall on ' . $issued . ' · ' . $valid, true);
    }
    if ($r['copies_allowed'] !== null) {
        $print = docreq_print_state($r, $used);
        if ($print['can']) {
            return $out('ready', 'Ready to print', 'var(--color-success)', $print['left'] . ' of ' . $print['allowed'] . ' ' . ($print['allowed'] === 1 ? 'copy' : 'copies') . ' left · ' . $valid, true);
        }
        $why = $print['left'] <= 0 ? 'All copies printed' : 'Printing period ended';
        return $out('issued', 'Issued', 'var(--color-success)', $why . ' · ' . $valid, true);
    }
    // Pre-revision online document: one downloadable copy until its data is erased.
    if (!docreq_is_expired($r)) {
        return $out('ready', 'Ready to download', 'var(--color-success)', 'Issued ' . $issued . ' · ' . $valid, true);
    }
    return $out('issued', 'Issued', 'var(--color-success)', 'Download period ended · ' . $valid, true);
}

/**
 * Tell the resident about a change to their document: SMS (respecting
 * their opt-out; a walk-in with no account is always texted) plus the
 * portal bell's unseen flag. Moved here from the staff controller in
 * Phase 5 so the webhook can use it too.
 *
 * @param array  $req      document_request row (id, ref_code, resident_id, contactno)
 * @param string $doc_name document_type.doctype_name
 * @param string $status   DOCREQ_STATUS_COMPLETED (issued) | DOCREQ_STATUS_REVOKED
 * @param string $reason   revoke reason, or ''
 */
function notify_resident_of_docreq(array $req, string $doc_name, string $status, string $reason = ''): void
{
    $msg = match ($status) {
        DOCREQ_STATUS_COMPLETED => "Your {$doc_name} ({$req['ref_code']}) is ready. Print your copies from My Documents in the resident portal.",
        DOCREQ_STATUS_REVOKED   => "Your {$doc_name} ({$req['ref_code']}) was revoked by the barangay and is no longer valid."
            . ($reason !== '' ? ' Reason: ' . $reason : ''),
        default => null,
    };
    if ($msg === null) {
        return;
    }

    global $pdo;

    if (!empty($req['resident_id'])) {
        $pdo->prepare('UPDATE document_request SET resident_seen = 0 WHERE id = ?')->execute([(int) $req['id']]);
        if (!resident_wants_sms($pdo, (int) $req['resident_id'], 'document_request')) {
            return;
        }
    }

    send_sms_notification($req['contactno'] ?? null, $msg);
}
