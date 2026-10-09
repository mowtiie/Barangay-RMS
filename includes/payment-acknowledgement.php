<?php
/**
 * =====================================================================
 * ELECTRONIC PAYMENT ACKNOWLEDGEMENT  includes/payment-acknowledgement.php
 * =====================================================================
 * 2026-10, per adviser: a resident who pays online through PayMongo is
 * emailed an acknowledgement of the payment. PayMongo's own receipt
 * doesn't cover this: our Links checkout collects no email address.
 *
 * Titled "Electronic Payment Acknowledgement", NOT "Official Receipt"
 * (decided 2026-10)  a barangay's Official Receipt is the
 * COA-accountable printed form, which this system does not issue.
 *
 * FLOW (outbox pattern, table `email_log`):
 *   1. QUEUE  modules/webhooks/paymongo-webhook.php calls
 *      payment_ack_queue() right after it inserts the PayMongo
 *      transactions row, inside the same DB transaction. It only writes
 *      a row: SMTP can take seconds, and PayMongo retries slow webhooks.
 *      The row's dedupe_key means a retried delivery can't queue twice.
 *   2. SEND  email_process_queue() claims each due row and sends it.
 *      Triggers, all sharing the same claim, so none can double-send:
 *        - scripts/cron/send-queued-emails.php from cron (every 5 minutes)
 *        - maybe_send_queued_emails(), piggybacked on staff page loads
 *        - maybe_send_resident_emails(), on the paying resident's own
 *          page loads, so the email usually goes out as soon as they
 *          come back from PayMongo
 *   3. RETRY  a failed send is retried up to EMAIL_MAX_ATTEMPTS times,
 *      EMAIL_RETRY_AFTER_MINUTES apart; rows older than
 *      EMAIL_MAX_AGE_DAYS are never sent (e.g. after restoring an old
 *      backup).
 *
 * Recipient: the resident's ACCOUNT email (resident_records.email),
 * falling back to the request's own email field. Neither on file  the
 * row is recorded as Skipped; a payment is never blocked or rolled back
 * over an email.
 *
 * Contents are deliberately minimal (same data-minimisation rule as the
 * QR verification page): acknowledgement number, reference code, what
 * was paid for, amount, method, PayMongo reference, date paid, payer
 * name. No birth date, address, or request purpose. The acknowledgement
 * is rebuilt from the payment record each time, so it stays viewable in
 * the portal after its email_log row is purged by data retention.
 * =====================================================================
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/document-requests.php'; // PAYMENT_TYPE_PAYMONGO
require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/report-export.php';     // report_org_lines()  the shared letterhead text

const EMAIL_STATUS_PENDING = 'Pending';
const EMAIL_STATUS_SENDING = 'Sending';
const EMAIL_STATUS_SENT    = 'Sent';
const EMAIL_STATUS_FAILED  = 'Failed';
const EMAIL_STATUS_SKIPPED = 'Skipped'; // no email address on file
const EMAIL_STATUS_LOGGED  = 'Logged';  // mail not configured; saved to uploads/mail-preview/

const EMAIL_MAX_ATTEMPTS = 5;
const EMAIL_RETRY_AFTER_MINUTES = 15;
const EMAIL_STALE_SENDING_MINUTES = 10; // a "Sending" row this old was interrupted; reclaim it
const EMAIL_MAX_AGE_DAYS = 7;
const EMAIL_STAFF_CHECK_THROTTLE_SECONDS = 60;
const EMAIL_RESIDENT_CHECK_THROTTLE_SECONDS = 15;

const PAYMENT_ACK_TITLE = 'Electronic Payment Acknowledgement';
const PAYMENT_ACK_KINDS = ['docreq', 'court'];

/* ---------------------------------------------------------------------
 * Loading an acknowledgement
 * ------------------------------------------------------------------- */

/**
 * The acknowledgement for a document request / court reservation, or
 * null if it has no PayMongo payment on record.
 *
 * @param string $kind 'docreq' | 'court'
 * @param int    $record_id document_request.id / court_reservations.id
 */
