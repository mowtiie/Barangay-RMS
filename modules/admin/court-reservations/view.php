<?php
/**
 * One reservation. When the court cannot be used, staff agree a new time or a cancellation with the
 * resident, then carry it out here: Reschedule and Cancel (upcoming Confirmed only) and Mark refunded
 * (Refund due only). A resident-requested reschedule outside the policy shows the reasons and needs
 * "exception for a valid reason". A cancelled paid reservation becomes Refund due.
 * All three actions POST to controller.php, which re-checks everything. court_reservations.view opens
 * the page; court_reservations.manage acts.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';
require_once __DIR__ . '/../../../includes/payment-acknowledgement.php';

require_permission('court_reservations.view');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect(BASE_URL . '/modules/admin/court-reservations/index.php', 'No reservation selected.', 'error');
}

$stmt = $pdo->prepare(
    "SELECT cr.*, rr.firstname, rr.midname, rr.lastname, rr.contact_no, rr.email,
            cu.fname AS cancelled_fname, cu.lname AS cancelled_lname,
            ru.fname AS refunded_fname, ru.lname AS refunded_lname,
            EXISTS (SELECT 1 FROM court_reservation_transactions t WHERE t.reservation_id = cr.id) AS is_paid,
            (SELECT SUM(t.amount) FROM court_reservation_transactions t WHERE t.reservation_id = cr.id) AS paid_amount
     FROM court_reservations cr
     JOIN resident_records rr ON cr.resident_id = rr.id
     LEFT JOIN users cu ON cu.id = cr.cancelled_by
     LEFT JOIN users ru ON ru.id = cr.refunded_by
     WHERE cr.id = ?"
);
$stmt->execute([$id]);
$res = $stmt->fetch();

if (!$res) {
    redirect(BASE_URL . '/modules/admin/court-reservations/index.php', 'Reservation not found.', 'error');
}

$history = $pdo->prepare(
    'SELECT h.*, u.fname, u.mname, u.lname
     FROM court_reservation_reschedules h
     LEFT JOIN users u ON u.id = h.staff_id
     WHERE h.reservation_id = ?
     ORDER BY h.date_added DESC, h.id DESC'
);
$history->execute([$id]);
$history = $history->fetchAll();

$requester = trim($res['firstname'] . ' ' . ($res['midname'] ? $res['midname'] . ' ' : '') . $res['lastname']);
$can_manage = has_permission('court_reservations.manage');
$is_upcoming_confirmed = $res['status'] === COURT_STATUS_CONFIRMED && strtotime($res['time_end']) > time();
$refund_due = $res['refund_status'] === COURT_REFUND_DUE;
$policy_issues = $is_upcoming_confirmed ? court_reschedule_policy_issues($pdo, $res) : [];
$blocked_reason = $is_upcoming_confirmed ? court_blocked_reason($pdo, $res['reservation_date']) : null;
$time_range = fn (string $s, string $e): string => date('g:i A', strtotime($s)) . ' – ' . date('g:i A', strtotime($e));

$message = get_message();
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];

$tel = preg_replace('/(?!^\+)[^0-9]/', '', (string) $res['contact_no']);

// Which action sections start open: refund when it is due, and whichever
// form was just submitted and sent back with errors.
$open_refund = $refund_due || isset($old['refunded_on']);
$open_reschedule = isset($old['new_date']);
$open_cancel = isset($old['cancel_reason']);
$has_actions = $can_manage && ($is_upcoming_confirmed || $refund_due);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservation #<?= (int) $res['id'] ?> | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .detail-list { display:grid; grid-template-columns:max-content 1fr; gap:var(--spacing-8) var(--spacing-24); margin:0; }
        .detail-list dt { font-weight:var(--font-weight-bold); color:var(--color-text-light); }
        .detail-list dd { margin:0; }
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .title-row { display:flex; align-items:center; gap:var(--spacing-12); flex-wrap:wrap; }
        .title-row h1 { margin:0; }

        /* Summary on the left, actions on the right; stacked on narrow screens. */
        .court-detail { display:grid; grid-template-columns:minmax(0, 1fr) 400px; gap:var(--spacing-24); align-items:start; }
        .court-detail .section { margin-bottom:var(--spacing-16); }
        .court-detail-actions { position:sticky; top:var(--spacing-16); }
        .court-detail-actions .card { margin:0; }

        /* Collapsed sections (booking record, history, payment acknowledgement, each action). */
        details.fold { border:1px solid var(--color-border); border-radius:var(--border-radius-md); background:var(--color-surface); margin-bottom:var(--spacing-12); }
        details.fold > summary { cursor:pointer; padding:var(--spacing-12) var(--spacing-16); font-weight:var(--font-weight-bold); }
        details.fold[open] > summary { border-bottom:1px solid var(--color-border); }
        details.fold > .fold-body { padding:var(--spacing-16); }
        details.fold.fold--danger > summary { color:var(--color-danger); }
        details.fold .section { margin:0; padding:0; box-shadow:none; background:none; }
        details.fold .section > h2 { display:none; } /* the summary already names it */
        .fold-hint { margin:0 0 var(--spacing-12); font-size:var(--font-size-small); }

        .action-card textarea { width:100%; }
        .time-row { display:flex; gap:var(--spacing-16); flex-wrap:wrap; }
        .time-row .form-group { flex:1; min-width:120px; }
        .radio-row { display:flex; gap:var(--spacing-8) var(--spacing-24); flex-wrap:wrap; flex-direction:column; }
        .radio-row label, .check-row { display:flex; gap:var(--spacing-8); align-items:flex-start; font-weight:normal; cursor:pointer; }
        .check-row input, .radio-row input { margin-top:3px; }

        @media (max-width: 960px) {
            .court-detail { grid-template-columns:minmax(0, 1fr); }
            .court-detail-actions { position:static; }
        }
        @media (max-width: 600px) { .detail-list { grid-template-columns:1fr; gap:var(--spacing-4); } .detail-list dd { margin-bottom:var(--spacing-8); } }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('court_reservations'); ?>

            <div class="main-content">
                <p><a href="index.php" class="back-link">&larr; Back to reservations</a></p>
                <div class="page-header">
                    <div class="title-row">
                        <h1>Court Reservation: <?= esc($requester) ?></h1>
                        <span class="badge" style="background-color:<?= court_status_badge_color($res['status']) ?>;"><?= esc($res['status']) ?></span>
                        <?php if ($refund_due): ?>
                            <span class="badge" style="background-color:var(--color-danger);">Refund due</span>
                        <?php elseif ($res['refund_status'] === COURT_REFUND_REFUNDED): ?>
                            <span class="badge" style="background-color:var(--color-text-light);">Refunded</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted">Reference <?= esc($res['ref_code'] ?? '#' . (int) $res['id']) ?></p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error"><ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <?php if ($blocked_reason !== null): ?>
                    <div class="alert alert-error">
                        This date has since been blocked<?= $blocked_reason !== '' ? ' (' . esc($blocked_reason) . ')' : '' ?>.
                        Contact the resident, then reschedule or cancel this reservation.
                    </div>
                <?php endif; ?>

                <div class="court-detail">
                    <div class="court-detail-main">
                        <div class="section">
                            <dl class="detail-list">
                                <dt>Resident</dt>
                                <dd><?= esc($requester) ?></dd>

                                <dt>Contact</dt>
                                <dd>
                                    <?php if ($res['contact_no']): ?><a href="tel:<?= esc($tel) ?>"><?= esc($res['contact_no']) ?></a><?php endif; ?>
                                    <?php if ($res['contact_no'] && $res['email']): ?> · <?php endif; ?>
                                    <?php if ($res['email']): ?><a href="mailto:<?= esc($res['email']) ?>"><?= esc($res['email']) ?></a><?php endif; ?>
                                    <?php if (!$res['contact_no'] && !$res['email']): ?><span class="text-muted">None on file</span><?php endif; ?>
                                </dd>

                                <dt>Date</dt>
                                <dd><?= esc(format_date($res['reservation_date'], 'l, M j, Y')) ?></dd>

                                <dt>Time</dt>
                                <dd><?= esc($time_range($res['time_start'], $res['time_end'])) ?></dd>

                                <dt>Purpose</dt>
                                <dd><?= nl2br(esc($res['purpose'])) ?></dd>

                                <dt>Booked on</dt>
                                <dd><?= esc(format_date($res['date_created'], 'M j, Y g:i A')) ?></dd>

                                <?php if ($res['status'] === COURT_STATUS_CANCELLED): ?>
                                    <dt>Cancelled</dt>
                                    <dd>
                                        <?= esc(format_date($res['cancelled_at'], 'M j, Y g:i A')) ?>
                                        <?php if ($res['cancelled_fname'] !== null): ?>by <?= esc(trim($res['cancelled_fname'] . ' ' . $res['cancelled_lname'])) ?><?php endif; ?>
                                        <br><?= nl2br(esc((string) $res['cancel_reason'])) ?>
                                    </dd>
                                <?php endif; ?>

                                <?php if ($res['status'] === COURT_STATUS_REJECTED && $res['rejection_reason']): ?>
                                    <dt>Rejection reason</dt>
                                    <dd><?= nl2br(esc($res['rejection_reason'])) ?></dd>
                                <?php endif; ?>

                                <?php if ($res['refund_status'] === COURT_REFUND_REFUNDED): ?>
                                    <dt>Refund</dt>
                                    <dd>
                                        <?= esc(peso($res['refund_amount'] ?? $res['paid_amount'])) ?>, <?= esc(format_date($res['refunded_at'], 'M j, Y')) ?>
                                        <?php if ($res['refunded_fname'] !== null): ?>by <?= esc(trim($res['refunded_fname'] . ' ' . $res['refunded_lname'])) ?><?php endif; ?>
                                        <br><?= esc((string) $res['refund_note']) ?>
                                    </dd>
                                <?php endif; ?>
                            </dl>
                        </div>

                        <?php if ($history): ?>
                            <details class="fold">
                                <summary>Reschedule history (<?= count($history) ?>)</summary>
                                <div class="fold-body">
                                    <div class="table-container">
                                        <table class="table-striped">
                                            <thead>
                                                <tr><th>When</th><th>From</th><th>To</th><th>Asked by</th><th>Reason</th><th>Staff First</th><th>Staff Middle</th><th>Staff Last</th></tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($history as $h): ?>
                                                    <tr>
                                                        <td><?= esc(format_date($h['date_added'], 'M j, Y g:i A')) ?></td>
                                                        <td><?= esc(format_date($h['old_time_start'], 'M j, Y')) ?><br><span class="text-muted"><?= esc($time_range($h['old_time_start'], $h['old_time_end'])) ?></span></td>
                                                        <td><?= esc(format_date($h['new_time_start'], 'M j, Y')) ?><br><span class="text-muted"><?= esc($time_range($h['new_time_start'], $h['new_time_end'])) ?></span></td>
                                                        <td><?= esc($h['requested_by']) ?><?= $h['is_exception'] ? '<br><span class="text-muted">exception</span>' : '' ?></td>
                                                        <td><?= nl2br(esc($h['reason'])) ?></td>
                                                        <td><?= esc($h['fname'] ?? 'Unknown') ?></td>
                                                        <td><?= esc($h['mname'] ?? '') ?></td>
                                                        <td><?= esc($h['lname'] ?? '') ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </details>
                        <?php endif; ?>

                        <?php
                        // The panel prints its own section; wrap it in a fold only if it has anything to show.
                        ob_start();
                        render_payment_ack_panel($pdo, 'court', (int) $res['id'], has_permission(payment_ack_permission('court', 'resend')));
                        $ack_html = ob_get_clean();
                        ?>
                        <?php if (trim($ack_html) !== ''): ?>
                            <details class="fold">
                                <summary>Payment acknowledgement</summary>
                                <div class="fold-body"><?= $ack_html ?></div>
                            </details>
                        <?php endif; ?>
                    </div>

                    <div class="court-detail-actions">
                        <div class="card action-card">
                            <div class="card-header"><h2>Actions</h2></div>
                            <div class="card-body">
                                <?php if ($can_manage && $refund_due): ?>
                                    <details class="fold" id="refund" <?= $open_refund ? 'open' : '' ?>>
                                        <summary>Record refund</summary>
                                        <div class="fold-body">
                                            <p class="text-muted fold-hint">After the payment has been paid back to the resident. The payment stays in Revenue Records, marked Refunded.</p>
                                            <form method="post" action="controller.php?action=mark_refunded">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                                <div class="form-group">
                                                    <label for="refund_amount">Amount refunded (₱) *</label>
                                                    <input type="text" inputmode="decimal" id="refund_amount" name="refund_amount" class="form-input" required
                                                           value="<?= esc($old['refund_amount'] ?? money_string(money_to_centavos($res['paid_amount']))) ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label for="refunded_on">Refunded on *</label>
                                                    <input type="date" id="refunded_on" name="refunded_on" class="form-input" required
                                                           max="<?= esc(date('Y-m-d')) ?>" value="<?= esc($old['refunded_on'] ?? date('Y-m-d')) ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label for="refund_note">How it was paid back *</label>
                                                    <input type="text" id="refund_note" name="refund_note" class="form-input" required maxlength="255"
                                                           placeholder="e.g. Cash at the barangay hall, received by the resident" value="<?= esc($old['refund_note'] ?? '') ?>">
                                                </div>
                                                <button type="submit" class="btn btn-primary" data-confirm-label="Record refund" data-confirm-title="Record the refund" data-confirm="Record this refund? The resident is notified that it was paid back.">Mark refunded</button>
                                            </form>
                                        </div>
                                    </details>
                                <?php endif; ?>

                                <?php if ($can_manage && $is_upcoming_confirmed): ?>
                                    <details class="fold" id="reschedule" <?= $open_reschedule ? 'open' : '' ?>>
                                        <summary>Reschedule</summary>
                                        <div class="fold-body">
                                            <p class="text-muted fold-hint">Agree on the new time with the resident first. It can be any future date, but must be within court hours (<?= esc(date('g:i A', strtotime(court_hour_open()))) ?> – <?= esc(date('g:i A', strtotime(court_hour_close()))) ?>). The resident is notified.</p>
                                            <form method="post" action="controller.php?action=reschedule">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                                <div class="form-group">
                                                    <label for="new_date">New date *</label>
                                                    <input type="date" id="new_date" name="new_date" class="form-input" required
                                                           min="<?= esc(date('Y-m-d')) ?>" value="<?= esc($old['new_date'] ?? $res['reservation_date']) ?>">
                                                </div>
                                                <div class="time-row">
                                                    <div class="form-group">
                                                        <label for="new_time_start">Start *</label>
                                                        <input type="time" id="new_time_start" name="new_time_start" class="form-input" required
                                                               min="<?= esc(court_hour_open()) ?>" max="<?= esc(court_hour_close()) ?>"
                                                               value="<?= esc($old['new_time_start'] ?? date('H:i', strtotime($res['time_start']))) ?>">
                                                    </div>
                                                    <div class="form-group">
                                                        <label for="new_time_end">End *</label>
                                                        <input type="time" id="new_time_end" name="new_time_end" class="form-input" required
                                                               min="<?= esc(court_hour_open()) ?>" max="<?= esc(court_hour_close()) ?>"
                                                               value="<?= esc($old['new_time_end'] ?? date('H:i', strtotime($res['time_end']))) ?>">
                                                    </div>
                                                </div>

                                                <div class="form-group">
                                                    <label>Who asked for it? *</label>
                                                    <?php $rb = $old['requested_by'] ?? ''; ?>
                                                    <div class="radio-row">
                                                        <label><input type="radio" name="requested_by" value="Barangay" required <?= $rb === 'Barangay' ? 'checked' : '' ?>> <span>The barangay (court not available)</span></label>
                                                        <label><input type="radio" name="requested_by" value="Resident" <?= $rb === 'Resident' ? 'checked' : '' ?>> <span>The resident</span></label>
                                                    </div>
                                                </div>

                                                <?php if ($policy_issues): ?>
                                                    <div class="alert alert-error">
                                                        <strong>If the resident asked:</strong> this is outside the reservation policy.
                                                        <ul style="margin:6px 0;"><?php foreach ($policy_issues as $issue): ?><li><?= esc($issue) ?></li><?php endforeach; ?></ul>
                                                        You can still go ahead for a valid reason (illness, death in the family, calamity).
                                                        <label class="check-row" style="margin-top:var(--spacing-8);">
                                                            <input type="checkbox" name="is_exception" value="1" <?= ($old['is_exception'] ?? '') === '1' ? 'checked' : '' ?>>
                                                            <span>Exception for a valid reason (explain below)</span>
                                                        </label>
                                                    </div>
                                                <?php endif; ?>

                                                <div class="form-group">
                                                    <label for="reason">Reason *</label>
                                                    <textarea id="reason" name="reason" rows="3" class="form-input" required
                                                              placeholder="e.g. Court used for the barangay assembly; resident agreed by phone to move to Saturday."><?= esc($old['reason'] ?? '') ?></textarea>
                                                </div>
                                                <button type="submit" class="btn btn-primary">Reschedule</button>
                                            </form>
                                        </div>
                                    </details>

                                    <details class="fold fold--danger" id="cancel" <?= $open_cancel ? 'open' : '' ?>>
                                        <summary>Cancel reservation</summary>
                                        <div class="fold-body">
                                            <p class="text-muted fold-hint">
                                                Only when the barangay can't provide the court and no new time works for the resident. The resident sees the reason.
                                                <?php if ($res['is_paid']): ?>The payment becomes <strong>Refund due</strong>; pay it back outside the system, then record it here.<?php endif; ?>
                                            </p>
                                            <form method="post" action="controller.php?action=cancel">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                                <div class="form-group">
                                                    <label for="cancel_reason">Reason *</label>
                                                    <textarea id="cancel_reason" name="cancel_reason" rows="3" class="form-input" required><?= esc($old['cancel_reason'] ?? '') ?></textarea>
                                                </div>
                                                <button type="submit" class="btn btn-danger"
                                                        data-confirm-label="Cancel reservation" data-confirm-title="Cancel the reservation" data-confirm="Cancel <?= esc($requester) ?>'s reservation for <?= esc(format_date($res['reservation_date'], 'M j, Y')) ?>? This can't be undone.">
                                                    Cancel reservation
                                                </button>
                                            </form>
                                        </div>
                                    </details>
                                <?php endif; ?>

                                <?php if (!$has_actions): ?>
                                    <p class="text-muted" style="margin:0;">
                                        <?php if (!$can_manage && ($is_upcoming_confirmed || $refund_due)): ?>
                                            You don't have permission to reschedule, cancel, or record refunds.
                                        <?php else: ?>
                                            Nothing to do on this reservation.
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        // Old links to #reschedule / #cancel / #refund still land on the right section.
        (function () {
            var target = location.hash ? document.querySelector(location.hash) : null;
            if (target && target.tagName === 'DETAILS') {
                target.open = true;
            }
        })();
    </script>
</body>
</html>
