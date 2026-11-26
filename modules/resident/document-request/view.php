<?php
/**
 * One of the logged-in resident's OWN requests. Ownership is enforced in the query itself, so another
 * resident's id behaves exactly like a nonexistent one (404) and cannot be told apart from it.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php';
require_once __DIR__ . '/../../../includes/document-online.php'; // docreq_print_state()

require_resident_login();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing request id.');
}

$stmt = $pdo->prepare(
    "SELECT dr.*, dt.doctype_name, drs.status_name, pt.type_name AS payment_name
     FROM document_request dr
     LEFT JOIN document_type dt ON dr.doc_type = dt.id
     LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
     LEFT JOIN payment_type pt ON dr.payment_type = pt.id
     WHERE dr.id = ? AND dr.resident_id = ? AND dr.archive IS NULL"
);
$stmt->execute([$id, (int) $_SESSION['user_id']]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    die('Request not found.');
}

// Phase 18: clear this one request's own notification-bell flag too 
// a resident can reach this page straight from the bell dropdown
// without passing through index.php's #my-requests bulk mark-as-seen
// first.
if (!$r['resident_seen']) {
    $pdo->prepare('UPDATE document_request SET resident_seen = 1 WHERE id = ?')->execute([$id]);
}

$status = $r['status_name'];

// Data retention (includes/data-retention.php): a released document can be
// downloaded for docreq_retention_days(), after which its personal details are
// erased and the copy expires.
$expires_at = docreq_download_expires_at($r);
$expired = docreq_is_expired($r);
$fee = docreq_fee((int) $r['doc_type']);

// Document validity (includes/document-validity.php), how long the
// ISSUED document stays valid for its purpose. NOT the same thing as
// $expired above (that's about erasing the request's data on our side).
$valid_until = $status === DOCREQ_STATUS_COMPLETED ? docreq_valid_until($r) : null;
$past_validity = docreq_is_past_validity($valid_until);
$message = get_message();

// PayMongo (Phase 10): if this request is paid online and the payment
// isn't through yet, offer the checkout link again, the resident may
// have closed the tab before paying, or a previous attempt failed.
$is_paymongo = in_array($r['payment_name'], online_payment_type_names(), true);
$show_pay_button = $is_paymongo
    && !empty($r['paymongo_checkout_url'])
    && in_array($r['transac_status'], [DOCREQ_TRANSAC_PENDING, DOCREQ_TRANSAC_FAILED], true)
    && $status !== DOCREQ_STATUS_COMPLETED;
// Electronic Payment Acknowledgement (emailed after a PayMongo payment)
//  null until the webhook has recorded the payment.
$payment_ack = $is_paymongo ? payment_ack_load($pdo, 'docreq', $id) : null;
// An online document issued under the 2026-10 revision is printed from here without a limit; a
// pre-revision one (copies_allowed NULL) keeps its single download.
$copy_mode = $status === DOCREQ_STATUS_COMPLETED && $r['channel'] === DOCREQ_CHANNEL_ONLINE && $r['copies_allowed'] !== null;
$print = $copy_mode ? docreq_print_state($r) : null;
// Same tag as this request's card on My Documents.
$summary = docreq_resident_summary($r, 0);

$page_title = ($r['doctype_name'] ?? 'Document') . ' (' . $r['ref_code'] . ') | ' . BARANGAY_NAME;
$active = 'document_request';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .panel { background: var(--color-surface); padding: var(--spacing-24); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-24); }
    .panel h2 { margin-top: 0; font-size: var(--font-size-large); }
    .panel--action { border-left: 4px solid var(--doc-color); }
    .panel--action > :last-child { margin-bottom: 0; }
    .qr-box { display:flex; gap:var(--spacing-24); flex-wrap:wrap; align-items:flex-start; }
    .qr-box .qr-svg { border:1px solid var(--color-border); padding:8px; background:#fff; border-radius:var(--border-radius-md); }
    .back-link { min-height: 44px; display: inline-flex; align-items: center; }

    .dv-head { display: flex; justify-content: space-between; align-items: flex-start; gap: var(--spacing-16); flex-wrap: wrap; margin-bottom: var(--spacing-16); }
    .dv-head h1 { margin: 0; display: flex; align-items: center; gap: var(--spacing-12); flex-wrap: wrap; }
    .dv-head p { margin: 4px 0 0; color: var(--color-text-light); }
    .dv-valid { text-align: right; }
    .dv-valid small { display: block; color: var(--color-text-light); text-transform: uppercase; font-size: 12px; letter-spacing: .5px; }
    .dv-valid strong { font-size: var(--font-size-large); }
    .doc-tag { flex: 0 0 auto; font-size: 12px; font-weight: var(--font-weight-bold); padding: 3px 10px; border-radius: 999px; white-space: nowrap; background: var(--color-surface-2); color: var(--color-text-light); border: 1px solid var(--color-border); }
    .doc-tag--warn { background: var(--alert-warning-bg); color: var(--alert-warning-text); border-color: transparent; }
    .doc-tag--danger { background: var(--alert-error-bg); color: var(--alert-error-text); border-color: transparent; }

    .dv-panel { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); overflow: hidden; margin-bottom: var(--spacing-24); }
    .dv-body { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .dv-block { padding: var(--spacing-24); }
    .dv-block + .dv-block { border-left: 1px solid var(--color-border); }
    .dv-block h2 { margin: 0 0 var(--spacing-16); font-size: 12px; text-transform: uppercase; letter-spacing: .8px; color: var(--color-text-light); }
    .dv-pay__top { display: flex; align-items: center; gap: var(--spacing-12); flex-wrap: wrap; }
    .dv-pay__amount { font-size: 34px; font-weight: var(--font-weight-bold); line-height: 1.1; }
    .dv-chip { display: inline-flex; align-items: center; gap: 4px; padding: 4px 12px; border-radius: 999px; font-size: 14px; font-weight: var(--font-weight-bold); }
    .dv-chip--ok { background: var(--alert-success-bg); color: var(--alert-success-text); }
    .dv-chip--warn { background: var(--alert-warning-bg); color: var(--alert-warning-text); }
    .dv-chip--bad { background: var(--alert-error-bg); color: var(--alert-error-text); }
    .dv-pay__method { margin: var(--spacing-8) 0 var(--spacing-4); color: var(--color-text-light); font-size: 14px; }
    .dv-pay__link { display: inline-flex; align-items: center; min-height: 44px; font-size: 14px; }
    .dv-dates { margin: 0; }
    .dv-dates div { padding: var(--spacing-12) 0; border-bottom: 1px solid var(--color-border); }
    .dv-dates div:first-child { padding-top: 0; }
    .dv-dates div:last-child { border-bottom: 0; padding-bottom: 0; }
    .dv-dates dt { font-size: 14px; color: var(--color-text-light); }
    .dv-dates dd { margin: 2px 0 0; font-weight: var(--font-weight-bold); }
    .dv-actions { padding: var(--spacing-24); background: var(--color-surface-2); border-top: 1px solid var(--color-border); }
    .dv-actions form { margin: 0; }
    .dv-print { width: 100%; display: flex; justify-content: center; align-items: center; gap: var(--spacing-8); min-height: 56px; font-size: var(--font-size-large); }
    @media (max-width: 899px) {
        .dv-body { grid-template-columns: minmax(0, 1fr); }
        .dv-block + .dv-block { border-left: 0; border-top: 1px solid var(--color-border); }
        .dv-valid { text-align: left; }
    }
</style>

<p><a href="index.php?tab=documents" class="back-link">&larr; Back to My Documents</a></p>
<div class="dv-head">
    <div>
        <h1>
            <?= esc($r['doctype_name'] ?? 'Unknown document') ?>
            <?php if ($summary['tag']): ?><span class="doc-tag doc-tag--<?= esc($summary['tag'][1]) ?>"><?= esc($summary['tag'][0]) ?></span><?php endif; ?>
        </h1>
        <p>
            <?php if ($r['docreq_purpose'] !== null && $r['docreq_purpose'] !== ''): ?><?= esc($r['docreq_purpose']) ?> &middot; <?php elseif ($expired): ?>Details erased &middot; <?php endif; ?>Ref <?= esc($r['ref_code']) ?>
        </p>
    </div>
    <?php if ($status === DOCREQ_STATUS_COMPLETED): ?>
        <div class="dv-valid"><small><?= $past_validity ? 'Expired on' : 'Valid until' ?></small><strong><?= $valid_until ? esc(format_date($valid_until, 'F j, Y')) : 'Does not expire' ?></strong></div>
    <?php endif; ?>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
        <?= esc($message['text']) ?>
    </div>
<?php endif; ?>

<?php if ($status === DOCREQ_STATUS_REVOKED): ?>
    <div class="panel panel--action" style="--doc-color:<?= $summary['color'] ?>;">
        <div class="alert alert-error">
            The barangay <strong>revoked</strong> this document on <?= esc(format_date($r['revoked_at'], 'F j, Y')) ?>, so it is no longer valid
            and can't be downloaded. Reason: <?= esc((string) $r['revoke_reason']) ?>
        </div>
        <p>If you still need this document, <a href="index.php?tab=request">file a new request</a> or contact the barangay hall.</p>
    </div>
<?php elseif ($status === DOCREQ_STATUS_COMPLETED && $r['channel'] === DOCREQ_CHANNEL_WALKIN): ?>
    <?php // Read-only (plan D15): the document was printed at the counter; download.php refuses too. ?>
    <div class="panel panel--action" style="--doc-color:<?= $summary['color'] ?>;">
        <p>
            Issued to you at the barangay hall on
            <strong><?= esc(format_date(docreq_issued_on($r), 'F j, Y')) ?></strong>.
            It's listed here for your records. For another printed copy, ask at the barangay hall.
        </p>
    </div>
<?php elseif ($status === DOCREQ_STATUS_COMPLETED && !$copy_mode): ?>
    <?php // Pre-revision online document: one downloadable copy. ?>
    <div class="panel panel--action" style="--doc-color:<?= $summary['color'] ?>;">
        <?php if ($expired): ?>
            <p>
                The download period for this document ended on <strong><?= esc(date('F j, Y', $expires_at)) ?></strong>.
                <?= $past_validity
                    ? 'It has also passed its validity period, so please file a new request if you need it again.'
                    : 'The printed copy you already have is still valid for its purpose. For another copy, please file a new request.' ?>
            </p>
        <?php else: ?>
            <p>
                <a href="download.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">&#11015;&#65039; Download Document</a>
            </p>
            <p class="text-muted">Download by <strong><?= esc(date('F j, Y', $expires_at)) ?></strong>.</p>
            <?php if ($past_validity): ?>
                <p class="alert alert-warning">
                    This document has passed its validity period and is no longer valid for its original purpose.
                    You can still download your copy, but you'll likely need to file a new request for a fresh one.
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php elseif ($status === DOCREQ_STATUS_AWAITING_PAYMENT): ?>
    <div class="panel panel--action" style="--doc-color:<?= $summary['color'] ?>;"<?= $status === DOCREQ_STATUS_AWAITING_PAYMENT ? ' data-autorefresh="15"' : '' ?>>
        <?php if ($show_pay_button): ?>
            <?php if ($r['transac_status'] === DOCREQ_TRANSAC_FAILED): ?>
                <p class="alert alert-error">Your last payment attempt didn't go through.</p>
            <?php else: ?>
                <p>Waiting for your payment. Your document is issued automatically as soon as it is confirmed, and this page updates by itself.</p>
            <?php endif; ?>
            <div class="form-actions" style="margin-top:0;">
                <form method="post" action="controller.php?action=cancel&amp;id=<?= $id ?>" style="margin:0;">
                    <?= csrf_input() ?>
                    <button type="submit" class="btn btn-secondary" data-confirm="Cancel this request? Nothing has been paid or issued yet.">Cancel request</button>
                </form>
            </div>
            <p class="text-muted"><a href="<?= esc($r['paymongo_checkout_url']) ?>"><?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? 'Try the payment again' : 'Left the payment page without paying? Go back to it' ?></a></p>
        <?php else: ?>
            <?php if ($r['transac_status'] === DOCREQ_TRANSAC_SUCCESS): ?>
                <p>&#10003; Payment received. Your document is being issued; <a href="view.php?id=<?= $id ?>">refresh this page</a> in a moment.</p>
            <?php endif; ?>
            <form method="post" action="controller.php?action=cancel&amp;id=<?= $id ?>">
                <?= csrf_input() ?>
                <button type="submit" class="btn btn-secondary" data-confirm="Cancel this request? Nothing has been paid or issued yet.">Cancel request</button>
            </form>
        <?php endif; ?>
    </div>
<?php elseif ($status !== DOCREQ_STATUS_COMPLETED): ?>
    <div class="panel panel--action" style="--doc-color:<?= $summary['color'] ?>;">
        <p class="text-muted">This request was filed before online documents became instant and is being closed by the barangay. <a href="index.php?tab=request">File a new request</a> if you still need it.</p>
    </div>
<?php endif; ?>

<?php if ($copy_mode && !$print['can']): ?>
    <p class="alert alert-warning"><?= esc($print['reason']) ?></p>
<?php endif; ?>

<?php
$paid = in_array($r['transac_status'], [DOCREQ_TRANSAC_SUCCESS, DOCREQ_TRANSAC_PAID], true);
$show_erase = $status === DOCREQ_STATUS_COMPLETED && $r['channel'] === DOCREQ_CHANNEL_ONLINE && $expires_at;
?>
<section class="dv-panel" aria-label="Request details">
    <div class="dv-body">
        <div class="dv-block">
            <h2>Payment</h2>
            <?php if ($fee > 0): ?>
                <div class="dv-pay__top">
                    <span class="dv-pay__amount">&#8369;<?= esc(peso_plain($fee)) ?></span>
                    <?php if ($paid): ?>
                        <span class="dv-chip dv-chip--ok">&#10003; Paid</span>
                    <?php elseif ($r['transac_status'] === DOCREQ_TRANSAC_FAILED): ?>
                        <span class="dv-chip dv-chip--bad">Payment failed</span>
                    <?php else: ?>
                        <span class="dv-chip dv-chip--warn">Waiting for payment</span>
                    <?php endif; ?>
                </div>
                <p class="dv-pay__method"><?= esc(payment_type_label($r['payment_name'])) ?></p>
                <?php if ($payment_ack): ?>
                    <a href="<?= esc(BASE_URL) ?>/modules/resident/payment-acknowledgement.php?type=docreq&amp;id=<?= $id ?>" target="_blank" class="dv-pay__link">View payment acknowledgement &rarr;</a>
                <?php endif; ?>
            <?php else: ?>
                <div class="dv-pay__top"><span class="dv-pay__amount">Free</span></div>
            <?php endif; ?>
        </div>

        <div class="dv-block">
            <h2>Dates</h2>
            <dl class="dv-dates">
                <div><dt>Requested</dt><dd><?= esc(format_date($r['date_added'], 'M j, Y, g:i A')) ?></dd></div>
                <?php if ($status === DOCREQ_STATUS_COMPLETED): ?>
                    <div><dt>Issued</dt><dd><?= esc(format_date(docreq_issued_on($r), 'M j, Y')) ?></dd></div>
                <?php endif; ?>
                <?php if ($show_erase): ?>
                    <div><dt>Your details <?= $expired ? 'were' : 'are' ?> erased on</dt><dd><?= esc(date('F j, Y', $expires_at)) ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <?php if ($copy_mode && $print['can']): ?>
        <div class="dv-actions">
            <form method="post" action="controller.php?action=print_copy&amp;id=<?= $id ?>">
                <?= csrf_input() ?>
                <button type="submit" class="btn btn-primary dv-print">&#128424;&#65039; Print this document</button>
            </form>
        </div>
    <?php endif; ?>
</section>

<?php // Pre-revision online documents only: every other document carries a QR code per print (document_copies), not this one. ?>
<?php if ($status === DOCREQ_STATUS_COMPLETED && !empty($r['qr_code_value']) && $r['channel'] !== DOCREQ_CHANNEL_WALKIN && !$copy_mode): ?>
    <div class="panel">
        <h2>Verification QR</h2>
        <p class="text-muted">This is the same code printed on your released document, for your own reference, or to show anyone who needs to confirm it's genuine.</p>
        <div class="qr-box">
            <div class="qr-svg"><?= qr_svg(docreq_verify_url($r['qr_code_value']), 5) ?></div>
            <div style="flex:1; min-width:220px;">
                <a href="<?= esc(docreq_verify_url($r['qr_code_value'], false)) ?>" target="_blank" class="btn btn-secondary">Open verification page</a>
                <?php if (!$expired): ?>
                    <a href="download.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">Download Document</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