function payment_ack_load(PDO $pdo, string $kind, int $record_id): ?array
{
    $sql = match ($kind) {
        'docreq' => 'SELECT t.id AS txn_id, t.amount, t.transac_date, t.firstname, t.midname, t.lastname,
                            dr.id AS record_id, dr.ref_code, dr.resident_id, dr.email AS request_email,
                            dr.paymongo_link_id, dt.doctype_name
                     FROM transactions t
                     JOIN payment_type pt ON pt.id = t.payment_type
                     JOIN document_request dr ON dr.id = t.docreq_id
                     LEFT JOIN document_type dt ON dt.id = dr.doc_type
                     WHERE t.docreq_id = ? AND pt.type_name = ?
                     LIMIT 1',
        'court'  => 'SELECT t.id AS txn_id, t.amount, t.transac_date, t.firstname, t.midname, t.lastname,
                            cr.id AS record_id, cr.ref_code, cr.resident_id, NULL AS request_email,
                            cr.paymongo_link_id, cr.reservation_date, cr.time_start, cr.time_end, cr.status AS court_status
                     FROM court_reservation_transactions t
                     JOIN payment_type pt ON pt.id = t.payment_type
                     JOIN court_reservations cr ON cr.id = t.reservation_id
                     WHERE t.reservation_id = ? AND pt.type_name = ?
                     LIMIT 1',
        default  => null,
    };
    return $sql === null ? null : payment_ack_fetch($pdo, $kind, $sql, $record_id);
}

/** Same as payment_ack_load(), looked up by the transaction id instead. */
function payment_ack_load_by_txn(PDO $pdo, string $kind, int $txn_id): ?array
{
    $sql = match ($kind) {
        'docreq' => 'SELECT t.id AS txn_id, t.amount, t.transac_date, t.firstname, t.midname, t.lastname,
                            dr.id AS record_id, dr.ref_code, dr.resident_id, dr.email AS request_email,
                            dr.paymongo_link_id, dt.doctype_name
                     FROM transactions t
                     JOIN payment_type pt ON pt.id = t.payment_type
                     JOIN document_request dr ON dr.id = t.docreq_id
                     LEFT JOIN document_type dt ON dt.id = dr.doc_type
                     WHERE t.id = ? AND pt.type_name = ?',
        'court'  => 'SELECT t.id AS txn_id, t.amount, t.transac_date, t.firstname, t.midname, t.lastname,
                            cr.id AS record_id, cr.ref_code, cr.resident_id, NULL AS request_email,
                            cr.paymongo_link_id, cr.reservation_date, cr.time_start, cr.time_end, cr.status AS court_status
                     FROM court_reservation_transactions t
                     JOIN payment_type pt ON pt.id = t.payment_type
                     JOIN court_reservations cr ON cr.id = t.reservation_id
                     WHERE t.id = ? AND pt.type_name = ?',
        default  => null,
    };
    return $sql === null ? null : payment_ack_fetch($pdo, $kind, $sql, $txn_id);
}

/** Runs one of the two lookups above and shapes the result. */
function payment_ack_fetch(PDO $pdo, string $kind, string $sql, int $id): ?array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id, PAYMENT_TYPE_PAYMONGO]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    if ($kind === 'docreq') {
        $item = ($row['doctype_name'] ?: 'Barangay document') . ' fee';
        $detail = null;
    } else {
        $item = 'Court reservation fee';
        $detail = date('D, M j, Y', strtotime($row['reservation_date']))
            . ' · ' . date('g:i A', strtotime($row['time_start']))
            . ' – ' . date('g:i A', strtotime($row['time_end']));
    }

    return [
        'kind'          => $kind,
        'record_id'     => (int) $row['record_id'],
        'txn_id'        => (int) $row['txn_id'],
        'number'        => payment_ack_number($kind, (int) $row['txn_id'], (string) $row['transac_date']),
        'ref_code'      => (string) $row['ref_code'],
        'item'          => $item,
        'item_detail'   => $detail,
        'amount'        => (float) $row['amount'],
        'paid_at'       => (string) $row['transac_date'],
        'payer'         => trim($row['firstname'] . ' ' . ($row['midname'] ? $row['midname'] . ' ' : '') . $row['lastname']),
        'paymongo_ref'  => $row['paymongo_link_id'] ?: null,
        'resident_id'   => $row['resident_id'] !== null ? (int) $row['resident_id'] : null,
        'request_email' => $row['request_email'] ?: null,
        // Court only: the reservation's status when the email is built. Payment
        // confirms it (2026-10 revision) unless the slot was gone (refund due).
        'court_status'  => $row['court_status'] ?? null,
    ];
}

