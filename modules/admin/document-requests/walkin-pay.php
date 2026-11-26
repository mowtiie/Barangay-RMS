<?php
/**
 * A walk-in paid by E-Wallet or Bank Transfer: the QR code of its PayMongo checkout for the resident to scan, until the
 * webhook confirms the payment and issues the document; then the numbered copies are ready to print.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/docreq-tabs.php';
require_once __DIR__ . '/../../../includes/qr.php';
require_once __DIR__ . '/../../../includes/sse.php';

require_permission('document_walkin.issue');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT dr.*, s.status_name, t.doctype_name, p.type_name AS payment_name
       FROM document_request dr
       JOIN document_request_status s ON s.id = dr.docreq_status
       JOIN document_type t ON t.id = dr.doc_type
  LEFT JOIN payment_type p ON p.id = dr.payment_type
      WHERE dr.id = ? AND dr.channel = ?'
);
$stmt->execute([$id, DOCREQ_CHANNEL_WALKIN]);
$req = $stmt->fetch();
if (!$req) {
    http_response_code(404);
    die('Walk-in request not found.');
}

$issued = $req['status_name'] === DOCREQ_STATUS_COMPLETED;
$waiting = !$issued && $req['archive'] === null && $req['status_name'] === DOCREQ_STATUS_AWAITING_PAYMENT;
$copies = [];
if ($issued) {
    $c = $pdo->prepare('SELECT MIN(copy_no), MAX(copy_no) FROM document_copies WHERE docreq_id = ?');
    $c->execute([$id]);
    $copies = $c->fetch(PDO::FETCH_NUM);
}
$name = trim($req['firstname'] . ' ' . ($req['midname'] ? $req['midname'] . ' ' : '') . $req['lastname']);
$n = (int) $req['copies_allowed'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Walk-in Payment | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .pay-card { max-width: 560px; margin: 0 auto; padding: var(--spacing-24); background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--border-radius-lg); text-align: center; }
        .pay-qr { display: inline-block; padding: var(--spacing-12); background: #fff; border-radius: var(--border-radius-md); }
        .pay-qr svg { width: 240px; height: 240px; display: block; }
        .pay-amount { font-size: 1.75rem; font-weight: var(--font-weight-bold); margin: var(--spacing-8) 0; }
        .pay-meta { color: var(--color-text-light); margin: 0 0 var(--spacing-16); }
        .pay-actions { display: flex; flex-wrap: wrap; gap: var(--spacing-8); justify-content: center; margin-top: var(--spacing-16); }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('document_requests'); ?>

            <div class="main-content">
                <?php render_docreq_tabs('walkin'); ?>

                <div class="page-header">
                    <h1>Walk-in Payment</h1>
                    <p>Ref <?= esc($req['ref_code']) ?>: <?= esc($req['doctype_name']) ?> for <?= esc($name) ?>, <?= $n ?> <?= $n === 1 ? 'copy' : 'copies' ?>.</p>
                </div>

                <div class="pay-card" data-autorefresh="5"<?= $waiting ? sse_region_attrs($pdo, 'documents') : '' ?>>
                    <?php if ($issued): ?>
                        <div class="alert alert-success">Payment received. The document is issued and its <?= $n === 1 ? 'copy is' : $n . ' copies are' ?> ready to print.</div>
                        <p class="pay-amount"><?= esc(peso((float) $req['fee_charged'])) ?></p>
                        <p class="pay-meta">Paid by <?= esc((string) ($req['payment_name'] ?? '')) ?> through PayMongo.</p>
                        <div class="pay-actions">
                            <a class="btn btn-primary" href="print.php?id=<?= (int) $id ?>&amp;from=<?= (int) $copies[0] ?>&amp;to=<?= (int) $copies[1] ?>&amp;back=walkin">Print</a>
                            <a class="btn btn-secondary" href="walkin.php">New walk-in</a>
                        </div>
                    <?php elseif ($waiting): ?>
                        <p class="pay-meta">Ask the resident to scan this code with their phone and pay. This page updates by itself once the payment goes through.</p>
                        <div class="pay-qr" aria-label="QR code of the PayMongo payment page"><?= qr_svg((string) $req['paymongo_checkout_url'], 4, 2) ?></div>
                        <p class="pay-amount"><?= esc(peso((float) $req['fee_charged'])) ?></p>
                        <p class="pay-meta">By <?= esc((string) ($req['payment_name'] ?? '')) ?> through PayMongo.</p>
                        <div class="pay-actions">
                            <a class="btn btn-secondary" href="<?= esc((string) $req['paymongo_checkout_url']) ?>" target="_blank" rel="noopener noreferrer">Open the payment page</a>
                            <form method="post" action="controller.php?action=cancel_walkin_pay">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int) $id ?>">
                                <button type="submit" class="btn btn-secondary" data-confirm-label="Cancel the payment" data-confirm-title="Cancel payment"
                                        data-confirm="Cancel this payment? Nothing is issued. If the resident already paid, the payment is refunded by hand.">Cancel payment</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning">This payment was cancelled, so nothing was issued.</div>
                        <div class="pay-actions"><a class="btn btn-primary" href="walkin.php">New walk-in</a></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
