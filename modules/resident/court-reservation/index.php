<?php
/**
 * =====================================================================
 * COURT RESERVATION (resident side) — modules/resident/court-reservation/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.4 — a month calendar of court availability plus a
 * booking form. Feeds `court_reservations` as status='Pending Payment'
 * (Phase 13 — mandatory PayMongo payment before a request reaches staff;
 * see controller.php's header); staff approve/reject in Phase 8B once
 * it's paid and shows as 'Pending'.
 *
 * ACCESS: 'Resident' role AND verification_status = 'Verified' — the
 * same gate as Document Request (a reservation ties up a shared public
 * facility, so it needs a confirmed identity behind it). A resident
 * only ever gets a session once Verified; this re-checks the live row
 * anyway, and controller.php re-checks again before writing.
 *
 * Calendar colour coding (MODULE_SPEC.md 1.1.4):
 *   red  — barangay-blocked date (event/holiday) OR has an Approved
 *          reservation. Blocked days aren't clickable; days that merely
 *          have an Approved booking still are, because the court can be
 *          free at a DIFFERENT time that day — the controller does the
 *          precise time-overlap check.
 *   blue — has a Pending reservation (still bookable; the resident just
 *          sees that someone else is already asking for that day).
 *   open — nothing on the books.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php';

require_resident_login();
require_feature('eservice.court_reservation');  // System Administrator can switch this e-service off (module 2.8.4)

court_expire_stale_pending_payments($pdo); // no cron — release any lapsed provisional hold before we read availability

$stmt = $pdo->prepare(
    'SELECT firstname, lastname, verification_status
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();
$is_verified = $resident && $resident['verification_status'] === VERIFICATION_VERIFIED;

// Phase 13: court reservations are PayMongo-only, no offline fallback —
// if the fee can't actually be charged right now, don't show a booking
// form that would just fail at submit time.
$court_fee = court_reservation_fee();
$booking_available = paymongo_is_configured() && $court_fee >= (PAYMONGO_MIN_AMOUNT_CENTAVOS / 100);

$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
$message = get_message();

// ---------------------------------------------------------------------
// Which month, and is a date selected?
// ---------------------------------------------------------------------
$today = new DateTimeImmutable('today');
$currentMonth = $today->format('Y-m');
$maxMonth = $today->modify('+' . COURT_BOOKING_HORIZON_DAYS . ' days')->format('Y-m');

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

$page_title = 'Reserve the Court — Barangay Balibago Portal';
$active = 'court_reservation';
require __DIR__ . '/../portal/partials/header.php';
?>

<?= court_calendar_styles() ?>

<div class="page-header">
    <h1>Reserve the Barangay Court</h1>
    <p class="text-muted">
        Check the calendar for open dates, then submit a request and pay
        the flat reservation fee online to send it to barangay staff for
        review.
    </p>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
<?php endif; ?>

<?php if (!$is_verified): ?>
    <?php $notice_service = 'Court reservations'; $notice_verb = 'book'; require __DIR__ . '/../partials/verification-notice.php'; ?>
<?php elseif (!$booking_available): ?>
    <div class="alert alert-error">
        Court reservations are temporarily unavailable — online payment
        isn't set up right now. Please check back later or visit the
        barangay hall.
    </div>
<?php else: ?>

    <div class="toolbar" style="justify-content:space-between;">
        <p class="text-muted" style="margin:0;">
            Flat fee: <strong>₱<?= esc(number_format($court_fee, 2)) ?></strong> via PayMongo
        </p>
        <div class="toolbar-actions">
            <a href="my-reservations.php" class="btn btn-secondary">My Reservations</a>
        </div>
    </div>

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
                        <a class="btn btn-secondary" href="?ym=<?= esc($prevYm) ?>">&larr;</a>
                    <?php else: ?>
                        <span class="btn btn-secondary" style="opacity:.4;cursor:default;">&larr;</span>
                    <?php endif; ?>
                    <h2><?= esc($viewDate->format('F Y')) ?></h2>
                    <?php if ($showNext): ?>
                        <a class="btn btn-secondary" href="?ym=<?= esc($nextYm) ?>">→</a>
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
                    fn (string $d): string => '?ym=' . urlencode($ym) . '&date=' . urlencode($d)
                ) ?>

                <?= court_calendar_legend() ?>
            </div>
        </div>

        <div class="booking-sidebar">
            <div class="booking-panel">
                <?php if ($selectedDate === ''): ?>
                    <div class="booking-empty-state">
                        <div style="font-size:32px; margin-bottom:var(--spacing-16);">📅</div>
                        <h3>Select a date</h3>
                        <p class="text-muted">
                            Pick an open or pending date from the calendar to start your booking request.
                        </p>
                        <div style="margin-top:var(--spacing-16); padding-top:var(--spacing-16); border-top:1px solid var(--color-border);">
                            <h4 style="font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:var(--spacing-8);">How it works</h4>
                            <ol style="margin:0; padding-left:var(--spacing-16); color:var(--color-text-light); font-size:var(--font-size-small); line-height:1.6;">
                                <li>Pick a date with no conflicts</li>
                                <li>Choose your time slot</li>
                                <li>Pay online via PayMongo</li>
                            </ol>
                        </div>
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
                        <div class="booking-step-indicator">
                            <div class="step active">
                                <div class="step-number">1</div>
                                <div class="step-label">Date</div>
                            </div>
                            <div class="step-divider"></div>
                            <div class="step active">
                                <div class="step-number">2</div>
                                <div class="step-label">Time</div>
                            </div>
                            <div class="step-divider"></div>
                            <div class="step">
                                <div class="step-number">3</div>
                                <div class="step-label">Payment</div>
                            </div>
                        </div>

                        <h3>Book for <?= esc($selDT->format('M j, Y')) ?></h3>

                        <?php if (!empty($selInfo['approved'])): ?>
                            <div class="alert alert-error">
                                <strong>Note:</strong> This date has approved bookings:
                                <ul style="margin:6px 0 0;">
                                    <?php foreach ($selInfo['approved'] as $ap): ?>
                                        <li><?= esc($ap['start']) ?> &ndash; <?= esc($ap['end']) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                You can request a different time; staff will verify no conflict.
                            </div>
                        <?php elseif (($selInfo['pending_count'] ?? 0) > 0): ?>
                            <div class="alert alert-error" style="background:var(--alert-info-bg); border-color:var(--alert-info-text); color:var(--alert-info-text);">
                                <strong><?= (int) $selInfo['pending_count'] ?> pending request<?= $selInfo['pending_count'] > 1 ? 's' : '' ?></strong> for this date. You can still apply; staff will decide.
                            </div>
                        <?php endif; ?>

                        <form method="post" action="controller.php" id="booking-form">
                            <?= csrf_input() ?>
                            <input type="hidden" name="reservation_date" value="<?= esc($selectedDate) ?>">

                            <div class="form-group">
                                <label for="time_start">Start time *</label>
                                <input type="time" id="time_start" name="time_start" class="form-input" required
                                       min="<?= esc(court_hour_open()) ?>" max="<?= esc(court_hour_close()) ?>"
                                       value="<?= esc($old['time_start'] ?? '') ?>">
                                <div class="form-help">Court hours: <?= esc(date('g:i A', strtotime(court_hour_open()))) ?> – <?= esc(date('g:i A', strtotime(court_hour_close()))) ?></div>
                            </div>

                            <div class="form-group">
                                <label for="time_end">End time *</label>
                                <input type="time" id="time_end" name="time_end" class="form-input" required
                                       min="<?= esc(court_hour_open()) ?>" max="<?= esc(court_hour_close()) ?>"
                                       value="<?= esc($old['time_end'] ?? '') ?>">
                            </div>

                            <div class="form-group">
                                <label for="purpose">Purpose *</label>
                                <textarea id="purpose" name="purpose" class="form-input" rows="3" required
                                          placeholder="e.g. Basketball league, birthday celebration, community meeting"><?= esc($old['purpose'] ?? '') ?></textarea>
                            </div>

                            <div class="form-actions" style="gap:var(--spacing-8);">
                                <button type="submit" class="btn btn-primary">Proceed to Payment</button>
                                <a href="?ym=<?= esc($ym) ?>" class="btn btn-secondary">Cancel</a>
                            </div>
                            <p class="text-muted" style="margin-top:var(--spacing-8); font-size:var(--font-size-small);">
                                Amount: <strong>₱<?= esc(number_format($court_fee, 2)) ?></strong> · You'll confirm payment on the next page.
                            </p>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
