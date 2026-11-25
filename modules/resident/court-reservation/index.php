<?php
/**
 * Month calendar of court availability plus the booking form (MODULE_SPEC 1.1.4). A booking starts as
 * 'Pending Payment' and the PayMongo webhook makes it 'Confirmed' once paid
 * (docs/plans/COURT_REVISION_PLAN.md). Continue to payment opens the reservation policy dialog
 * (court_policy_groups()); the resident must agree there before the form is sent.
 * Access: Resident AND verification_status = 'Verified', re-checked against the live row here and
 * again in controller.php (a reservation ties up a shared public facility, so a confirmed identity
 * must stand behind it).
 * Calendar colours: red = blocked date or has a Confirmed booking (blocked days are not clickable;
 * booked days still are, because the court can be free at a different time, and the controller does
 * the precise overlap check); blue = has a booking awaiting payment (still bookable at other times);
 * open = nothing on the books.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php';

require_resident_login();
require_feature('eservice.court_reservation');  // System Administrator can switch this e-service off (module 2.8.4)

court_expire_stale_pending_payments($pdo); // no cron, release any lapsed provisional hold before we read availability

$stmt = $pdo->prepare(
    'SELECT firstname, lastname, verification_status
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();
$is_verified = $resident && $resident['verification_status'] === VERIFICATION_VERIFIED;

// Phase 13: court reservations are PayMongo-only, no offline fallback 
// if the fee can't actually be charged right now, don't show a booking
// form that would just fail at submit time.
$court_fee = court_reservation_fee();
$booking_available = paymongo_is_configured() && $court_fee >= (PAYMONGO_MIN_AMOUNT_CENTAVOS / 100);

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$message = get_message();

// Phase 18: this section is also where the notification bell's
// "unseen" flag for court reservations gets cleared, same "viewing
// the list marks it read" convention as the Request Tracker. Remember
// which ones were unseen first, so this visit can point them out
// ("Updated" + the summary at the top of My Reservations), that is the
// resident's confirmation after paying, and how a reschedule or
// cancellation by the barangay shows up (2026-10 revision).
$unseen_stmt = $pdo->prepare('SELECT id FROM court_reservations WHERE resident_id = ? AND resident_seen = 0');
$unseen_stmt->execute([(int) $_SESSION['user_id']]);
$unseen_ids = array_map('intval', $unseen_stmt->fetchAll(PDO::FETCH_COLUMN));

$my_res_stmt = $pdo->prepare(
    'SELECT cr.id, cr.purpose, cr.reservation_date, cr.time_start, cr.time_end, cr.status, cr.rejection_reason,
            cr.ref_code, cr.paymongo_checkout_url, cr.payment_expires_at, cr.date_created,
            cr.cancel_reason, cr.cancelled_at, cr.refund_status, cr.refunded_at,
            EXISTS (SELECT 1 FROM court_reservation_transactions t
                    JOIN payment_type pt ON pt.id = t.payment_type
                    WHERE t.reservation_id = cr.id AND cr.paymongo_link_id IS NOT NULL AND pt.type_name IN (?, ?, ?, ?)) AS paid_online
     FROM court_reservations cr
     WHERE cr.resident_id = ?
     ORDER BY cr.date_created DESC'
);
// paid_online: has an Electronic Payment Acknowledgement to link to.
$my_res_stmt->execute([...online_payment_type_names(), (int) $_SESSION['user_id']]);
$my_reservations = $my_res_stmt->fetchAll();

// Reschedule history per reservation: dates only and who asked. The staff
// reason stays staff-side (it can hold notes about the phone call); the
// resident already got the change by SMS/bell.
$my_reschedules = [];
$hist_stmt = $pdo->prepare(
    'SELECT h.reservation_id, h.old_time_start, h.old_time_end, h.new_time_start, h.new_time_end,
            h.requested_by, h.date_added
     FROM court_reservation_reschedules h
     JOIN court_reservations cr ON cr.id = h.reservation_id
     WHERE cr.resident_id = ?
     ORDER BY h.date_added, h.id'
);
$hist_stmt->execute([(int) $_SESSION['user_id']]);
foreach ($hist_stmt as $h) {
    $my_reschedules[(int) $h['reservation_id']][] = $h;
}

// One line per reservation that changed since the last visit.
$updates = [];
foreach ($my_reservations as $r) {
    if (!in_array((int) $r['id'], $unseen_ids, true)) {
        continue;
    }
    $ref = $r['ref_code'] ?? '#' . $r['id'];
    $when = court_when($r);
    if ($r['status'] === COURT_STATUS_CONFIRMED && !empty($my_reschedules[(int) $r['id']])) {
        $updates[] = ['success', "Reservation {$ref} was moved to {$when}."];
    } elseif ($r['status'] === COURT_STATUS_CONFIRMED) {
        $updates[] = ['success', "Your payment went through. Reservation {$ref} for {$when} is confirmed."];
    } elseif ($r['status'] === COURT_STATUS_CANCELLED) {
        $updates[] = ['error', "Reservation {$ref} for {$when} was cancelled by the barangay."];
    } elseif ($r['refund_status'] === COURT_REFUND_REFUNDED) {
        $updates[] = ['success', "The refund for reservation {$ref} has been recorded."];
    } elseif ($r['refund_status'] === COURT_REFUND_DUE) {
        $updates[] = ['error', "We received your payment for reservation {$ref}, but that time was no longer available."];
    }
}

// Two tabs: Reserve the Court, and My Reservations. Opening the page lands on My Reservations only when something
// there needs the resident (a payment still pending, or a change they have not seen). Viewing that tab marks the
// changes as seen, which clears the bell.
$is_active_reservation = function (array $r): bool {
    return in_array($r['status'], [COURT_STATUS_PENDING_PAYMENT, COURT_STATUS_PENDING], true)
        || $r['refund_status'] === COURT_REFUND_DUE
        || ($r['status'] === COURT_STATUS_CONFIRMED && strtotime((string) $r['time_end']) >= time());
};
$active_reservations = array_values(array_filter($my_reservations, $is_active_reservation));
$past_reservations = array_values(array_filter($my_reservations, fn ($r) => !$is_active_reservation($r)));
$reservation_tag = function (array $r): ?array {
    if ($r['refund_status'] === COURT_REFUND_DUE) {
        return ['Refund due', 'warn'];
    }
    return match ($r['status']) {
        COURT_STATUS_PENDING_PAYMENT => ['Waiting for payment', 'warn'],
        COURT_STATUS_PENDING => ['Being confirmed', 'muted'],
        COURT_STATUS_CANCELLED => ['Cancelled by the barangay', 'danger'],
        COURT_STATUS_REJECTED => ['Rejected', 'danger'],
        COURT_STATUS_EXPIRED => ['Expired', 'muted'],
        COURT_STATUS_CONFIRMED => strtotime((string) $r['time_end']) < time() ? ['Completed', 'muted'] : null,
        default => null,
    };
};
$has_pending_payment = (bool) array_filter($my_reservations, fn ($x) => ($x['status'] ?? '') === COURT_STATUS_PENDING_PAYMENT);

$tab = (string) ($_GET['tab'] ?? '');
if (!in_array($tab, ['reserve', 'reservations'], true)) {
    $tab = isset($_GET['date']) || isset($_GET['ym']) ? 'reserve'
        : ($updates || $has_pending_payment ? 'reservations' : 'reserve');
}
$show_history = $tab === 'reservations' && ($_GET['show'] ?? '') === 'history';
$shown_reservations = $show_history ? $past_reservations : $active_reservations;
if ($tab === 'reservations' && !is_auto_refresh_request()) {
    $pdo->prepare('UPDATE court_reservations SET resident_seen = 1 WHERE resident_id = ? AND resident_seen = 0')
        ->execute([(int) $_SESSION['user_id']]);
}
$self = esc(strtok($_SERVER['REQUEST_URI'] ?? '', '?'));

// ---------------------------------------------------------------------
// Which month, and is a date selected?
// ---------------------------------------------------------------------
$today = new DateTimeImmutable('today');
$currentMonth = $today->format('Y-m');
$maxMonth = $today->modify('+' . court_booking_horizon_days() . ' days')->format('Y-m');

$selectedDate = (string) ($_GET['date'] ?? '');
$selDT = null;
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $selectedDate);
    if ($d && $d->format('Y-m-d') === $selectedDate) {
        $selDT = $d->setTime(0, 0);
    } else {
        $selectedDate = '';
    }
} else {
    $selectedDate = '';
}

// A selected date pins the displayed month to itself; otherwise use ?ym=.
if ($selDT !== null) {
    $ym = $selDT->format('Y-m');
} else {
    $ym = (string) ($_GET['ym'] ?? $currentMonth);
    if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
        $ym = $currentMonth;
    }
}
if ($ym < $currentMonth) {
    $ym = $currentMonth;
}
if ($ym > $maxMonth) {
    $ym = $maxMonth;
}

$viewDate = DateTimeImmutable::createFromFormat('Y-m-d', $ym . '-01')->setTime(0, 0);
$year = (int) $viewDate->format('Y');
$month = (int) $viewDate->format('n');

$prevYm = $viewDate->modify('-1 month')->format('Y-m');
$nextYm = $viewDate->modify('+1 month')->format('Y-m');
$showPrev = $prevYm >= $currentMonth;
$showNext = $nextYm <= $maxMonth;

$avail = $is_verified ? court_month_availability($pdo, $year, $month) : [];

// ---------------------------------------------------------------------
// If a date is selected, work out whether the resident can book it
// ---------------------------------------------------------------------
$selBookable = false;
$selBlockReason = null;
$selUnavailableMsg = null;
if ($is_verified && $selDT !== null) {
    if ($selDT < $today) {
        $selUnavailableMsg = 'That date has already passed.';
    } elseif ($selDT->format('Y-m') > $maxMonth) {
        $selUnavailableMsg = 'That date is too far ahead to book yet.';
    } elseif (($avail[$selectedDate]['blocked_reason'] ?? null) !== null) {
        $r = $avail[$selectedDate]['blocked_reason'];
        $selBlockReason = $r;
        $selUnavailableMsg = 'The barangay has closed the court on this date'
            . ($r !== '' ? ': ' . $r : '.');
    } else {
        $selBookable = true;
    }
}
$selInfo = $selectedDate !== '' ? ($avail[$selectedDate] ?? ['approved' => [], 'pending_count' => 0]) : null;

$page_title = 'Reserve the Court | ' . BARANGAY_NAME;
$active = 'court_reservation';
require __DIR__ . '/../portal/partials/header.php';
?>

<?= court_calendar_styles() ?>

<nav class="page-tabs" aria-label="Court reservation">
    <a href="<?= $self ?>?tab=reserve" class="page-tab<?= $tab === 'reserve' ? ' is-active" aria-current="page' : '' ?>">Reserve the Court</a>
    <a href="<?= $self ?>?tab=reservations" class="page-tab<?= $tab === 'reservations' ? ' is-active" aria-current="page' : '' ?>">My Reservations</a>
</nav>

<?php if ($tab === 'reserve'): ?>
<div class="page-header">
    <h1>Reserve the Barangay Court</h1>
    <p class="text-muted">Pick an open date, choose your time and pay online. You are confirmed once the payment goes through.</p>
</div>
<?php else: ?>
<div class="page-header">
    <h1>My Reservations</h1>
</div>
<?php endif; ?>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
<?php endif; ?>

<?php if ($tab === 'reserve'): ?>
<?php if (!$is_verified): ?>
    <?php $notice_service = 'Court reservations'; $notice_verb = 'book'; require __DIR__ . '/../partials/verification-notice.php'; ?>
<?php elseif (!$booking_available): ?>
    <div class="alert alert-error">
        Court reservations are temporarily unavailable. Online payment
        isn't set up right now. Please check back later or visit the
        barangay hall.
    </div>
<?php else: ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="cal-layout">
        <div class="cal-main">
            <div class="cal-wrap">
                <div class="cal-head">
                    <?php if ($showPrev): ?>
                        <a class="btn btn-secondary" href="?ym=<?= esc($prevYm) ?>" aria-label="Previous month">&larr;</a>
                    <?php else: ?>
                        <span class="btn btn-secondary" style="opacity:.4;cursor:default;">&larr;</span>
                    <?php endif; ?>
                    <h2><?= esc($viewDate->format('F Y')) ?></h2>
                    <?php if ($showNext): ?>
                        <a class="btn btn-secondary" href="?ym=<?= esc($nextYm) ?>" aria-label="Next month">→</a>
                    <?php else: ?>
                        <span class="btn btn-secondary" style="opacity:.4;cursor:default;">→</span>
                    <?php endif; ?>
                </div>

                <?= court_render_calendar(
                    $year,
                    $month,
                    $avail,
                    $today,
                    $selectedDate !== '' ? $selectedDate : null,
                    fn (string $d): string => '?ym=' . urlencode($ym) . '&date=' . urlencode($d) . '#booking',
                    true
                ) ?>

                <?= court_calendar_legend(true) ?>
            </div>
        </div>

        <div class="booking-sidebar" id="booking">
            <div class="booking-panel">
                <?php if ($selectedDate === ''): ?>
                    <div class="booking-empty-state">
                        <div style="font-size:32px; margin-bottom:var(--spacing-16);">📅</div>
                        <h3>Pick a date to start</h3>
                        <p class="text-muted">Green days are open. Choose one to set your time.</p>
                    </div>
                <?php elseif ($selUnavailableMsg !== null): ?>
                    <div class="booking-empty-state">
                        <div style="font-size:32px; margin-bottom:var(--spacing-16);">❌</div>
                        <h3>Unavailable</h3>
                        <div class="alert alert-error"><?= esc($selUnavailableMsg) ?></div>
                        <a href="?ym=<?= esc($ym) ?>" class="btn btn-secondary" style="margin-top:var(--spacing-12);">Pick another date</a>
                    </div>
                <?php elseif ($selBookable): ?>
                    <div class="booking-form-wrapper">
                        <h3><?= esc($selDT->format('l, M j, Y')) ?></h3>

                        <?php $taken = array_merge($selInfo['approved'] ?? [], $selInfo['held'] ?? []); ?>
                        <?php if (!empty($taken)): ?>
                            <?php usort($taken, fn ($x, $y) => strtotime($x['start']) <=> strtotime($y['start'])); ?>
                            <div class="alert alert-error">
                                <strong>Already taken on this date:</strong>
                                <ul style="margin:6px 0 0;">
                                    <?php foreach ($taken as $t): ?>
                                        <li><?= esc($t['start']) ?> &ndash; <?= esc($t['end']) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                Pick a time that doesn't overlap these.
                            </div>
                        <?php endif; ?>

                        <form method="post" action="controller.php" id="booking-form" data-required-blur data-required-submit>
                            <?= csrf_input() ?>
                            <input type="hidden" name="reservation_date" value="<?= esc($selectedDate) ?>">

                            <div class="booking-time-row">
                                <div class="form-group">
                                    <label for="time_start">Start time *</label>
                                    <input type="time" id="time_start" name="time_start" class="form-input" required data-req-msg="Choose a start time."
                                           min="<?= esc(court_hour_open()) ?>" max="<?= esc(court_hour_close()) ?>"
                                           value="<?= esc($old['time_start'] ?? '') ?>">
                                </div>

                                <div class="form-group">
                                    <label for="time_end">End time *</label>
                                    <input type="time" id="time_end" name="time_end" class="form-input" required data-req-msg="Choose an end time."
                                           min="<?= esc(court_hour_open()) ?>" max="<?= esc(court_hour_close()) ?>"
                                           value="<?= esc($old['time_end'] ?? '') ?>">
                                </div>
                            </div>
                            <div class="form-help booking-hours-help">Court hours: <?= esc(date('g:i A', strtotime(court_hour_open()))) ?> – <?= esc(date('g:i A', strtotime(court_hour_close()))) ?></div>

                            <div class="form-group">
                                <label for="purpose">Purpose *</label>
                                <textarea id="purpose" name="purpose" class="form-input" rows="2" required data-req-msg="Enter what the court is for."
                                          placeholder="e.g. Basketball league, birthday celebration, community meeting"><?= esc($old['purpose'] ?? '') ?></textarea>
                            </div>

                            <input type="hidden" name="accept_policy" id="accept_policy" value="">

                            <div class="court-checkout">
                                <div class="court-checkout__summary">
                                    <div class="court-checkout__when" id="booking-summary" aria-live="polite">
                                        <strong><?= esc($selDT->format('l, M j, Y')) ?></strong>
                                        <small data-summary-time>Choose a start and end time above.</small>
                                    </div>
                                    <div class="court-checkout__total">₱<?= esc(peso_plain($court_fee)) ?></div>
                                </div>
                                <button type="submit" class="btn btn-primary" id="booking-submit">Continue to payment &middot; ₱<?= esc(peso_plain($court_fee)) ?></button>
                            </div>
                            <noscript><p class="form-help">Booking needs JavaScript (to confirm the reservation policy). Please enable it, or book in person at the Barangay Hall.</p></noscript>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php endif; ?>
<?php endif; ?>

<style>
    .reservation-card { background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--border-radius-lg); padding: var(--spacing-16); margin-bottom: var(--spacing-12); transition: all 0.2s ease; }
    .reservation-card:hover { box-shadow: var(--shadow-sm); }
    .reservation-card.status--confirmed { border-left: 4px solid var(--color-success); }
    .reservation-card.status--cancelled { border-left: 4px solid var(--color-danger); }
    .reservation-card.status--rejected { border-left: 4px solid var(--color-danger); }
    .reservation-card.status--pending { border-left: 4px solid var(--color-text-light); }
    .reservation-card.status--pending-payment { border-left: 4px solid var(--color-warning); }
    .reservation-card.status--expired { border-left: 4px solid var(--color-text-light); }

    .reservation-header { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: var(--spacing-8); margin-bottom: var(--spacing-12); }
    .reservation-date { font-size: var(--font-size-large); font-weight: var(--font-weight-bold); color: var(--color-text); }
    .reservation-time { font-size: 14px; color: var(--color-text-light); margin-top: 2px; }
    .reservation-purpose { margin: var(--spacing-12) 0; line-height: 1.5; }
    .reservation-purpose-label { font-size: var(--font-size-small); color: var(--color-text-light); text-transform: uppercase; letter-spacing: 0.5px; font-weight: var(--font-weight-bold); }
    .reservation-purpose-text { margin-top: 4px; font-size: 14px; }
    .reservation-tags { display: flex; gap: var(--spacing-4); flex-wrap: wrap; justify-content: flex-end; }
    .res-tag { flex: 0 0 auto; font-size: 12px; font-weight: var(--font-weight-bold); padding: 3px 10px; border-radius: 999px; white-space: nowrap; background: var(--color-surface-2); color: var(--color-text-light); border: 1px solid var(--color-border); }
    .res-tag--warn { background: var(--alert-warning-bg); color: var(--alert-warning-text); border-color: transparent; }
    .res-tag--danger { background: var(--alert-error-bg); color: var(--alert-error-text); border-color: transparent; }
    .res-tag--new { background: var(--color-primary); color: #fff; border-color: transparent; }
    .reservation-ref { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--spacing-8) var(--spacing-12); margin-top: var(--spacing-12); padding: var(--spacing-12); border-radius: var(--border-radius-md); background: var(--color-surface-2); }
    .reservation-ref small { display: block; font-size: 14px; color: var(--color-text-light); }
    .reservation-ref strong { font-size: 24px; letter-spacing: 3px; font-family: ui-monospace, Consolas, monospace; }
    .reservation-ref a { display: inline-flex; align-items: center; min-height: 44px; font-size: 14px; }
    .reservation-actions { margin-top: var(--spacing-12); }
    /* Responsive layout, resident page only (court_calendar_styles() is shared with the staff page).
       Desktop (1100px and up): calendar and booking panel side by side. Tablet and phone: one
       column, calendar first, then the panel. */
    .cal-layout { align-items: flex-start; }
    .booking-sidebar { flex: 0 0 380px; min-width: 0; scroll-margin-top: 80px; }
    @media (min-width: 1100px) and (min-height: 800px) { .cal-main { position: sticky; top: 80px; } }
    .cal-head .btn { min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
    .cal-cell.day--selected { background: var(--color-primary); border-color: var(--color-primary); color: #fff; outline: none; box-shadow: 0 0 0 3px var(--color-surface), 0 0 0 5px var(--color-primary); }
    .booking-time-row { display: grid; grid-template-columns: 1fr 1fr; gap: var(--spacing-12); }
    .booking-time-row .form-input { width: 100%; min-width: 0; }
    .booking-hours-help { margin: calc(-1 * var(--spacing-4)) 0 var(--spacing-12); }
    #purpose { resize: none; }
    .court-checkout { margin-top: var(--spacing-16); padding: var(--spacing-16); border: 2px solid var(--color-primary); border-radius: var(--border-radius-lg); background: var(--color-surface); }
    .court-checkout__summary { display: flex; justify-content: space-between; align-items: baseline; gap: var(--spacing-16); flex-wrap: wrap; padding-bottom: var(--spacing-12); margin-bottom: var(--spacing-12); border-bottom: 1px solid var(--color-border); }
    .court-checkout__when strong { display: block; }
    .court-checkout__when small { display: block; color: var(--color-text-light); }
    .court-checkout__when small.is-error { color: var(--color-danger); }
    .court-checkout__total { font-size: 28px; font-weight: var(--font-weight-bold); }
    .court-checkout .btn { width: 100%; min-height: 48px; font-size: var(--font-size-base); }
    .court-toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--spacing-12); margin-bottom: var(--spacing-16); }
    .court-toolbar .btn-link { min-height: 44px; }
    .court-filter { display: flex; flex-wrap: wrap; gap: var(--spacing-8); }
    .court-filter a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 var(--spacing-16); border: 1px solid var(--color-border); border-radius: 999px; font-size: var(--font-size-small); font-weight: var(--font-weight-bold); color: var(--color-text-light); text-decoration: none; }
    .court-filter a.is-active { background: var(--color-primary); border-color: var(--color-primary); color: #fff; }
    .court-empty { text-align: center; padding: var(--spacing-48) var(--spacing-16); background: var(--color-surface); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-16); }
    .court-empty h3 { margin: 0 0 var(--spacing-8); }
    .reservation-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 360px), 1fr)); gap: var(--spacing-12); align-items: start; }
    .reservation-list .reservation-card { margin-bottom: 0; }

    @media (max-width: 1099px) {
        .cal-layout { flex-direction: column; align-items: stretch; }
        .booking-sidebar { flex: 1 1 auto; width: 100%; }
        .booking-form-wrapper { max-width: 720px; margin: 0 auto; }
    }
    @media (max-width: 380px) {
        .booking-time-row { grid-template-columns: 1fr; }
    }
    .policy-group { margin-bottom: var(--spacing-24); }
    .policy-group p { margin: 0 0 var(--spacing-8); }
    .policy-keypoints { list-style: none; margin: 0 0 var(--spacing-24); padding: var(--spacing-16); display: grid; gap: var(--spacing-12); border: 1px solid var(--color-border); border-left: 5px solid var(--alert-error-text); border-radius: var(--border-radius-md); background: var(--color-surface-2); }
    .policy-keypoints li { display: flex; align-items: flex-start; gap: var(--spacing-12); }
    .policy-keypoints__icon { flex: 0 0 auto; width: 36px; height: 36px; border-radius: 50%; background: var(--color-surface); display: inline-flex; align-items: center; justify-content: center; font-size: 18px; }
    .policy-keypoints strong { display: block; }
    #policy-short .btn { min-height: 44px; }
    .policy-booking { margin: var(--spacing-12) 0 0; padding: var(--spacing-8) var(--spacing-12); border-radius: var(--border-radius-md); background: var(--color-surface-2); font-weight: var(--font-weight-bold); line-height: 1.4; }
    .policy-booking[hidden] { display: none; }
    .policy-group h3 { font-size: var(--font-size-large); margin: 0 0 var(--spacing-8); }
    /* The floating chatbot button shares the overlay's z-index and would sit on top of the dialog. */
    body:has(#policy-modal:not([hidden])) #chatbot { display: none; }
    .reservation-note { margin: var(--spacing-12) 0 0; font-size: 14px; line-height: 1.5; }
    .reservation-note ul { margin: 4px 0 0; padding-left: var(--spacing-16); }
    .reservation-actions .btn { width: 100%; min-height: 48px; }
</style>

<?php if ($tab === 'reservations'): ?>

<?php foreach ($updates as [$type, $text]): ?>
    <div class="alert alert-<?= $type ?>"><?= esc($text) ?></div>
<?php endforeach; ?>

<?php if (empty($my_reservations)): ?>
    <div class="court-empty">
        <h3>No reservations yet</h3>
        <p class="text-muted">Pick a date on the Reserve the Court tab to make your first one.</p>
        <a href="<?= $self ?>?tab=reserve" class="btn btn-primary">Reserve the court</a>
    </div>
<?php else: ?>
    <div class="court-toolbar">
        <div class="court-filter">
            <a href="<?= $self ?>?tab=reservations" class="<?= $show_history ? '' : 'is-active' ?>">Active (<?= count($active_reservations) ?>)</a>
            <a href="<?= $self ?>?tab=reservations&amp;show=history" class="<?= $show_history ? 'is-active' : '' ?>">Past &amp; closed (<?= count($past_reservations) ?>)</a>
        </div>
        <button type="button" class="btn-link" data-policy-open="view">Reservation policy</button>
    </div>

    <?php if (empty($shown_reservations)): ?>
        <div class="court-empty">
            <h3><?= $show_history ? 'Nothing here' : 'No active reservations' ?></h3>
            <p class="text-muted"><?= $show_history ? 'Past, cancelled and expired reservations will be listed here.' : 'You have no upcoming or unpaid reservations.' ?></p>
            <?php if (!$show_history): ?><a href="<?= $self ?>?tab=reserve" class="btn btn-primary">Reserve the court</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="reservation-list"<?= $has_pending_payment ? ' data-autorefresh="15"' : '' ?>>
        <?php foreach ($shown_reservations as $r): ?>
            <div class="reservation-card status--<?= str_replace(' ', '-', strtolower($r['status'] ?? 'pending')) ?>">
                <div class="reservation-header">
                    <div>
                        <div class="reservation-date"><?= esc(format_date($r['reservation_date'], 'M d, Y')) ?></div>
                        <div class="reservation-time"><?= esc(date('g:i A', strtotime($r['time_start']))) ?> – <?= esc(date('g:i A', strtotime($r['time_end']))) ?></div>
                    </div>
                    <span class="reservation-tags">
                        <?php if (in_array((int) $r['id'], $unseen_ids, true)): ?>
                            <span class="res-tag res-tag--new">Updated</span>
                        <?php endif; ?>
                        <?php $tag = $reservation_tag($r); ?>
                        <?php if ($tag): ?><span class="res-tag res-tag--<?= esc($tag[1]) ?>"><?= esc($tag[0]) ?></span><?php endif; ?>
                    </span>
                </div>

                <div class="reservation-purpose">
                    <div class="reservation-purpose-label">Purpose</div>
                    <div class="reservation-purpose-text"><?= esc(mb_strimwidth((string) $r['purpose'], 0, 150, '…')) ?></div>
                </div>

                <div class="reservation-ref">
                    <div>
                        <small><?= $r['status'] === COURT_STATUS_CONFIRMED ? 'Show this reference at the barangay hall or the court' : 'Reference' ?></small>
                        <strong><?= esc($r['ref_code'] ?? '') ?></strong>
                    </div>
                    <?php if ($r['paid_online']): ?>
                        <a href="<?= esc(BASE_URL) ?>/modules/resident/payment-acknowledgement.php?type=court&id=<?= (int) $r['id'] ?>" target="_blank">Payment acknowledgement</a>
                    <?php endif; ?>
                </div>

                <?php if ($r['status'] === COURT_STATUS_REJECTED && !empty($r['rejection_reason'])): ?>
                    <div class="alert alert-error" style="margin-top:var(--spacing-12);">
                        <strong>Rejection reason:</strong> <?= esc($r['rejection_reason']) ?>
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_PENDING_PAYMENT && !empty($r['paymongo_checkout_url'])): ?>
                    <div class="reservation-actions">
                        <a href="<?= esc($r['paymongo_checkout_url']) ?>" class="btn btn-primary">Continue to payment</a>
                        <p class="reservation-note">
                            <?php if (!empty($r['payment_expires_at'])): ?>Your time is held until <?= esc(date('g:i A M j', strtotime($r['payment_expires_at']))) ?>. <?php endif; ?>This page updates by itself once you pay.
                        </p>
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_EXPIRED && $r['refund_status'] === null): ?>
                    <div class="alert alert-error" style="margin-top:var(--spacing-12);">
                        Payment window closed. Submit a new request from the calendar above.
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_EXPIRED): ?>
                    <div class="alert alert-error" style="margin-top:var(--spacing-12);">
                        Your payment arrived after this time had been taken, so the reservation couldn't be confirmed.
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_CANCELLED): ?>
                    <div class="alert alert-error" style="margin-top:var(--spacing-12);">
                        <strong>Cancelled by the barangay<?= $r['cancelled_at'] ? ' on ' . esc(format_date($r['cancelled_at'], 'M j, Y')) : '' ?>.</strong>
                        <?php if (!empty($r['cancel_reason'])): ?>Reason: <?= esc($r['cancel_reason']) ?><?php endif; ?>
                    </div>
                <?php elseif ($r['status'] === COURT_STATUS_PENDING): ?>
                    <p class="text-muted" style="font-size:var(--font-size-small); margin:var(--spacing-12) 0 0;">
                        Paid. The barangay is confirming this reservation.
                    </p>
                <?php endif; ?>

                <?php if ($r['refund_status'] === COURT_REFUND_DUE): ?>
                    <p class="reservation-note">
                        <strong>Refund:</strong> the barangay will contact you to arrange a new schedule or a refund of your payment.
                        <?php $phone = trim(barangay_setting('contact_phone')); ?>
                        <?php if ($phone !== ''): ?>You can also call <?= esc($phone) ?>.<?php endif; ?>
                    </p>
                <?php elseif ($r['refund_status'] === COURT_REFUND_REFUNDED): ?>
                    <p class="reservation-note">
                        <strong>Refunded</strong><?= $r['refunded_at'] ? ' on ' . esc(format_date($r['refunded_at'], 'M j, Y')) : '' ?>.
                    </p>
                <?php endif; ?>

                <?php if (!empty($my_reschedules[(int) $r['id']])): ?>
                    <div class="reservation-note">
                        <strong>Rescheduled:</strong>
                        <ul>
                            <?php foreach ($my_reschedules[(int) $r['id']] as $h): ?>
                                <li>
                                    <?= esc(format_date($h['old_time_start'], 'M j, Y')) ?>, <?= esc(date('g:i A', strtotime($h['old_time_start']))) ?>–<?= esc(date('g:i A', strtotime($h['old_time_end']))) ?>
                                    &rarr; <?= esc(format_date($h['new_time_start'], 'M j, Y')) ?>, <?= esc(date('g:i A', strtotime($h['new_time_start']))) ?>–<?= esc(date('g:i A', strtotime($h['new_time_end']))) ?>
                                    <span class="text-muted">(<?= $h['requested_by'] === 'Resident' ? 'at your request' : 'by the barangay' ?>, <?= esc(format_date($h['date_added'], 'M j, Y')) ?>)</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php endif; ?>

