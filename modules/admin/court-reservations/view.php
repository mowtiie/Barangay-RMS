<?php
/**
 * =====================================================================
 * COURT RESERVATION  ONE RESERVATION  modules/admin/court-reservations/view.php
 * =====================================================================
 * The detail page for a single reservation, opened from the list's
 * "Open" toolbar button.
 *
 * 2026-10 revision (docs/COURT_REVISION_PLAN.md §3.2): no approve /
 * reject. When the court can't be used, staff contact the resident, agree
 * on a new time or a cancellation, then carry it out here:
 *   - Reschedule  (upcoming Confirmed only) new date + time within court
 *     hours, who asked, and why. A resident request outside the policy
 *     shows the reasons and needs "exception for a valid reason".
 *   - Cancel  (upcoming Confirmed only) with a reason the resident sees;
 *     a paid reservation becomes Refund due.
 *   - Mark refunded  (Refund due only) date + how it was paid back.
 * All three POST to controller.php, which re-checks everything.
 *
 * Access: court_reservations.view to open it, court_reservations.manage
 * (checked again in the controller) to act.
 * =====================================================================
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
            EXISTS (SELECT 1 FROM court_reservation_transactions t WHERE t.reservation_id = cr.id) AS is_paid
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
    'SELECT h.*, u.fname, u.lname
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
$policy_issues = $is_upcoming_confirmed ? court_reschedule_policy_issues($pdo, $res) : [];
$blocked_reason = $is_upcoming_confirmed ? court_blocked_reason($pdo, $res['reservation_date']) : null;
$time_range = fn (string $s, string $e): string => date('g:i A', strtotime($s)) . ' – ' . date('g:i A', strtotime($e));

$message = get_message();
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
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
        .action-card { max-width:640px; margin-top:var(--spacing-24); }
        .action-card textarea { width:100%; }
        .time-row { display:flex; gap:var(--spacing-16); flex-wrap:wrap; }
        .time-row .form-group { flex:1; min-width:150px; }
        .radio-row { display:flex; gap:var(--spacing-24); flex-wrap:wrap; }
        .radio-row label, .check-row { display:flex; gap:var(--spacing-8); align-items:flex-start; font-weight:normal; cursor:pointer; }
        .check-row input, .radio-row input { margin-top:3px; }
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
                    <h1>Reservation <?= esc($res['ref_code'] ?? '#' . (int) $res['id']) ?></h1>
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

                <div class="section">
                    <dl class="detail-list">
                        <dt>Resident</dt>
                        <dd><?= esc($requester) ?></dd>

                        <dt>Contact</dt>
                        <dd><?= esc($res['contact_no'] ?: '') ?><?= $res['email'] ? ' · ' . esc($res['email']) : '' ?></dd>

                        <dt>Date</dt>
                        <dd><?= esc(format_date($res['reservation_date'], 'l, M j, Y')) ?></dd>

                        <dt>Time</dt>
                        <dd><?= esc($time_range($res['time_start'], $res['time_end'])) ?></dd>

                        <dt>Purpose</dt>
                        <dd><?= nl2br(esc($res['purpose'])) ?></dd>

                        <dt>Booked on</dt>
                        <dd><?= esc(format_date($res['date_created'], 'M j, Y g:i A')) ?></dd>

                        <dt>Status</dt>
                        <dd>
                            <span class="badge" style="background-color:<?= court_status_badge_color($res['status']) ?>;"><?= esc($res['status']) ?></span>
                            <?php if ($res['confirmed_at']): ?>
                                <span class="text-muted">since <?= esc(format_date($res['confirmed_at'], 'M j, Y g:i A')) ?></span>
                            <?php endif; ?>
                        </dd>

                        <dt>Policy accepted</dt>
                        <dd><?= $res['policy_accepted_at'] ? esc(format_date($res['policy_accepted_at'], 'M j, Y g:i A')) : '<span class="text-muted">No record (booked before the policy was added)</span>' ?></dd>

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

                        <?php if ($res['refund_status'] !== null): ?>
                            <dt>Refund</dt>
                            <dd>
                                <?php if ($res['refund_status'] === COURT_REFUND_DUE): ?>
                                    <span class="badge" style="background-color:var(--color-danger);">Refund due</span>
                                    <span class="text-muted">Contact the resident and pay it back, then record it below.</span>
                                <?php else: ?>
                                    <span class="badge" style="background-color:var(--color-text-light);">Refunded</span>
                                    <?= esc(format_date($res['refunded_at'], 'M j, Y')) ?>
                                    <?php if ($res['refunded_fname'] !== null): ?>by <?= esc(trim($res['refunded_fname'] . ' ' . $res['refunded_lname'])) ?><?php endif; ?>
                                    <br><?= esc((string) $res['refund_note']) ?>
                                <?php endif; ?>
                            </dd>
                        <?php endif; ?>
                    </dl>
                </div>

                <?php if ($history): ?>
                    <div class="section">
                        <h2>Reschedule history</h2>
                        <div class="table-container">
                            <table class="table-striped">
                                <thead>
                                    <tr><th>When</th><th>From</th><th>To</th><th>Asked by</th><th>Reason</th><th>Staff</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $h): ?>
                                        <tr>
                                            <td><?= esc(format_date($h['date_added'], 'M j, Y g:i A')) ?></td>
                                            <td><?= esc(format_date($h['old_time_start'], 'M j, Y')) ?><br><span class="text-muted"><?= esc($time_range($h['old_time_start'], $h['old_time_end'])) ?></span></td>
                                            <td><?= esc(format_date($h['new_time_start'], 'M j, Y')) ?><br><span class="text-muted"><?= esc($time_range($h['new_time_start'], $h['new_time_end'])) ?></span></td>
                                            <td><?= esc($h['requested_by']) ?><?= $h['is_exception'] ? '<br><span class="text-muted">exception</span>' : '' ?></td>
                                            <td><?= nl2br(esc($h['reason'])) ?></td>
                                            <td><?= esc(trim(($h['fname'] ?? '') . ' ' . ($h['lname'] ?? '')) ?: 'Unknown') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($can_manage && $is_upcoming_confirmed): ?>
                    <div class="card action-card" id="reschedule">
                        <div class="card-header"><h2>Reschedule</h2></div>
                        <div class="card-body">
                            <p class="text-muted">Agree on the new time with the resident first. It can be any future date, but must be within court hours (<?= esc(date('g:i A', strtotime(court_hour_open()))) ?> – <?= esc(date('g:i A', strtotime(court_hour_close()))) ?>). The resident is notified.</p>
                            <form method="post" action="controller.php?action=reschedule">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                <div class="time-row">
                                    <div class="form-group">
                                        <label for="new_date">New date *</label>
                                        <input type="date" id="new_date" name="new_date" class="form-input" required
                                               min="<?= esc(date('Y-m-d')) ?>" value="<?= esc($old['new_date'] ?? $res['reservation_date']) ?>">
                                    </div>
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
                    </div>

                    <div class="card action-card" id="cancel">
                        <div class="card-header"><h2>Cancel</h2></div>
                        <div class="card-body">
                            <p class="text-muted">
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
                                        data-confirm="Cancel <?= esc($requester) ?>'s reservation for <?= esc(format_date($res['reservation_date'], 'M j, Y')) ?>? This can't be undone.">
                                    Cancel reservation
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($can_manage && $res['refund_status'] === COURT_REFUND_DUE): ?>
                    <div class="card action-card" id="refund">
                        <div class="card-header"><h2>Record refund</h2></div>
                        <div class="card-body">
                            <p class="text-muted">After the payment has been paid back to the resident. The payment stays in Revenue Records, marked Refunded.</p>
                            <form method="post" action="controller.php?action=mark_refunded">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                <div class="time-row">
                                    <div class="form-group">
                                        <label for="refunded_on">Refunded on *</label>
                                        <input type="date" id="refunded_on" name="refunded_on" class="form-input" required
                                               max="<?= esc(date('Y-m-d')) ?>" value="<?= esc($old['refunded_on'] ?? date('Y-m-d')) ?>">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="refund_note">How it was paid back *</label>
                                    <input type="text" id="refund_note" name="refund_note" class="form-input" required maxlength="255"
                                           placeholder="e.g. Cash at the barangay hall, received by the resident" value="<?= esc($old['refund_note'] ?? '') ?>">
                                </div>
                                <button type="submit" class="btn btn-primary">Mark refunded</button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!$can_manage && ($is_upcoming_confirmed || $res['refund_status'] === COURT_REFUND_DUE)): ?>
                    <p class="text-muted mt-24">You don't have permission to reschedule, cancel, or record refunds.</p>
                <?php endif; ?>

                <?php render_payment_ack_panel($pdo, 'court', (int) $res['id'], has_permission(payment_ack_permission('court', 'resend'))); ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
