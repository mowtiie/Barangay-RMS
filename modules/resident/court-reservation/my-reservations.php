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
    .reservation-card { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--border-radius-lg); padding: var(--spacing-16); margin-bottom: var(--spacing-12); transition: all 0.2s ease; }
    .reservation-card:hover { box-shadow: var(--shadow-sm); }
    .reservation-card.status--approved { border-left: 4px solid var(--color-success); }
    .reservation-card.status--rejected { border-left: 4px solid var(--color-danger); }
    .reservation-card.status--pending { border-left: 4px solid var(--color-text-light); }
    .reservation-card.status--pending-payment { border-left: 4px solid var(--color-warning); }
    .reservation-card.status--expired { border-left: 4px solid var(--color-text-light); }

    .reservation-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: var(--spacing-12); }
    .reservation-date { font-size: var(--font-size-large); font-weight: var(--font-weight-bold); color: var(--color-text); }
    .reservation-time { font-size: var(--font-size-small); color: var(--color-text-light); margin-top: 2px; }
    .badge { color: var(--color-white); padding: var(--spacing-4) var(--spacing-12); border-radius: var(--border-radius-md); font-size: var(--font-size-small); font-weight: var(--font-weight-bold); display: inline-block; }
    .reservation-purpose { margin: var(--spacing-12) 0; line-height: 1.5; }
    .reservation-purpose-label { font-size: var(--font-size-small); color: var(--color-text-light); text-transform: uppercase; letter-spacing: 0.5px; font-weight: var(--font-weight-bold); }
    .reservation-purpose-text { margin-top: 4px; font-size: var(--font-size-small); }
    .reservation-meta { display: flex; justify-content: space-between; font-size: var(--font-size-small); color: var(--color-text-light); margin-top: var(--spacing-12); padding-top: var(--spacing-12); border-top: 1px solid var(--color-border); }
    .reservation-actions { margin-top: var(--spacing-12); }
    .reservation-actions .btn { font-size: var(--font-size-small); padding: var(--spacing-8) var(--spacing-12); }
</style>

<div class="page-header">
    <h1>My Court Reservations</h1>
    <p class="text-muted">All your requests and their current status. Once approved, your reservation is confirmed.</p>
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

<?php if (empty($reservations)): ?>
    <div style="text-align:center; padding:var(--spacing-48) var(--spacing-16); background:var(--color-surface); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm);">
        <div style="font-size:48px; margin-bottom:var(--spacing-16);">📋</div>
        <h3>No reservations yet</h3>
        <p class="text-muted" style="margin-bottom:var(--spacing-16);">You haven't requested any court reservations yet.</p>
        <a href="index.php" class="btn btn-primary">Make a Reservation</a>
    </div>
<?php else: ?>
    <div>
        <?php foreach ($reservations as $r): ?>
            <div class="reservation-card status--<?= str_replace(' ', '-', strtolower($r['status'] ?? 'pending')) ?>">
                <div class="reservation-header">
                    <div>
                        <div class="reservation-date"><?= esc(format_date($r['reservation_date'], 'M d, Y')) ?></div>
                        <div class="reservation-time"><?= esc(date('g:i A', strtotime($r['time_start']))) ?> – <?= esc(date('g:i A', strtotime($r['time_end']))) ?></div>
                    </div>
                    <span class="badge" style="background-color:<?= court_status_badge_color($r['status']) ?>;">
                        <?= esc($r['status'] ?? 'Pending') ?>
                    </span>
                </div>

                <div class="reservation-purpose">
                    <div class="reservation-purpose-label">Purpose</div>
                    <div class="reservation-purpose-text"><?= esc(mb_strimwidth((string) $r['purpose'], 0, 150, '…')) ?></div>
                </div>

                <div class="reservation-meta">
                    <span>Requested <?= esc(format_date($r['date_created'], 'M d, Y')) ?></span>
                    <span>Ref: <?= esc($r['ref_code'] ?? '—') ?></span>
                </div>

                <?php if ($r['status'] === COURT_STATUS_REJECTED && !empty($r['rejection_reason'])): ?>
                    <div class="alert alert-error" style="margin-top:var(--spacing-12);">
                        <strong>Rejection reason:</strong> <?= esc($r['rejection_reason']) ?>
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_PENDING_PAYMENT && !empty($r['paymongo_checkout_url'])): ?>
                    <div class="reservation-actions">
                        <p class="text-muted" style="font-size:var(--font-size-small); margin:0 0 var(--spacing-8);">
                            Complete payment to submit this request to barangay staff.
                        </p>
                        <a href="<?= esc($r['paymongo_checkout_url']) ?>" target="_blank" rel="noopener" class="btn btn-primary">
                            Pay Now — ₱<?= esc(number_format($court_fee, 2)) ?>
                        </a>
                        <?php if (!empty($r['payment_expires_at'])): ?>
                            <p class="text-muted" style="font-size:var(--font-size-small); margin-top:var(--spacing-8);">
                                Payment expires <?= esc(date('g:i A M j', strtotime($r['payment_expires_at']))) ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_EXPIRED): ?>
                    <div class="alert alert-error" style="margin-top:var(--spacing-12);">
                        Payment window closed. Submit a new request from the calendar.
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
