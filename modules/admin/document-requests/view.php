<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST DETAIL  modules/admin/document-requests/view.php
 * =====================================================================
 * One request in full, with the controls for its current state. All
 * state changes POST to controller.php; this page only reads and renders.
 *
 *   Submitted  → [Move to Evaluation]  [Reject]  [Edit]   (online, until
 *   Evaluation → [Approve & Release]   [Reject]  [Edit]    Phase 5)
 *   Issued     → copy history; [Reprint] (walk-in) · [Grant extra copy]
 *                (online) · [Revoke] / [Revoke & re-issue] (walk-in);
 *                a pre-revision document with no copy rows keeps its
 *                single QR + [Print Document]
 *   Revoked    → who / when / why; nothing else to do
 *
 * Each button shows only with its permission (document_walkin.issue,
 * document_requests.grant_copy / .revoke); the controller re-checks.
 * 2026-10 revision, Phase 4 (docs/DOCREQ_REVISION_PLAN.md §5.3, §9).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php';

require_permission('document_requests.view');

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
     WHERE dr.id = ? AND dr.archive IS NULL"
);
$stmt->execute([$id]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    die('Document request not found or archived.');
}

// If this came from the portal, pull the linked resident for a
// cross-link (staff can jump to the full census record).
$linked_resident = null;
if ($r['resident_id']) {
    $rs = $pdo->prepare('SELECT id, firstname, lastname, verification_status FROM resident_records WHERE id = ?');
    $rs->execute([(int) $r['resident_id']]);
    $linked_resident = $rs->fetch() ?: null;
}

// The transactions row, once the document has been released.
$txn = null;
$tx = $pdo->prepare(
    'SELECT t.*, pt.type_name FROM transactions t
     LEFT JOIN payment_type pt ON t.payment_type = pt.id
     WHERE t.docreq_id = ?'
);
$tx->execute([$id]);
$txn = $tx->fetch() ?: null;

$status = $r['status_name'];
$is_issued = $status === DOCREQ_STATUS_COMPLETED;
$is_revoked = $status === DOCREQ_STATUS_REVOKED;
$in_review = in_array($status, [DOCREQ_STATUS_SUBMITTED, DOCREQ_STATUS_EVALUATION], true);

// Numbered copies (2026-10 revision) with who printed each: a staff
// username, or the resident for an online copy.
$copies = docreq_copies($pdo, $id);
$staff_names = [];
$staff_ids = array_filter(array_merge(
    array_column($copies, 'printed_by_user'),
    [$r['issued_by'], $r['revoked_by']]
));
if ($staff_ids) {
    $ph = implode(',', array_fill(0, count($staff_ids), '?'));
    $us = $pdo->prepare("SELECT id, username FROM users WHERE id IN ($ph)");
    $us->execute(array_values($staff_ids));
    foreach ($us as $u) {
        $staff_names[(int) $u['id']] = $u['username'];
    }
}
$staff_name = fn ($uid) => $uid ? ($staff_names[(int) $uid] ?? 'Staff #' . (int) $uid) : '';
$copy_allowed = $r['channel'] === DOCREQ_CHANNEL_ONLINE && $r['copies_allowed'] !== null
    ? (int) $r['copies_allowed'] + (int) $r['copies_granted']
    : null;

// Data retention (includes/data-retention.php): docreq_retention_days() after
// release the applicant's personal details are erased, so the document can no
// longer be reprinted. The issuance record itself (and its QR) stays.
$expired = docreq_is_expired($r);
$expires_at = docreq_download_expires_at($r);
$erased_note = '<span class="text-muted">Erased (data retention)</span>';

