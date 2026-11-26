<?php
/**
 * Validates a booking and inserts it as 'Pending Payment', then starts a PayMongo checkout (payment is
 * mandatory). POST-only, CSRF-checked, resident-gated, verification re-checked. Unlike the
 * document-request controller there is NO offline fallback (it would reopen free spam bookings): if
 * create_payment_link() fails, the just-inserted row is DELETED and the resident retries.
 * Double-booking prevention (there is no staff approval any more; docs/plans/COURT_REVISION_PLAN.md
 * section 6):
 * 1. court_date_lock() takes a per-date named lock (GET_LOCK), so bookings for one day run in turn.
 *    The webhook's confirm and the staff reschedule take the same lock.
 * 2. court_slot_conflict() refuses the slot if the date is blocked or the time overlaps a Confirmed
 *    booking OR an unexpired unpaid Pending Payment hold. Counting unpaid holds stops two residents both
 *    paying for overlapping times.
 * 3. The INSERT (Pending Payment, which holds the slot) happens before the lock is released.
 * court_reservations.slot_lock's UNIQUE index stays as a database-level backstop; a duplicate-key
 * error (SQLSTATE 23000) becomes the "just booked" message.
 * Audit: the booking and the resident's acceptance of the reservation policy (policy_accepted_at) are
 * logged with log_resident_activity(); confirmation is logged by the webhook.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';
require_once __DIR__ . '/../../../includes/paymongo-helper.php';

require_resident_login();
require_feature('eservice.court_reservation');  // System Administrator can switch this e-service off (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/resident/court-reservation/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$resident_id = (int) $_SESSION['user_id'];

$vs = $pdo->prepare('SELECT verification_status FROM resident_records WHERE id = ? AND archive IS NULL');
$vs->execute([$resident_id]);
$resident = $vs->fetch();
if (!$resident || $resident['verification_status'] !== VERIFICATION_VERIFIED) {
    redirect(
        BASE_URL . '/modules/resident/court-reservation/index.php',
        'Your account is not currently verified, so this reservation could not be submitted.',
        'error'
    );
}

// Phase 13: no offline fallback exists, so if online payment genuinely
// can't be processed right now, refuse the whole booking up front rather
// than letting a resident fill out the form only to fail at the end 
// index.php shows the same check as an "unavailable" notice instead of
// the booking form.
$court_fee = court_reservation_fee_centavos();
if (!paymongo_is_configured() || $court_fee < PAYMONGO_MIN_AMOUNT_CENTAVOS) {
    redirect(
        BASE_URL . '/modules/resident/court-reservation/index.php',
        'Court reservations are temporarily unavailable. Online payment isn\'t set up right now.',
        'error'
    );
}

// Free any slot whose payment window lapsed before this resident even
// started their own attempt, so retrying an abandoned slot isn't blocked
// by a zombie row.
court_expire_stale_pending_payments($pdo);

// ---------------------------------------------------------------------
// Validate
// ---------------------------------------------------------------------
$errors = [];

$date = trim($_POST['reservation_date'] ?? '');
$time_start = trim($_POST['time_start'] ?? '');
$time_end = trim($_POST['time_end'] ?? '');
$purpose = trim($_POST['purpose'] ?? '');
$accepted_policy = (($_POST['accept_policy'] ?? '') === '1');

$today = new DateTimeImmutable('today');
$now = new DateTimeImmutable('now');
$maxDate = $today->modify('+' . court_booking_horizon_days() . ' days');

$dateObj = null;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $errors[] = 'Please choose a date from the calendar.';
} else {
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        $errors[] = 'Please choose a valid date from the calendar.';
        $dateObj = null;
    } else {
        $dateObj = $dateObj->setTime(0, 0);
        if ($dateObj < $today) {
            $errors[] = 'Please choose today or a later date.';
        } elseif ($dateObj > $maxDate) {
            $errors[] = 'That date is too far ahead to book yet. Please choose an earlier date.';
        }
    }
}

$timeRe = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';
if (!preg_match($timeRe, $time_start)) {
    $errors[] = 'Please choose a start time.';
}
if (!preg_match($timeRe, $time_end)) {
    $errors[] = 'Please choose an end time.';
}

if (preg_match($timeRe, $time_start) && preg_match($timeRe, $time_end)) {
    if ($time_start >= $time_end) {
        $errors[] = 'Please choose an end time that is after the start time.';
    }
    if ($time_start < court_hour_open() || $time_end > court_hour_close()) {
        $errors[] = 'Please choose a time within court hours ('
            . date('g:i A', strtotime(court_hour_open())) . ' – '
            . date('g:i A', strtotime(court_hour_close())) . ').';
    }
}

if ($purpose === '') {
    $errors[] = 'Please tell us what the reservation is for.';
}

if (!$accepted_policy) {
    $errors[] = 'Please read and agree to the reservation policy to continue.';
} else {
    // Lets the booking page show the short reminder instead of the full policy again; policy_accepted_at is still stored per reservation.
    $_SESSION['court_policy_seen'] = court_policy_hash();
}

// Build the DATETIME values only once everything above checks out.
$startDT = $endDT = null;
if (empty($errors) && $dateObj !== null) {
    $startDT = $date . ' ' . $time_start . ':00';
    $endDT = $date . ' ' . $time_end . ':00';
    if (new DateTimeImmutable($startDT) <= $now) {
        $errors[] = 'Please select a date and time that has not yet passed.';
    }
}

if (!empty($errors)) {
    flash_form_errors($errors, $_POST);
    redirect(BASE_URL . '/modules/resident/court-reservation/index.php?date=' . urlencode($date));
}

// ---------------------------------------------------------------------
// Conflict prevention + insert (see the header comment for the model)
// ---------------------------------------------------------------------
$conflictMsg = null;
$new_id = null;
$ref_code = null;
if (!court_date_lock($pdo, $date)) {
    flash_form_errors(['The booking system is busy right now. Please try again in a moment.'], $_POST);
    redirect(BASE_URL . '/modules/resident/court-reservation/index.php?date=' . urlencode($date));
}
try {
    // Blocked date, or overlaps a Confirmed booking / a live unpaid hold?
    $conflictMsg = court_slot_conflict($pdo, $date, $startDT, $endDT);

    if ($conflictMsg === null) {
        // Insert as Pending Payment, holds the slot until PayMongo
        // confirms payment (then the webhook makes it Confirmed) or the
        // payment window lapses. If the IDENTICAL slot is somehow active,
        // the UNIQUE index on slot_lock throws SQLSTATE 23000.
        $ref_code = generate_court_ref_code($pdo);
        $ins = $pdo->prepare(
            "INSERT INTO court_reservations
                (resident_id, purpose, reservation_date, time_start, time_end, status, ref_code,
                 payment_expires_at, policy_accepted_at, fee_charged, date_created)
             VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW(), ?, NOW())"
        );
        $ins->execute([
            $resident_id, $purpose, $date, $startDT, $endDT,
            COURT_STATUS_PENDING_PAYMENT, $ref_code, court_payment_window_minutes(), money_string($court_fee),
        ]);
        $new_id = (int) $pdo->lastInsertId();
    }
} catch (PDOException $e) {
    // 23000 = integrity constraint violation. On this INSERT the only
    // one possible is the slot_lock unique key (ref_code collisions are
    // already ruled out by generate_court_ref_code()'s own pre-check).
    if ($e->getCode() === '23000') {
        $conflictMsg = 'Someone else just booked this exact date and time. Please pick another slot.';
    } else {
        error_log('Court reservation insert failed: ' . $e->getMessage());
        $conflictMsg = 'Something went wrong while submitting your reservation. Please try again.';
    }
} finally {
    court_date_unlock($pdo, $date);
}
if ($new_id === null) {
    flash_form_errors([$conflictMsg], $_POST);
    redirect(BASE_URL . '/modules/resident/court-reservation/index.php?date=' . urlencode($date));
}

log_resident_activity($resident_id, "Booked court reservation #{$new_id}, accepted the reservation policy");

// ---------------------------------------------------------------------
// Start the PayMongo checkout. No offline fallback exists for court
// reservations (see the file header), a failure here means the whole
// booking attempt is abandoned, not silently left unpaid.
// ---------------------------------------------------------------------
$back_url = APP_BASE_URL . '/modules/resident/court-reservation/index.php?tab=reservations';
$link = create_checkout_session(
    $court_fee,
    'Court Reservation fee - ' . BARANGAY_NAME . ' (Ref ' . $ref_code . ')',
    $ref_code,
    $back_url,
    $back_url
);

if (!empty($link['ok'])) {
    $upd = $pdo->prepare(
        'UPDATE court_reservations SET paymongo_link_id = ?, paymongo_checkout_url = ? WHERE id = ?'
    );
    $upd->execute([$link['session_id'], $link['checkout_url'], $new_id]);

    redirect($link['checkout_url']);
}

// Payment couldn't be started, remove the provisional hold rather than
// leaving an unpaid row sitting on a slot nobody else can book. Best
// effort: if the DELETE itself fails, the row still self-expires via
// court_expire_stale_pending_payments() within court_payment_window_minutes().
try {
    $pdo->prepare('DELETE FROM court_reservations WHERE id = ? AND status = ?')
        ->execute([$new_id, COURT_STATUS_PENDING_PAYMENT]);
} catch (PDOException $e) {
    error_log("Court reservation #{$new_id}: failed to clean up after a payment-link error: " . $e->getMessage());
}

error_log("Court reservation #{$new_id} (ref {$ref_code}): PayMongo checkout creation failed  " . ($link['error'] ?? 'unknown error') . '. Booking abandoned.');

redirect(
    BASE_URL . '/modules/resident/court-reservation/index.php',
    "We couldn't start the payment for your reservation. Please try again in a moment. If this keeps happening, contact the barangay hall.",
    'error'
);
