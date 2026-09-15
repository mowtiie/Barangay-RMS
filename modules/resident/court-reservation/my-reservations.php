<?php
/**
 * =====================================================================
 * MY COURT RESERVATIONS — modules/resident/court-reservation/my-reservations.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.4 — the logged-in resident's own reservation
 * requests and their status. Own account only (resident_id = the
 * session id, never a URL param).
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';

require_resident_login();

court_expire_stale_pending_payments($pdo); // no cron — a lapsed hold should read as Expired the moment the resident checks back

$stmt = $pdo->prepare(
    'SELECT id, purpose, reservation_date, time_start, time_end, status, rejection_reason,
            ref_code, paymongo_checkout_url, payment_expires_at, date_created
     FROM court_reservations
     WHERE resident_id = ?
     ORDER BY date_created DESC'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$reservations = $stmt->fetchAll();

$message = get_message();
$court_fee = court_reservation_fee();

$page_title = 'My Court Reservations — Barangay Balibago Portal';
$active = 'court_reservation';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
</style>

<div class="page-header">
    <h1>My Court Reservations</h1>
    <p class="text-muted">Every request you've made and where it stands.</p>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
<?php endif; ?>

<div class="toolbar">
    <div></div>
    <div class="toolbar-actions">
        <a href="index.php" class="btn btn-primary">+ New Reservation</a>
    </div>
</div>

<div class="table-container">
    <table class="table-striped">
        <thead>
            <tr>
                <th>Date</th>
                <th>Time</th>
                <th>Purpose</th>
                <th>Status</th>
                <th>Requested</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($reservations)): ?>
                <tr><td colspan="5" class="text-center">You haven't requested any court reservations yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($reservations as $r): ?>
                <tr>
                    <td><?= esc(format_date($r['reservation_date'], 'M d, Y')) ?></td>
                    <td><?= esc(date('g:i A', strtotime($r['time_start']))) ?> &ndash; <?= esc(date('g:i A', strtotime($r['time_end']))) ?></td>
                    <td><?= esc(mb_strimwidth((string) $r['purpose'], 0, 70, '…')) ?></td>
                    <td>
                        <span class="badge" style="background-color:<?= court_status_badge_color($r['status']) ?>;">
                            <?= esc($r['status'] ?? 'Pending') ?>
                        </span>
                        <?php if ($r['status'] === COURT_STATUS_REJECTED && !empty($r['rejection_reason'])): ?>
                            <div class="text-muted" style="font-size:12px; margin-top:4px;">
                                Reason: <?= esc($r['rejection_reason']) ?>
                            </div>
                        <?php elseif ($r['status'] === COURT_STATUS_PENDING_PAYMENT && !empty($r['paymongo_checkout_url'])): ?>
                            <div style="margin-top:8px;">
                                <p class="text-muted" style="font-size:12px; margin:0 0 6px;">
                                    Not submitted yet — complete payment to send this to barangay staff.
                                </p>
                                <a href="<?= esc($r['paymongo_checkout_url']) ?>" target="_blank" rel="noopener" class="btn btn-primary" style="font-size:12px; padding:6px 10px;">
                                    Complete Payment — ₱<?= esc(number_format($court_fee, 2)) ?>
                                </a>
                                <?php if (!empty($r['payment_expires_at'])): ?>
                                    <div class="text-muted" style="font-size:12px; margin-top:4px;">
                                        Pay by <?= esc(date('g:i A M j', strtotime($r['payment_expires_at']))) ?>, or this slot is released automatically.
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($r['status'] === COURT_STATUS_EXPIRED): ?>
                            <div class="text-muted" style="font-size:12px; margin-top:4px;">
                                Expired — payment wasn't completed in time. Submit a new request from the calendar.
                            </div>
                        <?php endif; ?>
                    </td>
                    <td><?= esc(format_date($r['date_created'], 'M d, Y')) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