/**
 * Acknowledgement number, e.g. EPA-DR-2026-000123 (document request) or
 * EPA-CR-2026-000045 (court reservation). Derived from the transaction
 * id, so it never changes and needs no column of its own; the DR/CR part
 * keeps the two transaction tables' ids from colliding.
 */
function payment_ack_number(string $kind, int $txn_id, string $paid_at): string
{
    return sprintf('EPA-%s-%s-%06d', $kind === 'court' ? 'CR' : 'DR', date('Y', strtotime($paid_at) ?: time()), $txn_id);
}

/** Absolute portal URL of the resident's own copy, or '' if APP_BASE_URL is unknown. */
function payment_ack_portal_url(array $a): string
{
    $base = defined('APP_BASE_URL') ? APP_BASE_URL : rtrim((string) ($GLOBALS['env']['APP_BASE_URL'] ?? ''), '/');
    if ($base === '') {
        return '';
    }
    return $base . '/modules/resident/payment-acknowledgement.php?type=' . $a['kind'] . '&id=' . $a['record_id'];
}

/* ---------------------------------------------------------------------
 * Rendering (inline styles only: email clients ignore <style> blocks)
 * ------------------------------------------------------------------- */

function payment_ack_subject(array $a): string
{
    return PAYMENT_ACK_TITLE . ' ' . $a['number'] . ' (Ref ' . $a['ref_code'] . ')';
}

/**
 * The acknowledgement itself as an HTML block. Used as the email body and
 * on the portal/staff view pages, so all three always match.
 */
/**
 * The acknowledgement's detail rows as label => escaped HTML value. Shared by
 * the printable block below and the email, so both list the same facts.
 */
function payment_ack_rows_html(array $a): array
{
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    return [
        'Acknowledgement no.' => $e($a['number']),
        'Reference code'      => $e($a['ref_code']),
        'Paid for'            => $e($a['item']) . ($a['item_detail'] ? '<br><span style="color:#555;">' . $e($a['item_detail']) . '</span>' : ''),
        'Amount paid'         => '<strong>&#8369;' . $e(number_format($a['amount'], 2)) . '</strong>',
        'Payment method'      => 'Online payment through PayMongo',
        'PayMongo reference'  => $a['paymongo_ref'] ? $e($a['paymongo_ref']) : '—',
        'Date and time paid'  => $e(date('F j, Y g:i A', strtotime($a['paid_at']))),
        'Paid by'             => $e($a['payer']),
    ];
}