// Document validity (includes/document-validity.php)  how long the ISSUED
// document stays valid for its purpose, NOT how long we keep its data
// (the $expired/$expires_at pair above). Only meaningful once released.
$valid_until = ($is_issued || $is_revoked) ? docreq_valid_until($r) : null;
$past_validity = docreq_is_past_validity($valid_until);
$next = docreq_next_status($status);
$advance_label = docreq_advance_label($status);
// Channel column, not resident_id (plan S1). A walk-in issued through
// Walk-in Issuance has its real amount in the transactions row; only an
// old-flow walk-in still reads as free (docs/WALKIN_DOCUMENT_FEE_PLAN.md).
$is_walkin = $r['channel'] === DOCREQ_CHANNEL_WALKIN;
$fee = docreq_effective_fee($r['channel'], (int) $r['doc_type']);
$can_reprint = $is_issued && $is_walkin && $copies && !$expired && has_permission('document_walkin.issue');
$can_grant = $is_issued && !$is_walkin && has_permission('document_requests.grant_copy');
$can_revoke = $is_issued && has_permission('document_requests.revoke');
$can_reissue = $can_revoke && $is_walkin && has_permission('document_walkin.issue');

// PayMongo gate (Phase 10): an online-paid request can't be advanced
// until PayMongo confirms the payment via webhook (transac_status =
// 'Success'). Mirrors the same check in controller.php's handle_advance.
$paymongo_type_id = payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
$is_paymongo = ($paymongo_type_id !== null && (int) $r['payment_type'] === $paymongo_type_id);
$awaiting_payment = $is_paymongo && $r['transac_status'] !== DOCREQ_TRANSAC_SUCCESS
    && $r['transac_status'] !== DOCREQ_TRANSAC_PAID;
$full_name = trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname']);

$stages = [DOCREQ_STATUS_SUBMITTED, DOCREQ_STATUS_EVALUATION, DOCREQ_STATUS_COMPLETED];
$current_stage_index = array_search($status, $stages, true);

