<?php
/**
 * =====================================================================
 * COURT RESERVATION CONTROLLER (resident side) — modules/resident/court-reservation/controller.php
 * =====================================================================
 * Validates a booking request and inserts it as status='Pending Payment',
 * then starts a PayMongo checkout (Phase 13 — mandatory payment, see
 * docs/DATABASE_SCHEMA.sql's court_reservations comment and
 * includes/court-reservations.php's court_expire_stale_pending_payments()).
 * POST-only, CSRF-checked, resident-gated, verification re-checked.
 *
 * UNLIKE modules/resident/document-request/controller.php, there is NO
 * offline fallback here — court reservations are PayMongo-only (the
 * whole point is stopping free spam bookings; a "pay at the counter"
 * option would just reopen that hole). So if create_payment_link() fails,
 * this DELETEs the just-inserted row instead of leaving an unpaid request
 * behind, and sends the resident back to try again rather than to a
 * tracker page with nothing on it.
 *
 * =====================================================================
 * CONCURRENCY — how a double-booking is prevented, and why
 * =====================================================================
 * A plain "SELECT to check the slot is free, then INSERT" has a race:
 * two residents can both run the SELECT (each sees the slot free)
 * before either INSERTs, and both end up booked. The fix here is a
 * DATABASE-LEVEL guarantee, not PHP logic:
 *
 *   court_reservations.slot_lock is a STORED generated column —
 *   NULL when status IN ('Rejected','Expired'), otherwise
 *   CONCAT(date,'|',start,'|',end) — with a UNIQUE index
 *   (uq_court_active_slot). Status='Pending Payment' (Phase 13, this
 *   row's initial status below) DOES hold the lock — that's what stops
 *   two residents from both mid-paying for the identical slot. So the
 *   database itself refuses a second active row for the identical
 *   date+start+end, no matter how two concurrent requests interleave:
 *   whichever INSERT commits second gets a duplicate-key error (SQLSTATE
 *   23000), which we catch below and turn into the "just booked" message.
 *   InnoDB even makes the loser's INSERT *block* on the winner's
 *   uncommitted row and only fail once the winner commits — exactly the
 *   serialization we want, for free.
 *
 * That UNIQUE index only covers an EXACT slot match. A partial
 * time-range OVERLAP against an already-Approved reservation (e.g. a
 * new 10:00–11:00 request when 09:00–12:00 is already approved) can't
 * be expressed as a unique key, so that check runs as a SELECT inside
 * the same transaction. There's no race on THAT check in this phase:
 * Approved rows are only ever created by staff (Phase 8B), never here,
 * so the set this SELECT reads can't change underneath a resident
 * booking. (If 8B approves something in the same instant, the worst
 * case is a Pending row that overlaps an Approved one — not a
 * data-integrity problem, staff just reject it. 8B's own approval flow
 * is where the Approved-vs-Approved invariant gets enforced.)
 *
 * The whole check+insert is wrapped in one transaction so a mid-way
 * failure commits nothing.
 *
 * GOTCHA — no log_activity(): resident-initiated, and user_logs.user_id
 * is NOT NULL FK'd to the staff `users` table (see
 * includes/activity-logger.php and the matching note in the
 * document-request / survey resident controllers). error_log() instead;
 * the reservation gets a real audit trail when staff approve/reject it
 * in 8B.
 * =====================================================================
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
// than letting a resident fill out the form only to fail at the end —
// index.php shows the same check as an "unavailable" notice instead of
// the booking form.
$court_fee = court_reservation_fee();
if (!paymongo_is_configured() || $court_fee < (PAYMONGO_MIN_AMOUNT_CENTAVOS / 100)) {
    redirect(
        BASE_URL . '/modules/resident/court-reservation/index.php',
        'Court reservations are temporarily unavailable — online payment isn\'t set up right now.',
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

$today = new DateTimeImmutable('today');
$now = new DateTimeImmutable('now');
$maxDate = $today->modify('+' . COURT_BOOKING_HORIZON_DAYS . ' days');

$dateObj = null;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $errors[] = 'Please choose a date from the calendar.';
} else {
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        $errors[] = 'That date is not valid.';
        $dateObj = null;
    } else {
        $dateObj = $dateObj->setTime(0, 0);
        if ($dateObj < $today) {
            $errors[] = 'That date has already passed.';
        } elseif ($dateObj > $maxDate) {
            $errors[] = 'That date is too far ahead to book yet.';
        }
    }
}

$timeRe = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';
if (!preg_match($timeRe, $time_start)) {
    $errors[] = 'Start time is not valid.';
}
if (!preg_match($timeRe, $time_end)) {
    $errors[] = 'End time is not valid.';
}

if (preg_match($timeRe, $time_start) && preg_match($timeRe, $time_end)) {
    if ($time_start >= $time_end) {
        $errors[] = 'The end time must be later than the start time.';
    }
    if ($time_start < court_hour_open() || $time_end > court_hour_close()) {
        $errors[] = 'Bookings must be within court hours ('
            . date('g:i A', strtotime(court_hour_open())) . ' – '
            . date('g:i A', strtotime(court_hour_close())) . ').';
    }
}

if ($purpose === '') {
    $errors[] = 'Please state the purpose of your reservation.';
}

// Build the DATETIME values only once everything above checks out.
$startDT = $endDT = null;
if (empty($errors) && $dateObj !== null) {
    $startDT = $date . ' ' . $time_start . ':00';
    $endDT = $date . ' ' . $time_end . ':00';
    if (new DateTimeImmutable($startDT) <= $now) {
        $errors[] = 'The start time must be in the future.';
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
try {
    $pdo->beginTransaction();

    // 1. Whole day closed by the barangay?
    $blockedReason = court_blocked_reason($pdo, $date);
    if ($blockedReason !== null) {
        $conflictMsg = 'The barangay has closed the court on that date'
            . ($blockedReason !== '' ? ': ' . $blockedReason : '.')
            . ' Please pick another day.';
    }

    // 2. Overlaps an already-Approved reservation? (range overlap, not
    //    exact match — the UNIQUE index can't catch this one)
    if ($conflictMsg === null && court_overlap_exists($pdo, $date, $startDT, $endDT, COURT_STATUS_APPROVED)) {
        $conflictMsg = 'This slot was just booked — please pick another.';
    }

    if ($conflictMsg !== null) {
        $pdo->rollBack();
    } else {
        // 3. Insert as Pending Payment — still holds the slot (see the
        //    header comment), but isn't a real, staff-visible request
        //    until PayMongo confirms payment via the webhook. If another
        //    request has the IDENTICAL slot in flight (or already
        //    committed), the UNIQUE index on slot_lock makes this throw
        //    SQLSTATE 23000 — that's the concurrent double-book being
        //    stopped at the database.
        $ref_code = generate_court_ref_code($pdo);
        $ins = $pdo->prepare(
            "INSERT INTO court_reservations
                (resident_id, purpose, reservation_date, time_start, time_end, status, ref_code, payment_expires_at, date_created)
             VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())"
        );
        $ins->execute([
            $resident_id, $purpose, $date, $startDT, $endDT,
            COURT_STATUS_PENDING_PAYMENT, $ref_code, COURT_PAYMENT_WINDOW_MINUTES,
        ]);
        $new_id = (int) $pdo->lastInsertId();
        $pdo->commit();
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // 23000 = integrity constraint violation. On this INSERT the only
    // one possible is the slot_lock unique key (ref_code collisions are
    // already ruled out by generate_court_ref_code()'s own pre-check) →
    // the exact slot was taken by a concurrent/earlier request.
    if ($e->getCode() === '23000') {
        $conflictMsg = 'Someone else just requested this exact date and time — please pick another slot.';
    } else {
        error_log('Court reservation insert failed: ' . $e->getMessage());
        $conflictMsg = 'Something went wrong while submitting your request. Please try again.';
    }
}

if ($new_id === null) {
    flash_form_errors([$conflictMsg], $_POST);
    redirect(BASE_URL . '/modules/resident/court-reservation/index.php?date=' . urlencode($date));
}

error_log(sprintf(
    'Court reservation: resident_records.id=%d requested #%d (ref %s) for %s %s-%s — awaiting payment',
    $resident_id, $new_id, $ref_code, $date, $time_start, $time_end
));

// ---------------------------------------------------------------------
// Start the PayMongo checkout. No offline fallback exists for court
// reservations (see the file header) — a failure here means the whole
// booking attempt is abandoned, not silently left unpaid.
// ---------------------------------------------------------------------
$link = create_payment_link(
    $court_fee,
    'Court Reservation fee — Barangay Balibago (Ref ' . $ref_code . ')',
    $ref_code
);

if (!empty($link['ok'])) {
    $upd = $pdo->prepare(
        'UPDATE court_reservations SET paymongo_link_id = ?, paymongo_checkout_url = ? WHERE id = ?'
    );
    $upd->execute([$link['link_id'], $link['checkout_url'], $new_id]);

    redirect(
        BASE_URL . '/modules/resident/court-reservation/index.php#my-reservations',
        "Reservation request created (reference {$ref_code}). Complete the payment below to submit it for staff review.",
        'success'
    );
}

// Payment couldn't be started — remove the provisional hold rather than
// leaving an unpaid row sitting on a slot nobody else can book. Best
// effort: if the DELETE itself fails, the row still self-expires via
// court_expire_stale_pending_payments() within COURT_PAYMENT_WINDOW_MINUTES.
try {
    $pdo->prepare('DELETE FROM court_reservations WHERE id = ? AND status = ?')
        ->execute([$new_id, COURT_STATUS_PENDING_PAYMENT]);
} catch (PDOException $e) {
    error_log("Court reservation #{$new_id}: failed to clean up after a payment-link error: " . $e->getMessage());
}

error_log("Court reservation #{$new_id} (ref {$ref_code}): PayMongo link creation failed — " . ($link['error'] ?? 'unknown error') . '. Booking abandoned.');

redirect(
    BASE_URL . '/modules/resident/court-reservation/index.php',
    "We couldn't start the payment for your reservation — please try again in a moment. If this keeps happening, contact the barangay hall.",
    'error'
);