function payment_ack_body_html(array $a): string
{
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $rows = payment_ack_rows_html($a);

    $org = report_org_lines();
    $html = '<div style="max-width:560px;margin:0 auto;font-family:Arial,Helvetica,sans-serif;color:#111;background:#fff;border:1px solid #ddd;border-radius:6px;padding:24px;">'
        . '<div style="text-align:center;border-bottom:3px double #111;padding-bottom:12px;margin-bottom:16px;">';
    foreach ($org as $i => $line) {
        $html .= $i === count($org) - 1
            ? '<div style="font-size:18px;font-weight:bold;margin-top:2px;">' . $e($line) . '</div>'
            : '<div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;">' . $e($line) . '</div>';
    }
    $html .= '</div>'
        . '<h1 style="font-size:17px;text-align:center;margin:0 0 4px;">' . $e(PAYMENT_ACK_TITLE) . '</h1>'
        . '<p style="text-align:center;font-size:13px;color:#555;margin:0 0 16px;">We received your online payment. Thank you.</p>'
        . '<table role="presentation" style="width:100%;border-collapse:collapse;font-size:14px;">';
    foreach ($rows as $label => $value) {
        $html .= '<tr>'
            . '<td style="padding:7px 8px;border-bottom:1px solid #eee;color:#555;width:42%;vertical-align:top;">' . $e($label) . '</td>'
            . '<td style="padding:7px 8px;border-bottom:1px solid #eee;vertical-align:top;">' . $value . '</td>'
            . '</tr>';
    }
    $html .= '</table>'
        . '<p style="font-size:12px;color:#555;margin:16px 0 0;">This is an electronic acknowledgement that your online payment was received. '
        . 'It is not an Official Receipt.</p>'
        . '<p style="font-size:12px;color:#555;margin:8px 0 0;">Questions? Contact the Barangay Hall: '
        . $e(barangay_setting('contact_phone')) . ' · ' . $e(barangay_setting('contact_email')) . '<br>'
        . $e(barangay_setting('contact_address')) . '</p>'
        . '</div>';
    return $html;
}

/** Full HTML email in the shared layout (includes/mail-helper.php). */
function payment_ack_email_html(array $a): string
{
    require_once __DIR__ . '/mail-helper.php';
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $amount = '&#8369;' . $e(number_format($a['amount'], 2));

    $table = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:0 0 4px;">';
    foreach (payment_ack_rows_html($a) as $label => $value) {
        $table .= '<tr>'
            . '<td style="padding:9px 0;border-bottom:1px solid #e5e7eb;color:#6b7280;width:42%;vertical-align:top;font-size:14px;">' . $e($label) . '</td>'
            . '<td style="padding:9px 0;border-bottom:1px solid #e5e7eb;vertical-align:top;font-size:14px;color:#111827;">' . $value . '</td>'
            . '</tr>';
    }
    $table .= '</table>';

    $url = payment_ack_portal_url($a);
    $button = $url !== ''
        ? '<div style="text-align:center;margin:24px 0 4px;">'
            . '<a href="' . $e($url) . '" style="display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 22px;border-radius:6px;">'
            . 'View or print this acknowledgement</a></div>'
        : '';

    return mail_layout(PAYMENT_ACK_TITLE, 'We received your payment of PHP ' . number_format($a['amount'], 2) . ' (Ref ' . $a['ref_code'] . ').',
        '<p style="margin:0 0 4px;">Good day, ' . $e($a['payer']) . ',</p>'
        . '<p style="margin:0;">Thank you. We have received your online payment for <strong>' . $e($a['item']) . '</strong>. '
        . 'Please keep this email for your records.</p>'
        . (($a['court_status'] ?? null) === COURT_STATUS_CONFIRMED
            ? '<p style="margin:12px 0 0;">Your court reservation for <strong>' . $e((string) $a['item_detail']) . '</strong> is <strong>confirmed</strong>.</p>'
            : '')
        . mail_callout(
            '<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#1e3a8a;font-weight:600;">Amount paid</div>'
            . '<div style="font-size:28px;font-weight:700;color:#111827;margin-top:4px;">' . $amount . '</div>'
        )
        . $table
        . $button
        . mail_note('This is an electronic acknowledgement that your online payment was received. '
            . '<strong style="color:#374151;">It is not an Official Receipt.</strong> '
            . 'Please present your reference code when you claim your document or use your reservation.')
    );
}

