<?php
/**
 * =====================================================================
 * REQUEST DETAIL (resident side)  modules/resident/document-request/view.php
 * =====================================================================
 * One of the logged-in resident's OWN requests, in full. Ownership is
 * enforced in the query itself (resident_id = session user)  a
 * mismatched id behaves exactly like a nonexistent one (404), so
 * guessing another resident's request id can't distinguish "not yours"
 * from "doesn't exist."
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php';
require_once __DIR__ . '/../../../includes/document-online.php'; // docreq_print_state(), DOCREQ_COPY_REOPEN_MINUTES (2026-10 revision)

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

// Document validity (includes/document-validity.php)  how long the
// ISSUED document stays valid for its purpose. NOT the same thing as
// $expired above (that's about erasing the request's data on our side).
$valid_until = $status === DOCREQ_STATUS_COMPLETED ? docreq_valid_until($r) : null;
$past_validity = docreq_is_past_validity($valid_until);
$message = get_message();

// PayMongo (Phase 10): if this request is paid online and the payment
// isn't through yet, offer the checkout link again  the resident may
// have closed the tab before paying, or a previous attempt failed.
$is_paymongo = ($r['payment_name'] === PAYMENT_TYPE_PAYMONGO);
$show_pay_button = $is_paymongo
    && !empty($r['paymongo_checkout_url'])
    && in_array($r['transac_status'], [DOCREQ_TRANSAC_PENDING, DOCREQ_TRANSAC_FAILED], true)
    && $status !== DOCREQ_STATUS_COMPLETED;
// Electronic Payment Acknowledgement (emailed after a PayMongo payment)
//  null until the webhook has recorded the payment.
$payment_ack = $is_paymongo ? payment_ack_load($pdo, 'docreq', $id) : null;
// Numbered copies (2026-10 revision, Phase 5): an online document issued
// under the revision has a copy limit and is printed one counted copy at
// a time; a pre-revision one (copies_allowed NULL) keeps its download.
$copies = docreq_copies($pdo, $id);
$copy_mode = $status === DOCREQ_STATUS_COMPLETED && $r['channel'] === DOCREQ_CHANNEL_ONLINE && $r['copies_allowed'] !== null;
$print = $copy_mode ? docreq_print_state($r, count($copies)) : null;
$copy_limit = $copy_mode ? (int) $r['copies_allowed'] + (int) $r['copies_granted'] : null;

$page_title = 'Request ' . $r['ref_code'] . '  Barangay Balibago Portal';
$active = 'document_request';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .panel { background: var(--color-surface); padding: var(--spacing-24); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-24); }
    .panel h2 { margin-top: 0; }
    .detail-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:var(--spacing-16) var(--spacing-24); }
    .detail-grid dt { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:2px; }
    .detail-grid dd { margin:0 0 var(--spacing-16) 0; font-weight:var(--font-weight-medium); }
    .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
    .progress { display:flex; gap:var(--spacing-8); margin:var(--spacing-16) 0; }
    .progress .step { flex:1; text-align:center; padding:var(--spacing-8); border-radius:var(--border-radius-md); background:var(--color-bg); border:1px solid var(--color-border); font-size:var(--font-size-small); }
    .progress .step.done { background:var(--color-success); color:#fff; border-color:var(--color-success); }
    .progress .step.current { background:var(--color-primary); color:#fff; border-color:var(--color-primary); }
    .qr-box { display:flex; gap:var(--spacing-24); flex-wrap:wrap; align-items:flex-start; }
    .qr-box .qr-svg { border:1px solid var(--color-border); padding:8px; background:#fff; border-radius:var(--border-radius-md); }
</style>

<p><a href="index.php#my-requests" class="back-link">&larr; Back to My Documents</a></p>
<div class="page-header">
    <h1>Reference Code: <?= esc($r['ref_code']) ?></h1>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
        <?= esc($message['text']) ?>
    </div>
<?php endif; ?>

<div class="panel">
    <h2>
        <span class="badge" style="background-color:<?= docreq_status_badge_color($status) ?>;"><?= esc(docreq_status_label($status)) ?></span>
        <?= esc($r['doctype_name'] ?? 'Unknown document') ?>
    </h2>

    <?php if ($status === DOCREQ_STATUS_REVOKED): ?>
        <div class="alert alert-error">
            The barangay <strong>revoked</strong> this document on <?= esc(format_date($r['revoked_at'], 'F j, Y')) ?>, so it is no longer valid
            and can't be downloaded. Reason: <?= esc((string) $r['revoke_reason']) ?>
        </div>
        <p>If you still need this document, file a new request, or contact the Barangay Hall.</p>
    <?php elseif ($status === DOCREQ_STATUS_COMPLETED && $r['channel'] === DOCREQ_CHANNEL_WALKIN): ?>
        <?php // Read-only (plan D15): copies were printed at the counter; download.php refuses too. ?>
        <p>
            This document was issued to you at the barangay hall on
            <strong><?= esc(format_date(docreq_issued_on($r), 'F j, Y')) ?></strong>, and its copies were printed there.
            It's listed here for your records. For another copy, ask at the barangay hall.
        </p>
    <?php elseif ($copy_mode): ?>
        <?php if ($print['can']): ?>
            <p>
                Your document is ready. You can print <strong><?= $print['left'] ?> more <?= $print['left'] === 1 ? 'copy' : 'copies' ?></strong>
                (<?= count($copies) ?> of <?= $copy_limit ?> printed). Each copy is numbered and carries its own QR code.
            </p>
            <form method="post" action="controller.php?action=print_copy&amp;id=<?= $id ?>" style="margin:0 0 var(--spacing-16);">
                <?= csrf_input() ?>
                <button type="submit" class="btn btn-primary"
                        data-confirm="This uses 1 of your <?= $print['left'] ?> remaining <?= $print['left'] === 1 ? 'copy' : 'copies' ?>. Print it now?">&#128424;&#65039; Print a copy</button>
            </form>
            <p class="text-muted">
                Print by <strong><?= esc(date('F j, Y', min($expires_at, $valid_until ? strtotime($valid_until) : PHP_INT_MAX))) ?></strong>.
                Use your browser's print or "Save as PDF" when the copy opens. If printing fails, you can reopen that copy for
                <?= DOCREQ_COPY_REOPEN_MINUTES ?> minutes from the list below.
            </p>
        <?php else: ?>
            <p class="alert alert-warning" style="margin-bottom:var(--spacing-16);"><?= esc($print['reason']) ?></p>
        <?php endif; ?>
        <?php if ($copies): ?>
            <table class="table-striped" style="margin-top:var(--spacing-8);">
                <thead><tr><th>Copy</th><th>Printed</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($copies as $c): ?>
                        <?php $reopen = strtotime($c['printed_at']) >= time() - DOCREQ_COPY_REOPEN_MINUTES * 60; ?>
                        <tr>
                            <td><?= esc(docreq_copy_label($c, (int) $r['copies_allowed'])) ?></td>
                            <td><?= esc(format_date($c['printed_at'], 'M d, Y g:i A')) ?></td>
                            <td><?php if ($reopen): ?><a href="download.php?id=<?= $id ?>&amp;copy=<?= (int) $c['copy_no'] ?>" target="_blank">Reopen</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php elseif ($status === DOCREQ_STATUS_COMPLETED): ?>
        <?php if ($expired): ?>
            <p>
                Your document was released, and its download period ended on
                <strong><?= esc(date('F j, Y', $expires_at)) ?></strong>. As stated in our
                <a href="<?= esc(BASE_URL) ?>/modules/resident/privacy-policy.php#retention">data retention policy</a>,
                the personal details on this request have been (or are about to be) permanently erased.
                Its QR code can still be verified either way.
                <?= $past_validity
                    ? 'The document itself has also passed its validity period (see below) and is no longer valid for its purpose — please file a new request.'
                    : 'The printed document you already have is still valid for its purpose (see below). If you need another copy, please file a new request.' ?>
            </p>
        <?php else: ?>
            <p>Your document has been released. You can download your copy below.</p>
            <p>
                <a href="download.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">&#11015;&#65039; Download Document</a>
            </p>
            <p class="text-muted">
                Available to download until <strong><?= esc(date('F j, Y', $expires_at)) ?></strong>.
                After that, the personal details on this request are permanently erased
                (<a href="<?= esc(BASE_URL) ?>/modules/resident/privacy-policy.php#retention">data retention policy</a>),
                so save or print your copy before then.
            </p>
            <?php if ($past_validity): ?>
                <p class="alert alert-warning" style="margin-bottom:0;">
                    This document has passed its validity period and is no longer valid for its original purpose.
                    You can still download your copy, but you'll likely need to file a new request for a fresh one.
                </p>
            <?php endif; ?>
        <?php endif; ?>
    <?php elseif ($status === DOCREQ_STATUS_AWAITING_PAYMENT): ?>
        <?php if ($show_pay_button): ?>
            <div class="alert <?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? 'alert-error' : 'alert-info' ?>">
                <?php if ($r['transac_status'] === DOCREQ_TRANSAC_FAILED): ?>
                    <p style="margin-top:0;">Your last payment attempt didn't go through. You can try again.</p>
                <?php else: ?>
                    <p style="margin-top:0;">Pay the fee and your document is issued automatically as soon as the payment goes through. No need to wait for staff.</p>
                <?php endif; ?>
                <a href="<?= esc($r['paymongo_checkout_url']) ?>" target="_blank" rel="noopener" class="btn btn-primary">
                    <?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? 'Retry Payment' : 'Complete Payment' ?>  ₱<?= number_format($fee, 2) ?>
                </a>
            </div>
            <p class="text-muted">Already paid? <a href="view.php?id=<?= $id ?>">Refresh this page</a>; it can take a moment to come through.</p>
        <?php elseif ($r['transac_status'] === DOCREQ_TRANSAC_SUCCESS): ?>
            <p class="text-muted">&#10003; Payment received. Your document is being issued; refresh this page in a moment.</p>
        <?php endif; ?>
        <form method="post" action="controller.php?action=cancel&amp;id=<?= $id ?>" style="margin-top:var(--spacing-16);">
            <?= csrf_input() ?>
            <button type="submit" class="btn btn-secondary" data-confirm="Cancel this request? Nothing has been paid or issued yet.">Cancel request</button>
        </form>
    <?php else: ?>
        <p class="text-muted">This request was filed before online documents became instant and is being closed by the barangay. File a new request if you still need it.</p>
    <?php endif; ?>
</div>

<div class="panel">
    <h2>Request details</h2>
    <dl class="detail-grid">
        <div><dt>Reference code</dt><dd><?= esc($r['ref_code']) ?></dd></div>
        <div><dt>Document</dt><dd><?= esc($r['doctype_name'] ?? 'Unknown') ?></dd></div>
        <div><dt>Fee</dt><dd>₱<?= number_format($fee, 2) ?><?= $fee == 0.0 ? ' (free)' : '' ?></dd></div>
        <div><dt>Payment method</dt><dd><?= esc($r['payment_name'] ?: '') ?></dd></div>
        <div>
            <dt>Payment status</dt>
            <dd>
                <?= esc($r['transac_status'] ?: '') ?>
                <?php if ($payment_ack): ?>
                    <br><a href="<?= esc(BASE_URL) ?>/modules/resident/payment-acknowledgement.php?type=docreq&id=<?= $id ?>" target="_blank">View payment acknowledgement</a>
                <?php endif; ?>
            </dd>
        </div>
        <div><dt>Date requested</dt><dd><?= esc(format_date($r['date_added'], 'M d, Y g:i A')) ?></dd></div>
        <?php if ($status === DOCREQ_STATUS_COMPLETED): ?>
            <div>
                <dt>Valid until</dt>
                <dd>
                    <?= $valid_until ? esc(format_date($valid_until)) : 'Does not expire' ?>
                    <?php if ($past_validity): ?>
                        <span class="badge" style="background-color:var(--color-warning);">Expired</span>
                    <?php endif; ?>
                </dd>
            </div>
        <?php endif; ?>
    </dl>
    <dt style="font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase;">Purpose</dt>
    <?php if ($r['docreq_purpose'] === null && $expired): ?>
        <p class="text-muted">Erased under the data retention policy.</p>
    <?php else: ?>
        <p><?= nl2br(esc($r['docreq_purpose'] ?: '')) ?></p>
    <?php endif; ?>
</div>

<?php // Pre-revision online documents only: walk-ins and numbered online copies each carry their own QR code (document_copies), not this one. ?>
<?php if ($status === DOCREQ_STATUS_COMPLETED && !empty($r['qr_code_value']) && $r['channel'] !== DOCREQ_CHANNEL_WALKIN && !$copy_mode): ?>
    <div class="panel">
        <h2>Verification QR</h2>
        <p class="text-muted">This is the same code printed on your released document  for your own reference, or to show anyone who needs to confirm it's genuine.</p>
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