<?php
// ---------------------------------------------------------------------
// Reservation policy dialog. View mode (My Reservations): Close only. Accept mode (Continue to
// payment): the full text with "I agree" unlocked at its end, or a short reminder of the key terms
// once the resident has agreed to this exact text earlier in the session. Either way the click is
// the agreement for this booking. UX only: controller.php still requires accept_policy.
// ---------------------------------------------------------------------
$policy_groups = court_policy_groups();
$policy_seen = ($_SESSION['court_policy_seen'] ?? '') === court_policy_hash();
$key_points = [
    ['&#128179;', 'Pay in full now', 'The ₱' . peso_plain($court_fee) . ' fee is paid when you book.'],
    ['&#128683;', 'No refund at your request', 'You cannot cancel it yourself. Only the barangay can cancel.'],
    ['&#9201;&#65039;', 'Your time is held for ' . court_payment_window_minutes() . ' minutes', 'If you have not paid by then, someone else can book it.'],
];
?>
<div class="modal-overlay" id="policy-modal" hidden>
    <div class="modal modal--document" role="dialog" aria-modal="true" aria-labelledby="policy-title">
        <div class="modal-document-header">
            <h2 class="modal-title" id="policy-title">Reservation Policy</h2>
            <p class="form-help" id="policy-lead">Cancellation, rescheduling and refunds for court reservations.</p>
            <p class="policy-booking" id="policy-booking" hidden></p>
        </div>

        <div class="modal-progress" id="policy-progress" aria-hidden="true" hidden><span></span></div>

        <div class="modal-document-body" id="policy-body" tabindex="0" aria-label="Reservation policy text">
            <ul class="policy-keypoints" aria-label="Key points">
                <?php foreach ($key_points as [$icon, $title, $detail]): ?>
                    <li>
                        <span class="policy-keypoints__icon" aria-hidden="true"><?= $icon ?></span>
                        <span><strong><?= esc($title) ?></strong><?= esc($detail) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php foreach ($policy_groups as $heading => $points): ?>
                <div class="policy-group">
                    <h3><?= esc($heading) ?></h3>
                    <?php foreach ($points as $point): ?><p><?= court_policy_html($point) ?></p><?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="modal-document-body" id="policy-short" tabindex="0" aria-label="Key terms of the reservation policy" hidden>
            <ul class="policy-keypoints" aria-label="Key points">
                <?php foreach ($key_points as [$icon, $title, $detail]): ?>
                    <li>
                        <span class="policy-keypoints__icon" aria-hidden="true"><?= $icon ?></span>
                        <span><strong><?= esc($title) ?></strong><?= esc($detail) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn btn-secondary" id="policy-show-full">Read the full policy</button>
        </div>

        <div class="modal-document-footer">
            <p class="modal-document-hint" id="policy-hint" aria-live="polite" hidden></p>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" id="policy-close">Close</button>
                <button type="button" class="btn btn-primary" id="policy-agree" hidden>I agree and pay ₱<?= esc(peso_plain($court_fee)) ?></button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var start = document.getElementById('time_start');
        var end = document.getElementById('time_end');
        var summary = document.getElementById('booking-summary');
        if (!start || !end || !summary) { return; }
        var line = summary.querySelector('[data-summary-time]');

        function minutes(v) {
            var p = v.split(':');
            return parseInt(p[0], 10) * 60 + parseInt(p[1], 10);
        }
        function clock(v) {
            var m = minutes(v);
            var h = Math.floor(m / 60);
            return ((h + 11) % 12 + 1) + ':' + ('0' + (m % 60)).slice(-2) + ' ' + (h < 12 ? 'AM' : 'PM');
        }
        function update() {
            if (start.value) { end.min = start.value; }
            line.className = '';
            if (!start.value || !end.value) { line.textContent = 'Choose a start and end time above.'; return; }
            var span = minutes(end.value) - minutes(start.value);
            if (span <= 0) {
                line.className = 'is-error';
                line.textContent = 'Please choose an end time that is after the start time.';
                return;
            }
            var hours = Math.floor(span / 60), mins = span % 60;
            var length = (hours ? hours + (hours === 1 ? ' hour' : ' hours') : '') + (hours && mins ? ' ' : '') + (mins ? mins + ' minutes' : '');
            line.textContent = clock(start.value) + ' to ' + clock(end.value) + ' (' + length + ')';
        }
        start.addEventListener('input', update);
        end.addEventListener('input', update);
        update();
    })();