/** Plain-text alternative for email clients that don't render HTML. */
function payment_ack_email_text(array $a): string
{
    require_once __DIR__ . '/mail-helper.php';
    $lines = [
        'Good day, ' . $a['payer'] . ',',
        '',
        'Thank you. We have received your online payment for ' . $a['item'] . '. Please keep this email for your records.',
        '',
    ];
    if (($a['court_status'] ?? null) === COURT_STATUS_CONFIRMED) {
        $lines[] = 'Your court reservation for ' . $a['item_detail'] . ' is confirmed.';
        $lines[] = '';
    }
    $lines = [...$lines,
        'Acknowledgement no.: ' . $a['number'],
        'Reference code:      ' . $a['ref_code'],
        'Paid for:            ' . $a['item'] . ($a['item_detail'] ? ' (' . $a['item_detail'] . ')' : ''),
        'Amount paid:         PHP ' . number_format($a['amount'], 2),
        'Payment method:      Online payment through PayMongo',
        'PayMongo reference:  ' . ($a['paymongo_ref'] ?: '-'),
        'Date and time paid:  ' . date('F j, Y g:i A', strtotime($a['paid_at'])),
        'Paid by:             ' . $a['payer'],
        '',
    ];
    $url = payment_ack_portal_url($a);
    if ($url !== '') {
        $lines[] = '';
        $lines[] = 'View or print this acknowledgement: ' . $url;
    }
    $lines[] = '';
    $lines[] = 'This is an electronic acknowledgement that your online payment was received. It is NOT an Official Receipt.';
    $lines[] = 'Please present your reference code when you claim your document or use your reservation.';
    return mail_text_layout(PAYMENT_ACK_TITLE, implode("\n", $lines));
}

/**
 * Echoes a standalone, printable page for one acknowledgement. Used by
 * both the resident's and the staff view page (opened in a new tab).
 */