$message = get_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request <?= esc($r['ref_code']) ?>  Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .detail-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:var(--spacing-16) var(--spacing-24); }
        .detail-grid dt { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:2px; }
        .detail-grid dd { margin:0 0 var(--spacing-16) 0; font-weight:var(--font-weight-medium); }
        .panel { background:var(--color-surface); padding:var(--spacing-24); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm); margin-bottom:var(--spacing-24); }
        .panel h2 { margin-top:0; }
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .progress { display:flex; gap:var(--spacing-8); margin:var(--spacing-16) 0; }
        .progress .step { flex:1; text-align:center; padding:var(--spacing-8); border-radius:var(--border-radius-md); background:var(--color-bg); border:1px solid var(--color-border); font-size:var(--font-size-small); }
        .progress .step.done { background:var(--color-success); color:#fff; border-color:var(--color-success); }
        .progress .step.current { background:var(--color-primary); color:#fff; border-color:var(--color-primary); }
        .qr-box { display:flex; gap:var(--spacing-24); flex-wrap:wrap; align-items:flex-start; }
        .qr-box .qr-svg { border:1px solid var(--color-border); padding:8px; background:#fff; border-radius:var(--border-radius-md); }
        .verify-url { word-break:break-all; font-family:monospace; font-size:var(--font-size-small); background:var(--color-bg); padding:var(--spacing-8); border-radius:4px; }
        .action-bar { display:flex; gap:var(--spacing-8); flex-wrap:wrap; align-items:center; }
        .reject-box { margin-top:var(--spacing-16); }
        .reject-box summary { cursor:pointer; color:var(--color-danger); font-weight:var(--font-weight-medium); }
        .grant-box summary { color:var(--color-accent); }
        .copy-kind { font-size:12px; color:var(--color-text-light); }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_requests'); ?>

            <div class="main-content">
                <p><a href="index.php<?= $in_review ? '?status=Open' : '' ?>" class="back-link">&larr; Back to <?= $in_review ? 'requests awaiting review' : 'Issued Documents' ?></a></p>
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

                    <?php if ($is_revoked): ?>
                        <div class="alert alert-error">
                            <strong>Revoked</strong> on <?= esc(format_date($r['revoked_at'], 'M d, Y g:i A')) ?>
                            <?= $r['revoked_by'] ? 'by ' . esc($staff_name($r['revoked_by'])) : '' ?>.
                            Reason: <?= esc((string) $r['revoke_reason']) ?><br>
                            Its QR codes now show it as revoked, and no more copies can be printed.
                        </div>
                    <?php endif; ?>

                    <?php if ($in_review): ?>
                        <div class="progress">
                            <?php foreach ($stages as $i => $stage): ?>
                                <div class="step <?= $i < $current_stage_index ? 'done' : ($i === $current_stage_index ? 'current' : '') ?>">
                                    <?= esc(docreq_status_label($stage)) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="action-bar">
                        <?php if ($in_review && $next !== null): ?>
                            <?php if ($awaiting_payment): ?>
                                <span class="badge" style="background-color:var(--color-warning);">Awaiting payment confirmation</span>
                                <span class="text-muted">This request was paid online via PayMongo  it can't be evaluated until the payment is confirmed<?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? ' (the last attempt failed; the resident can retry from their tracker)' : '' ?>.</span>
                            <?php else: ?>
                                <form method="post" action="controller.php?action=advance&id=<?= $id ?>" style="display:inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="from_status" value="<?= esc($status) ?>">
                                    <button type="submit" class="btn btn-primary"><?= esc($advance_label) ?></button>
                                </form>
                            <?php endif; ?>
                            <a href="form.php?id=<?= $id ?>" class="btn btn-secondary">Edit details</a>
                        <?php elseif ($is_issued): ?>
                            <?php if ($expired): ?>
                                <span class="text-muted">Issued over <?= docreq_retention_days() ?> days ago — personal details erased under the data retention policy, so it can't be reprinted.</span>
                            <?php elseif ($can_reprint): ?>
                                <form method="post" action="controller.php?action=reprint&amp;id=<?= $id ?>" style="display:inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="back" value="view">
                                    <button type="submit" class="btn btn-primary" data-confirm="Print one more numbered copy of <?= esc($r['ref_code']) ?>?">Reprint (new copy)</button>
                                </form>
                                <span class="text-muted">Reprintable until <?= esc(date('M d, Y', $expires_at)) ?>.</span>
                            <?php elseif (!$copies): ?>
                                <a href="print.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">Print Document</a>
                                <span class="text-muted">Reprintable until <?= esc(date('M d, Y', $expires_at)) ?>.</span>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($in_review): ?>
                            <form method="post" action="controller.php?action=archive&id=<?= $id ?>" style="display:inline">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-danger">Archive</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if ($can_grant): ?>
                        <details class="reject-box grant-box">
                            <summary>Grant an extra copy</summary>
                            <form method="post" action="controller.php?action=grant_copy&amp;id=<?= $id ?>" style="margin-top:var(--spacing-8)">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="grant_reason">Reason *</label>
                                    <p class="text-muted"><small>e.g. the resident's print failed or the copy was spoiled. Recorded in the Audit Trail. Copies so far: <?= count($copies) ?><?= $copy_allowed !== null ? ' of ' . $copy_allowed : '' ?>.</small></p>
                                    <input type="text" id="grant_reason" name="reason" class="form-input" maxlength="255" required>
                                </div>
                                <button type="submit" class="btn btn-secondary">Grant one extra copy</button>
                            </form>
                        </details>
                    <?php endif; ?>

                    <?php if ($can_revoke): ?>
                        <details class="reject-box">
                            <summary>Revoke this document</summary>
                            <form method="post" action="controller.php?action=revoke&amp;id=<?= $id ?>" style="margin-top:var(--spacing-8)">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="revoke_reason">Reason *</label>
                                    <p class="text-muted"><small>Recorded in the Audit Trail and shown to the resident. Every copy's QR code will show the document as revoked. Not a refund: refund a paid online request in the PayMongo dashboard.</small></p>
                                    <textarea id="revoke_reason" name="reason" class="form-input" rows="2" maxlength="500" required placeholder="e.g. wrong birth date entered; issued by mistake"></textarea>
                                </div>
                                <button type="submit" class="btn btn-danger" data-confirm="Revoke <?= esc($r['ref_code']) ?>? Its QR codes will show it as revoked. This can't be undone.">Revoke</button>
                                <?php if ($can_reissue): ?>
                                    <button type="submit" name="reissue" value="1" class="btn btn-secondary" data-confirm="Revoke <?= esc($r['ref_code']) ?> and issue a corrected one? You'll go to Walk-in Issuance with its details filled in.">Revoke &amp; re-issue</button>
                                <?php endif; ?>
                            </form>
                        </details>
                    <?php endif; ?>

                    <?php if ($in_review && $next !== null): ?>
                        <details class="reject-box">
                            <summary>Reject this request</summary>
                            <form method="post" action="controller.php?action=reject&id=<?= $id ?>" style="margin-top:var(--spacing-8)">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="reason">Reason</label>
                                    <p class="text-muted"><small>Recorded in the activity log, shown to no one else.</small></p>
                                    <textarea id="reason" name="reason" class="form-input" rows="2" placeholder="e.g. duplicate request, applicant asked to cancel, details could not be verified"></textarea>
                                </div>
                                <button type="submit" class="btn btn-danger">Confirm rejection</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>Applicant</h2>
                    <dl class="detail-grid">
                        <div><dt>Name</dt><dd><?= esc($full_name) ?></dd></div>
                        <div><dt>Date of birth</dt><dd><?= $r['dob'] ? esc(format_date($r['dob'])) : ($expired ? $erased_note : '') ?></dd></div>
                        <div><dt>Place of birth</dt><dd><?= ($pob = pob_format($r['pob_city'], $r['pob_province'])) !== '' ? esc($pob) : ($expired ? $erased_note : '') ?></dd></div>
                        <div><dt>Email</dt><dd><?= $r['email'] ? esc($r['email']) : ($expired ? $erased_note : '') ?></dd></div>
                        <div><dt>Contact number</dt><dd><?= $r['contactno'] ? esc($r['contactno']) : ($expired ? $erased_note : '') ?></dd></div>
                        <div>
                            <dt>Channel</dt>
                            <dd>
                                <?= $is_walkin ? 'Walk-in (entered by staff)' : 'Online' ?>
                                <?php if ($linked_resident): ?>
                                    <a href="<?= esc(BASE_URL) ?>/modules/admin/residents/form.php?id=<?= (int) $linked_resident['id'] ?>">
                                        resident #<?= (int) $linked_resident['id'] ?>
                                    </a>
                                    (<?= esc($linked_resident['verification_status'] ?? 'Unknown') ?>)
                                <?php elseif ($r['resident_id']): ?>
                                     linked resident #<?= (int) $r['resident_id'] ?> (record not found)
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="panel">
                    <h2>Request</h2>
                    <dl class="detail-grid">
                        <div><dt>Reference code</dt><dd><?= esc($r['ref_code']) ?></dd></div>
                        <div><dt>Document</dt><dd><?= esc($r['doctype_name'] ?? 'Unknown') ?></dd></div>
                        <?php if ($is_walkin && $r['issued_by'] !== null && $txn): ?>
                            <div><dt>Amount collected</dt><dd>₱<?= number_format((float) $txn['amount'], 2) ?></dd></div>
                            <?php if ($r['fee_note']): ?>
                                <div><dt>Amount note</dt><dd><?= esc($r['fee_note']) ?></dd></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div><dt>Fee</dt><dd>₱<?= number_format($fee, 2) ?><?= $is_walkin ? ' (free  walk-in)' : ($fee == 0.0 ? ' (free)' : '') ?></dd></div>
                        <?php endif; ?>
                        <div><dt>Payment method</dt><dd><?= esc($r['payment_name'] ?: 'Not specified / cash at counter') ?></dd></div>
                        <div><dt>Payment status</dt><dd><?= esc($r['transac_status'] ?: '') ?></dd></div>
                        <div><dt><?= $is_walkin && $r['issued_by'] !== null ? 'Issued' : 'Requested' ?></dt><dd><?= esc(format_date($r['date_added'], 'M d, Y g:i A')) ?></dd></div>
                        <?php if ($r['issued_by'] !== null): ?>
                            <div><dt>Issued by</dt><dd><?= esc($staff_name($r['issued_by'])) ?></dd></div>
                        <?php endif; ?>
                        <?php if ($copy_allowed !== null): ?>
                            <div><dt>Copies printed</dt><dd><?= count($copies) ?> of <?= $copy_allowed ?><?= (int) $r['copies_granted'] > 0 ? ' (incl. ' . (int) $r['copies_granted'] . ' granted)' : '' ?></dd></div>
                        <?php endif; ?>
                        <div><dt>Last updated</dt><dd><?= $r['date_modified'] ? esc(format_date($r['date_modified'], 'M d, Y g:i A')) : '' ?></dd></div>
                        <?php if ($is_issued || $is_revoked): ?>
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
                    <p><?= $r['docreq_purpose'] ? nl2br(esc($r['docreq_purpose'])) : ($expired ? $erased_note : '') ?></p>
                </div>

                <?php render_payment_ack_panel($pdo, 'docreq', $id, has_permission(payment_ack_permission('docreq', 'resend'))); ?>

                <?php if ($copies): ?>
                    <div class="panel">
                        <h2>Copies</h2>
                        <p class="text-muted">Each printed copy has its own QR code; scanning it names the copy<?= $is_revoked ? ' and shows the document as revoked' : '' ?>.</p>
                        <div class="table-container">
                            <table class="table-striped">
                                <thead><tr><th>Copy</th><th>Printed</th><th>By</th><th>Verify</th></tr></thead>
                                <tbody>
                                    <?php foreach ($copies as $c): ?>
                                        <tr>
                                            <td><?= esc(docreq_copy_label($c, $copy_allowed)) ?> <span class="copy-kind">(<?= esc($c['kind']) ?>)</span></td>
                                            <td><?= esc(format_date($c['printed_at'], 'M d, Y g:i A')) ?></td>
                                            <td><?= $c['printed_by_user'] ? esc($staff_name($c['printed_by_user'])) : ($c['printed_by_resident'] ? 'Resident #' . (int) $c['printed_by_resident'] : '') ?></td>
                                            <td><a href="<?= esc(docreq_verify_url($c['qr_token'], false)) ?>" target="_blank">Open</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($is_issued && !$copies): ?>
                    <div class="panel">
                        <h2>Verification QR</h2>
                        <p class="text-muted">This is the code printed on the released document. Anyone can scan it to confirm the document is genuine  it opens the public verification page below.</p>
                        <div class="qr-box">
                            <div class="qr-svg">
                                <?php if (!empty($r['qr_code_value'])): ?>
                                    <?= qr_svg(docreq_verify_url($r['qr_code_value']), 5) ?>
                                <?php else: ?>
                                    <em>No QR token on this request.</em>
                                <?php endif; ?>
                            </div>
                            <div style="flex:1; min-width:220px;">
                                <?php if (!empty($r['qr_code_value'])): ?>
                                    <dt style="font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase;">Verification link</dt>
                                    <p class="verify-url"><?= esc(docreq_verify_url($r['qr_code_value'])) ?></p>
                                    <p>
                                        <a href="<?= esc(docreq_verify_url($r['qr_code_value'], false)) ?>" target="_blank" class="btn btn-secondary">Open verification page</a>
                                        <?php if (!$expired): ?>
                                            <a href="print.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">Print Document</a>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($is_issued || $is_revoked): ?>
                    <div class="panel">
                        <h2>Revenue</h2>
                        <?php if ($txn): ?>
                            <dl class="detail-grid">
                                <div><dt>Transaction #</dt><dd><?= (int) $txn['id'] ?></dd></div>
                                <div><dt>Amount</dt><dd>₱<?= number_format($txn['amount'], 2) ?></dd></div>
                                <div><dt>Payment type</dt><dd><?= esc($txn['type_name'] ?: 'Not specified') ?></dd></div>
                                <div><dt>Recorded</dt><dd><?= esc(format_date($txn['transac_date'], 'M d, Y g:i A')) ?></dd></div>
                            </dl>
                            <p><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php?q=<?= esc(urlencode($r['ref_code'])) ?>">View in Revenue Records &rarr;</a></p>
                        <?php else: ?>
                            <p class="text-muted">No transaction row found for this request.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
