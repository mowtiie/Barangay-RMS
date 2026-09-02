<?php
/**
 * =====================================================================
 * DOCUMENT REQUEST DETAIL — modules/admin/document-requests/view.php
 * =====================================================================
 * One request in full, with the workflow controls for its current
 * stage. All state changes POST to controller.php; this page only
 * reads and renders.
 *
 *   Submitted  → [Move to Evaluation]  [Reject]  [Edit]
 *   Evaluation → [Approve & Release]   [Reject]  [Edit]
 *   Completed  → QR verification code + [Print Document]
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';
require_once __DIR__ . '/../../../includes/qr.php';

require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);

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
$next = docreq_next_status($status);
$advance_label = docreq_advance_label($status);
$fee = docreq_fee((int) $r['doc_type']);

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
    <title>Request <?= esc($r['ref_code']) ?> — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .detail-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:var(--spacing-16) var(--spacing-24); }
        .detail-grid dt { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:2px; }
        .detail-grid dd { margin:0 0 var(--spacing-16) 0; font-weight:var(--font-weight-medium); }
        .panel { background:var(--color-white); padding:var(--spacing-24); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm); margin-bottom:var(--spacing-24); }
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
    </style>
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php" class="active">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/court-reservations/index.php">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <div class="main-content">
                <div class="page-header">
                    <h1>Request <?= esc($r['ref_code']) ?></h1>
                </div>
                <p><a href="index.php">&larr; Back to queue</a></p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>">
                        <?= esc($message['text']) ?>
                    </div>
                <?php endif; ?>

                <div class="panel">
                    <h2>
                        <span class="badge" style="background-color:<?= docreq_status_badge_color($status) ?>;"><?= esc($status) ?></span>
                        <?= esc($r['doctype_name'] ?? 'Unknown document') ?>
                    </h2>

                    <div class="progress">
                        <?php foreach ($stages as $i => $stage): ?>
                            <div class="step <?= $i < $current_stage_index ? 'done' : ($i === $current_stage_index ? 'current' : '') ?>">
                                <?= esc($stage) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="action-bar">
                        <?php if ($next !== null): ?>
                            <?php if ($awaiting_payment): ?>
                                <span class="badge" style="background-color:var(--color-warning);">Awaiting payment confirmation</span>
                                <span class="text-muted">This request was paid online via PayMongo — it can't be evaluated until the payment is confirmed<?= $r['transac_status'] === DOCREQ_TRANSAC_FAILED ? ' (the last attempt failed; the resident can retry from their tracker)' : '' ?>.</span>
                            <?php else: ?>
                                <form method="post" action="controller.php?action=advance&id=<?= $id ?>" style="display:inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="from_status" value="<?= esc($status) ?>">
                                    <button type="submit" class="btn btn-primary"><?= esc($advance_label) ?></button>
                                </form>
                            <?php endif; ?>
                            <a href="edit.php?id=<?= $id ?>" class="btn btn-secondary">Edit details</a>
                        <?php else: ?>
                            <a href="print.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">Print Document</a>
                        <?php endif; ?>

                        <form method="post" action="controller.php?action=archive&id=<?= $id ?>" style="display:inline">
                            <?= csrf_input() ?>
                            <button type="submit" class="btn btn-danger">Archive</button>
                        </form>
                    </div>

                    <?php if ($next !== null): ?>
                        <details class="reject-box">
                            <summary>Reject this request</summary>
                            <form method="post" action="controller.php?action=reject&id=<?= $id ?>" style="margin-top:var(--spacing-8)">
                                <?= csrf_input() ?>
                                <div class="form-group">
                                    <label for="reason">Reason (recorded in the activity log, shown to no one else)</label>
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
                        <div><dt>Date of birth</dt><dd><?= $r['dob'] ? esc(format_date($r['dob'])) : '—' ?></dd></div>
                        <div><dt>Place of birth</dt><dd><?= esc($r['pob'] ?: '—') ?></dd></div>
                        <div><dt>Email</dt><dd><?= esc($r['email'] ?: '—') ?></dd></div>
                        <div><dt>Contact number</dt><dd><?= esc($r['contactno'] ?: '—') ?></dd></div>
                        <div>
                            <dt>Channel</dt>
                            <dd>
                                <?php if ($linked_resident): ?>
                                    Online —
                                    <a href="<?= esc(BASE_URL) ?>/modules/admin/residents/edit.php?id=<?= (int) $linked_resident['id'] ?>">
                                        resident #<?= (int) $linked_resident['id'] ?>
                                    </a>
                                    (<?= esc($linked_resident['verification_status'] ?? 'Unknown') ?>)
                                <?php elseif ($r['resident_id']): ?>
                                    Online — linked resident #<?= (int) $r['resident_id'] ?> (record not found)
                                <?php else: ?>
                                    Walk-in (entered by staff)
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
                        <div><dt>Fee</dt><dd>₱<?= number_format($fee, 2) ?><?= $fee == 0.0 ? ' (free)' : '' ?></dd></div>
                        <div><dt>Payment method</dt><dd><?= esc($r['payment_name'] ?: 'Not specified / cash at counter') ?></dd></div>
                        <div><dt>Payment status</dt><dd><?= esc($r['transac_status'] ?: '—') ?></dd></div>
                        <div><dt>Requested</dt><dd><?= esc(format_date($r['date_added'], 'M d, Y g:i A')) ?></dd></div>
                        <div><dt>Last updated</dt><dd><?= $r['date_modified'] ? esc(format_date($r['date_modified'], 'M d, Y g:i A')) : '—' ?></dd></div>
                    </dl>
                    <dt style="font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase;">Purpose</dt>
                    <p><?= nl2br(esc($r['docreq_purpose'] ?: '—')) ?></p>
                </div>

                <?php if ($status === DOCREQ_STATUS_COMPLETED): ?>
                    <div class="panel">
                        <h2>Verification QR</h2>
                        <p class="text-muted">This is the code printed on the released document. Anyone can scan it to confirm the document is genuine — it opens the public verification page below.</p>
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
                                        <a href="print.php?id=<?= $id ?>" target="_blank" class="btn btn-primary">Print Document</a>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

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