function render_payment_ack_page(array $a): void
{
    $title = PAYMENT_ACK_TITLE . ' ' . $a['number'];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body { margin: 0; padding: 24px 16px; background: #f4f4f4; color-scheme: light; }
        .toolbar { max-width: 560px; margin: 0 auto 16px; text-align: right; }
        .toolbar button { font: inherit; padding: 8px 16px; cursor: pointer; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
    <?= payment_ack_body_html($a) ?>
</body>
</html>
    <?php
}

/* ---------------------------------------------------------------------
 * Queueing
 * ------------------------------------------------------------------- */

/** The resident's account email, else the request's own, else null. */
function payment_ack_recipient(PDO $pdo, ?int $resident_id, ?string $fallback): ?string
{
    if ($resident_id !== null) {
        $stmt = $pdo->prepare('SELECT email FROM resident_records WHERE id = ?');
        $stmt->execute([$resident_id]);
        $email = trim((string) $stmt->fetchColumn());
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
    }
    $fallback = trim((string) $fallback);
    return filter_var($fallback, FILTER_VALIDATE_EMAIL) ? $fallback : null;
}

/**
 * Queue an acknowledgement email for a PayMongo transaction. Writes one
 * row only; it sends nothing. Never throws: called from inside the
 * webhook's payment transaction, and MySQL keeps a transaction usable
 * after a failed statement, so an email problem (even a missing
 * email_log table) can't roll back or fail the payment.
 *
 * @param int|null $requested_by staff user id for a manual resend; null =
 *                 the automatic one (deduplicated per transaction)
 * @return int|null the email_log id, or null if nothing was queued
 */
function payment_ack_queue(PDO $pdo, string $kind, int $txn_id, ?int $requested_by = null): ?int
{
    try {
        $a = payment_ack_load_by_txn($pdo, $kind, $txn_id);
        if ($a === null) {
            return null;
        }
        $to = payment_ack_recipient($pdo, $a['resident_id'], $a['request_email']);

        $stmt = $pdo->prepare(
            'INSERT INTO email_log
                (email_type, transaction_id, court_transaction_id, recipient, subject, status, last_error, dedupe_key, requested_by, date_added, date_modified)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            'payment_ack',
            $kind === 'docreq' ? $txn_id : null,
            $kind === 'court' ? $txn_id : null,
            $to,
            payment_ack_subject($a),
            $to !== null ? EMAIL_STATUS_PENDING : EMAIL_STATUS_SKIPPED,
            $to !== null ? null : 'No email address on file.',
            $requested_by === null ? $kind . ':' . $txn_id : null,
            $requested_by,
        ]);
        return (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        // 23000 on dedupe_key = already queued by an earlier delivery: fine.
        if ($e->getCode() !== '23000') {
            error_log("payment_ack_queue({$kind}, {$txn_id}) failed: " . $e->getMessage());
        }
        return null;
    }
}

/* ---------------------------------------------------------------------
 * Sending
 * ------------------------------------------------------------------- */

/**
 * Claim one row and send it. Returns the row's new status, or null if
 * another trigger already has it / it isn't due. Never throws.
 */
function email_send_row(PDO $pdo, int $email_id): ?string
{
    try {
        // The claim: only one trigger can flip a due row to Sending.
        $claim = $pdo->prepare(
            "UPDATE email_log SET status = 'Sending', attempts = attempts + 1, date_modified = NOW()
             WHERE id = ? AND date_added > NOW() - INTERVAL ? DAY
               AND (status = 'Pending'
                    OR (status = 'Failed' AND attempts < ? AND date_modified < NOW() - INTERVAL ? MINUTE)
                    OR (status = 'Sending' AND date_modified < NOW() - INTERVAL ? MINUTE))"
        );
        $claim->execute([$email_id, EMAIL_MAX_AGE_DAYS, EMAIL_MAX_ATTEMPTS, EMAIL_RETRY_AFTER_MINUTES, EMAIL_STALE_SENDING_MINUTES]);
        if ($claim->rowCount() !== 1) {
            return null;
        }

        $stmt = $pdo->prepare('SELECT transaction_id, court_transaction_id, announcement_id, recipient FROM email_log WHERE id = ?');
        $stmt->execute([$email_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row['announcement_id'] !== null) {
            // An announcement email staff chose to send (includes/announcement-notify.php).
            require_once __DIR__ . '/announcement-notify.php';
            require_once __DIR__ . '/mail-helper.php';
            $built = announcement_email_build($pdo, (int) $row['announcement_id']);
            if ($built === null || !$row['recipient']) {
                $result = ['ok' => false, 'logged' => false, 'error' => $built === null ? 'Announcement not found.' : 'No recipient.'];
            } else {
                $result = mail_send($row['recipient'], $built[0], $built[1], $built[2]);
            }
        } else {
            $a = $row['transaction_id'] !== null
                ? payment_ack_load_by_txn($pdo, 'docreq', (int) $row['transaction_id'])
                : payment_ack_load_by_txn($pdo, 'court', (int) $row['court_transaction_id']);

            if ($a === null || !$row['recipient']) {
                $result = ['ok' => false, 'logged' => false, 'error' => $a === null ? 'Payment record not found.' : 'No recipient.'];
            } else {
                require_once __DIR__ . '/mail-helper.php';
                $result = mail_send($row['recipient'], payment_ack_subject($a), payment_ack_email_html($a), payment_ack_email_text($a));
            }
        }

        $status = $result['ok']
            ? ($result['logged'] ? EMAIL_STATUS_LOGGED : EMAIL_STATUS_SENT)
            : EMAIL_STATUS_FAILED;

        $upd = $pdo->prepare(
            "UPDATE email_log SET status = ?, last_error = ?, date_modified = NOW(),
                    date_sent = IF(? = 'Sent', NOW(), NULL)
             WHERE id = ?"
        );
        $upd->execute([
            $status,
            $result['ok'] ? null : mb_substr((string) $result['error'], 0, 255),
            $status,
            $email_id,
        ]);

        if (!$result['ok']) {
            error_log("Email #{$email_id} failed to send: " . $result['error']);
        }
        return $status;
    } catch (Throwable $e) {
        error_log("email_send_row({$email_id}) failed: " . $e->getMessage());
        return null;
    }
}

/**
 * Send up to $limit due emails (all of them, or only one resident's).
 *
 * @return array<string,int> count per resulting status
 */
function email_process_queue(PDO $pdo, int $limit = 20, ?int $resident_id = null): array
{
    // "Due" = the same condition email_send_row()'s claim re-checks.
    try {
        if ($resident_id === null) {
            $stmt = $pdo->prepare(
                "SELECT e.id FROM email_log e
                 WHERE e.date_added > NOW() - INTERVAL ? DAY
                   AND (e.status = 'Pending'
                        OR (e.status = 'Failed' AND e.attempts < ? AND e.date_modified < NOW() - INTERVAL ? MINUTE)
                        OR (e.status = 'Sending' AND e.date_modified < NOW() - INTERVAL ? MINUTE))
                 ORDER BY e.id LIMIT ?"
            );
            $params = [EMAIL_MAX_AGE_DAYS, EMAIL_MAX_ATTEMPTS, EMAIL_RETRY_AFTER_MINUTES, EMAIL_STALE_SENDING_MINUTES, max(1, $limit)];
        } else {
            $stmt = $pdo->prepare(
                "SELECT e.id FROM email_log e
                 LEFT JOIN transactions t ON t.id = e.transaction_id
                 LEFT JOIN document_request dr ON dr.id = t.docreq_id
                 LEFT JOIN court_reservation_transactions ct ON ct.id = e.court_transaction_id
                 LEFT JOIN court_reservations cr ON cr.id = ct.reservation_id
                 WHERE (dr.resident_id = ? OR cr.resident_id = ?)
                   AND e.date_added > NOW() - INTERVAL ? DAY
                   AND (e.status = 'Pending'
                        OR (e.status = 'Failed' AND e.attempts < ? AND e.date_modified < NOW() - INTERVAL ? MINUTE)
                        OR (e.status = 'Sending' AND e.date_modified < NOW() - INTERVAL ? MINUTE))
                 ORDER BY e.id LIMIT ?"
            );
            $params = [$resident_id, $resident_id, EMAIL_MAX_AGE_DAYS, EMAIL_MAX_ATTEMPTS, EMAIL_RETRY_AFTER_MINUTES, EMAIL_STALE_SENDING_MINUTES, max(1, $limit)];
        }
        foreach ($params as $i => $value) {
            $stmt->bindValue($i + 1, $value, PDO::PARAM_INT);
        }
        $stmt->execute();
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        error_log('email_process_queue: ' . $e->getMessage());
        return [];
    }

    $counts = [];
    foreach ($ids as $id) {
        $status = email_send_row($pdo, (int) $id);
        if ($status !== null) {
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
    }
    return $counts;
}

/** Staff page-load fallback trigger (require_login()), throttled per session. */
function maybe_send_queued_emails(PDO $pdo): void
{
    if ((time() - ($_SESSION['email_queue_checked_at'] ?? 0)) < EMAIL_STAFF_CHECK_THROTTLE_SECONDS) {
        return;
    }
    $_SESSION['email_queue_checked_at'] = time();
    email_process_queue($pdo, 5);
}

/** Resident page-load trigger (require_resident_login()): only their own emails. */
function maybe_send_resident_emails(PDO $pdo, int $resident_id): void
{
    if ((time() - ($_SESSION['email_queue_checked_at'] ?? 0)) < EMAIL_RESIDENT_CHECK_THROTTLE_SECONDS) {
        return;
    }
    $_SESSION['email_queue_checked_at'] = time();
    email_process_queue($pdo, 2, $resident_id);
}

/* ---------------------------------------------------------------------
 * Staff-side status panel (document request + court reservation views)
 * ------------------------------------------------------------------- */

/**
 * The existing module permission that gates viewing / resending an
 * acknowledgement: the same people who can see / process the request
 * or reservation it belongs to. No permission of its own.
 */
function payment_ack_permission(string $kind, string $action): string
{
    return match ([$kind, $action]) {
        ['docreq', 'view']   => 'document_requests.view',
        // document_requests.process was retired with staff review (2026-10
        // revision, Phase 5); resending a resident their own receipt sits
        // with viewing the request.
        ['docreq', 'resend'] => 'document_requests.view',
        ['court', 'view']    => 'court_reservations.view',
        ['court', 'resend']  => 'court_reservations.manage',
    };
}

/** The newest email_log row for an acknowledgement, or null. */
function payment_ack_latest_email(PDO $pdo, array $a): ?array
{
    $stmt = $a['kind'] === 'docreq'
        ? $pdo->prepare('SELECT * FROM email_log WHERE transaction_id = ? ORDER BY id DESC LIMIT 1')
        : $pdo->prepare('SELECT * FROM email_log WHERE court_transaction_id = ? ORDER BY id DESC LIMIT 1');
    try {
        $stmt->execute([$a['txn_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('payment_ack_latest_email: ' . $e->getMessage());
        return null;
    }
}

/** One-line, staff-facing description of an email_log row. */
function payment_ack_email_status_text(?array $email): string
{
    if ($email === null) {
        return 'No email on record (paid before email acknowledgements existed, or the log entry has since been deleted under the data retention schedule).';
    }
    $to = $email['recipient'] ? ' to ' . $email['recipient'] : '';
    return match ($email['status']) {
        EMAIL_STATUS_SENT    => 'Emailed' . $to . ' on ' . date('M j, Y g:i A', strtotime($email['date_sent'] ?: $email['date_modified'])) . '.',
        EMAIL_STATUS_PENDING, EMAIL_STATUS_SENDING => 'Queued — will be emailed' . $to . ' shortly.',
        EMAIL_STATUS_FAILED  => 'Sending' . $to . ' failed (attempt ' . (int) $email['attempts'] . ' of ' . EMAIL_MAX_ATTEMPTS . '): '
                                . ($email['last_error'] ?: 'unknown error')
                                . ((int) $email['attempts'] < EMAIL_MAX_ATTEMPTS ? ' It will be retried automatically.' : ''),
        EMAIL_STATUS_SKIPPED => 'Not emailed — the resident has no email address on file.',
        EMAIL_STATUS_LOGGED  => 'Not emailed — email sending isn\'t set up on this server, so a preview copy was saved instead.',
        default              => 'Status: ' . $email['status'],
    };
}

/**
 * Echoes the "Payment acknowledgement" panel. Nothing if the record has
 * no PayMongo payment. $can_resend = the caller's permission check.
 */
function render_payment_ack_panel(PDO $pdo, string $kind, int $record_id, bool $can_resend): void
{
    $a = payment_ack_load($pdo, $kind, $record_id);
    if ($a === null) {
        return;
    }
    $email = payment_ack_latest_email($pdo, $a);
    $base = BASE_URL . '/modules/admin/payment-acknowledgements/';
    ?>
    <div class="panel section">
        <h2>Payment acknowledgement</h2>
        <p><strong><?= esc($a['number']) ?></strong> · ₱<?= esc(number_format($a['amount'], 2)) ?> paid online on <?= esc(date('M j, Y g:i A', strtotime($a['paid_at']))) ?></p>
        <p class="text-muted"><?= esc(payment_ack_email_status_text($email)) ?></p>
        <div class="action-bar" style="display:flex; gap:var(--spacing-8); flex-wrap:wrap;">
            <a href="<?= esc($base) ?>view.php?type=<?= esc($kind) ?>&id=<?= $record_id ?>" target="_blank" class="btn btn-secondary">View / print</a>
            <?php if ($can_resend): ?>
                <form method="post" action="<?= esc($base) ?>controller.php?action=resend" style="display:inline">
                    <?= csrf_input() ?>
                    <input type="hidden" name="type" value="<?= esc($kind) ?>">
                    <input type="hidden" name="id" value="<?= $record_id ?>">
                    <button type="submit" class="btn btn-secondary"
                            data-confirm="Email this acknowledgement again to the resident's current account email?">Resend email</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