</script>

<script>
    (function () {
        var modal = document.getElementById('policy-modal');
        var body = document.getElementById('policy-body');
        var shortBox = document.getElementById('policy-short');
        var lead = document.getElementById('policy-lead');
        var hint = document.getElementById('policy-hint');
        var progress = document.getElementById('policy-progress');
        var booking = document.getElementById('policy-booking');
        var closeBtn = document.getElementById('policy-close');
        var agreeBtn = document.getElementById('policy-agree');
        var showFull = document.getElementById('policy-show-full');
        var form = document.getElementById('booking-form');
        var accept = document.getElementById('accept_policy');
        var seenBefore = <?= $policy_seen ? 'true' : 'false' ?>;
        var accepting = false;
        var scrolledToEnd = false;
        var returnFocus = null;

        // 24px of slack for sub-pixel rounding and zoom; true at once when the text fits without scrolling.
        function reachedEnd() {
            return body.scrollHeight - body.scrollTop - body.clientHeight <= 24;
        }

        function refresh() {
            progress.hidden = !accepting || body.hidden;
            if (!accepting || body.hidden) { return; }
            if (!scrolledToEnd && reachedEnd()) { scrolledToEnd = true; }
            var room = body.scrollHeight - body.clientHeight;
            var share = scrolledToEnd || room <= 0 ? 1 : Math.min(1, body.scrollTop / room);
            progress.firstElementChild.style.width = Math.round(share * 100) + '%';
            progress.classList.toggle('is-done', scrolledToEnd);
            hint.classList.toggle('is-done', scrolledToEnd);
            agreeBtn.disabled = !scrolledToEnd;
            hint.textContent = scrolledToEnd ? 'You have read the whole policy. You can now agree and pay.' : 'Scroll to the end of the policy to continue.';
        }

        function showFullText() {
            body.hidden = false;
            shortBox.hidden = true;
            body.scrollTop = 0;
            refresh();
            body.focus();
        }

        function openModal(mode) {
            returnFocus = document.activeElement;
            accepting = mode === 'accept';
            scrolledToEnd = false;
            closeBtn.textContent = accepting ? 'Cancel' : 'Close';
            agreeBtn.hidden = !accepting;
            hint.hidden = !accepting;
            lead.textContent = accepting
                ? 'Please read this before you pay. By continuing you agree to it for this reservation.'
                : 'Cancellation, rescheduling and refunds for court reservations.';
            modal.hidden = false;
            document.body.style.overflow = 'hidden';
            hint.classList.remove('is-done');
            booking.hidden = !accepting;
            if (accepting) {
                var date = document.querySelector('.court-checkout__when strong');
                var time = document.querySelector('[data-summary-time]');
                var total = document.querySelector('.court-checkout__total');
                booking.textContent = date.textContent + ' · ' + time.textContent + ' · ' + total.textContent;
            }
            if (accepting && seenBefore) {
                body.hidden = true;
                progress.hidden = true;
                shortBox.hidden = false;
                agreeBtn.disabled = false;
                hint.textContent = 'You agreed to this policy earlier in this session. Please confirm again.';
                shortBox.focus();
            } else {
                showFullText();
            }
        }

        function closeModal() {
            modal.hidden = true;
            document.body.style.overflow = '';
            if (returnFocus && returnFocus.focus) { returnFocus.focus(); }
        }

        document.querySelectorAll('[data-policy-open]').forEach(function (btn) {
            btn.addEventListener('click', function () { openModal('view'); });
        });
        closeBtn.addEventListener('click', closeModal);
        modal.addEventListener('click', function (e) { if (e.target === modal) { closeModal(); } });
        document.addEventListener('keydown', function (e) {
            if (!modal.hidden && e.key === 'Escape') { closeModal(); }
        });
        body.addEventListener('scroll', refresh, { passive: true });
        window.addEventListener('resize', refresh);
        showFull.addEventListener('click', function () {
            seenBefore = false;
            showFullText();
        });

        if (!form) { return; }
        form.addEventListener('submit', function (e) {
            if (accept.value === '1') { return; }
            // An incomplete form is left to the page's own required-field messages.
            if (!form.checkValidity()) { return; }
            e.preventDefault();
            openModal('accept');
        });
        agreeBtn.addEventListener('click', function () {
            accept.value = '1';
            closeModal();
            form.requestSubmit();
        });
    })();
</script>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
