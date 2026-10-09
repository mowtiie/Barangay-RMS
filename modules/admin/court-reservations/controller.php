<?php
/**
 * =====================================================================
 * COURT RESERVATIONS CONTROLLER  modules/admin/court-reservations/controller.php
 * =====================================================================
 * Every write for the staff side of Court Reservation. POST-only,
 * CSRF-checked, permission-guarded, dispatched by ?action= like every
 * other controller in this codebase:
 *   reschedule     move a Confirmed reservation to a new date/time
 *   cancel         cancel a Confirmed reservation (barangay-initiated)
 *   mark_refunded  record that a refund owed was paid back
 *   block / unblock / bulk_unblock  close or reopen dates
 *
 * 2026-10 REVISION (docs/plans/COURT_REVISION_PLAN.md): there is no approve /
 * reject any more  payment confirms a reservation (the webhook). Staff
 * act only when the court can't be used: after talking with the resident
 * they reschedule or cancel here. Refunds happen outside the system; a
 * cancelled paid reservation is marked refund_status 'Due' and staff mark
 * it 'Refunded' once paid back.
 *
 * Reschedule uses the same per-date lock + conflict check as booking and
 * the webhook (court_date_lock() / court_slot_conflict()), so it can't
 * double-book. It may go beyond the resident booking window but must stay
 * within court hours (plan C5). A reschedule the RESIDENT asked for is
 * checked against the reservation policy (court_reschedule_policy_issues());
 * outside it, staff must tick "exception for a valid reason" (recorded).
 *
 * Access: court_reservations.manage (reschedule / cancel / refunds),
 * court_reservations.blocked_dates (dates); by default Barangay Chairman +
 * Barangay Secretary (the System Administrator is IT-only).
 *
 * Notifications: every change calls court_notify_resident() (portal bell +
 * SMS if the resident opted in). Audit lines are action + record #id only;
 * reschedule details are in court_reservation_reschedules.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/court-reservations/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'reschedule':
        require_permission('court_reservations.manage');
        handle_reschedule();
        break;
    case 'cancel':
        require_permission('court_reservations.manage');
        handle_cancel();
        break;
    case 'mark_refunded':
        require_permission('court_reservations.manage');
        handle_mark_refunded();
        break;
    case 'block':
        require_permission('court_reservations.blocked_dates');
        handle_block();
        break;
    case 'unblock':
        require_permission('court_reservations.blocked_dates');
        handle_unblock();
        break;
    case 'bulk_unblock':
        require_permission('court_reservations.blocked_dates');
        handle_bulk_unblock();
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/** The reservation + resident contact, or null. */
function load_reservation(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT cr.*, rr.firstname, rr.lastname, rr.contact_no,
                EXISTS (SELECT 1 FROM court_reservation_transactions t WHERE t.reservation_id = cr.id) AS is_paid
         FROM court_reservations cr JOIN resident_records rr ON cr.resident_id = rr.id
         WHERE cr.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Back to the reservation's page with errors and the posted values. */
function back_to_view(int $id, array $errors): void
{
    flash_form_errors($errors, $_POST);
    redirect('view.php?id=' . $id);
}

/** Has the reservation's time already ended? */
function court_reservation_is_over(array $res): bool
{
    return strtotime($res['time_end']) <= time();
}

function handle_reschedule(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    $res = $id > 0 ? load_reservation($id) : null;
    if (!$res) {
        redirect('index.php', 'Reservation not found.', 'error');
    }
    if ($res['status'] !== COURT_STATUS_CONFIRMED || court_reservation_is_over($res)) {
        redirect('view.php?id=' . $id, 'Only an upcoming confirmed reservation can be rescheduled.', 'error');
    }

    $date = trim($_POST['new_date'] ?? '');
    $start = trim($_POST['new_time_start'] ?? '');
    $end = trim($_POST['new_time_end'] ?? '');
    $requested_by = $_POST['requested_by'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $exception = ($_POST['is_exception'] ?? '') === '1';

    $errors = [];
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$dateObj || $dateObj->format('Y-m-d') !== $date) {
        $errors[] = 'Choose a valid new date.';
    }
    $timeRe = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';
    if (!preg_match($timeRe, $start) || !preg_match($timeRe, $end)) {
        $errors[] = 'Enter a valid start and end time.';
    } else {
        if ($start >= $end) {
            $errors[] = 'The end time must be later than the start time.';
        }
        // May go beyond the booking window, but never outside court hours (plan C5).
        if ($start < court_hour_open() || $end > court_hour_close()) {
            $errors[] = 'The new time must be within court hours ('
                . date('g:i A', strtotime(court_hour_open())) . ' – '
                . date('g:i A', strtotime(court_hour_close())) . ').';
        }
    }
    if (!in_array($requested_by, ['Barangay', 'Resident'], true)) {
        $errors[] = 'Say who asked for the reschedule.';
    }
    if ($reason === '') {
        $errors[] = 'Give a reason for the reschedule.';
    }

    $startDT = $date . ' ' . $start . ':00';
    $endDT = $date . ' ' . $end . ':00';
    if (!$errors) {
        if (strtotime($startDT) <= time()) {
            $errors[] = 'The new time must be in the future.';
        }
        if ($startDT === $res['time_start'] && $endDT === $res['time_end']) {
            $errors[] = 'That is the same date and time it already has.';
        }
    }
    if (!$errors && $requested_by === 'Resident' && !$exception) {
        $issues = court_reschedule_policy_issues($pdo, $res);
        if ($issues) {
            $errors = array_merge($issues, [
                'Tick "Exception for a valid reason" to go ahead anyway, and say why in the reason.',
            ]);
        }
    }
    if ($errors) {
        back_to_view($id, $errors);
    }

    // Lock both dates, always in the same order, so two reschedules
    // crossing the same pair of days can't deadlock.
    $old_date = $res['reservation_date'];
    $dates = array_unique([$old_date, $date]);
    sort($dates);
    $locked = [];
    foreach ($dates as $d) {
        if (!court_date_lock($pdo, $d)) {
            foreach ($locked as $l) {
                court_date_unlock($pdo, $l);
            }
            back_to_view($id, ['The booking system is busy right now. Please try again in a moment.']);
        }
        $locked[] = $d;
    }

    $error = null;
    try {
        $pdo->beginTransaction();

        $cur = $pdo->prepare('SELECT status, time_start, time_end FROM court_reservations WHERE id = ? FOR UPDATE');
        $cur->execute([$id]);
        $cur = $cur->fetch();
        if (!$cur || $cur['status'] !== COURT_STATUS_CONFIRMED
            || $cur['time_start'] !== $res['time_start'] || $cur['time_end'] !== $res['time_end']) {
            $error = 'This reservation was changed by someone else. Check it and try again.';
        } else {
            $error = court_slot_conflict($pdo, $date, $startDT, $endDT, $id);
        }

        if ($error === null) {
            $pdo->prepare(
                'UPDATE court_reservations SET reservation_date = ?, time_start = ?, time_end = ? WHERE id = ?'
            )->execute([$date, $startDT, $endDT, $id]);

            $pdo->prepare(
                'INSERT INTO court_reservation_reschedules
                    (reservation_id, old_time_start, old_time_end, new_time_start, new_time_end,
                     requested_by, is_exception, reason, staff_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $id, $res['time_start'], $res['time_end'], $startDT, $endDT,
                $requested_by, ($requested_by === 'Resident' && $exception) ? 1 : 0, $reason,
                (int) $_SESSION['user_id'],
            ]);

            log_activity((int) $_SESSION['user_id'], "Rescheduled court reservation #{$id}", $pdo);
            $pdo->commit();
        } else {
            $pdo->rollBack();
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Court reservation reschedule failed: ' . $e->getMessage());
        $error = $e->getCode() === '23000'
            ? 'That exact time is already taken. Pick another.'
            : 'Something went wrong. Please try again.';
    } finally {
        foreach ($locked as $l) {
            court_date_unlock($pdo, $l);
        }
    }

    if ($error !== null) {
        back_to_view($id, [$error]);
    }

    $old_when = court_when($res);
    $new_when = court_when(['reservation_date' => $date, 'time_start' => $startDT, 'time_end' => $endDT]);
    court_notify_resident($pdo, $res,
        "Your court reservation {$res['ref_code']} was moved from {$old_when} to {$new_when}.");

    redirect('view.php?id=' . $id, "Reservation moved to {$new_when}. The resident has been notified.", 'success');
}

function handle_cancel(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    $reason = trim($_POST['cancel_reason'] ?? '');
    $res = $id > 0 ? load_reservation($id) : null;
    if (!$res) {
        redirect('index.php', 'Reservation not found.', 'error');
    }
    if ($res['status'] !== COURT_STATUS_CONFIRMED || court_reservation_is_over($res)) {
        redirect('view.php?id=' . $id, 'Only an upcoming confirmed reservation can be cancelled.', 'error');
    }
    if ($reason === '') {
        back_to_view($id, ['Give a reason for the cancellation. The resident will see it.']);
    }

    $refund = $res['is_paid'] ? COURT_REFUND_DUE : null;
    $upd = $pdo->prepare(
        'UPDATE court_reservations
            SET status = ?, cancel_reason = ?, cancelled_by = ?, cancelled_at = NOW(), refund_status = ?
          WHERE id = ? AND status = ?'
    );
    $upd->execute([COURT_STATUS_CANCELLED, $reason, (int) $_SESSION['user_id'], $refund, $id, COURT_STATUS_CONFIRMED]);
    if ($upd->rowCount() === 0) {
        redirect('view.php?id=' . $id, 'This reservation was changed by someone else.', 'error');
    }

    log_activity((int) $_SESSION['user_id'], "Cancelled court reservation #{$id}");
    court_notify_resident($pdo, $res,
        'The barangay cancelled your court reservation ' . $res['ref_code'] . ' for ' . court_when($res) . '. Reason: ' . $reason
        . ($refund !== null ? ' The barangay will contact you about your refund.' : ''));

    redirect('view.php?id=' . $id,
        'Reservation cancelled.' . ($refund !== null ? ' A refund is now due; mark it refunded once it has been paid back.' : ''),
        'success');
}

function handle_mark_refunded(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    $note = trim($_POST['refund_note'] ?? '');
    $date = trim($_POST['refunded_on'] ?? '');
    $res = $id > 0 ? load_reservation($id) : null;
    if (!$res) {
        redirect('index.php', 'Reservation not found.', 'error');
    }
    if ($res['refund_status'] !== COURT_REFUND_DUE) {
        redirect('view.php?id=' . $id, 'No refund is due on this reservation.', 'error');
    }

    $errors = [];
    if ($note === '') {
        $errors[] = 'Say how the refund was paid back (e.g. cash at the barangay hall, GCash reference).';
    } elseif (mb_strlen($note) > 255) {
        $errors[] = 'Keep the refund note under 255 characters.';
    }
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        $errors[] = 'Enter the date the refund was paid.';
    } elseif ($date > date('Y-m-d')) {
        $errors[] = 'The refund date can\'t be in the future.';
    }
    if ($errors) {
        back_to_view($id, $errors);
    }

    $upd = $pdo->prepare(
        'UPDATE court_reservations
            SET refund_status = ?, refunded_at = ?, refunded_by = ?, refund_note = ?
          WHERE id = ? AND refund_status = ?'
    );
    $upd->execute([COURT_REFUND_REFUNDED, $date . ' ' . date('H:i:s'), (int) $_SESSION['user_id'], $note, $id, COURT_REFUND_DUE]);
    if ($upd->rowCount() === 0) {
        redirect('view.php?id=' . $id, 'This refund was already recorded by someone else.', 'error');
    }

    log_activity((int) $_SESSION['user_id'], "Recorded refund for court reservation #{$id}");
    court_notify_resident($pdo, $res,
        'The barangay has recorded the refund for your court reservation ' . $res['ref_code'] . '.');

    redirect('view.php?id=' . $id, 'Refund recorded.', 'success');
}

function handle_block(): void
{
    global $pdo;

    $date = trim($_POST['blocked_date'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    $staff_id = (int) $_SESSION['user_id'];

    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$dateObj || $dateObj->format('Y-m-d') !== $date) {
        flash_form_errors(['That date is not valid.'], $_POST);
        redirect('blocked-dates.php');
    }
    if ($dateObj->setTime(0, 0) < new DateTimeImmutable('today')) {
        flash_form_errors(['You can only block today or a future date.'], $_POST);
        redirect('blocked-dates.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO court_blocked_dates (blocked_date, reason, added_by) VALUES (?, ?, ?)'
        );
        $stmt->execute([$date, $reason !== '' ? $reason : null, $staff_id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            flash_form_errors(['That date is already blocked.'], $_POST);
            redirect('blocked-dates.php');
        }
        error_log('Court block date failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong. Please try again.'], $_POST);
        redirect('blocked-dates.php');
    }

    // Blocking a day doesn't touch reservations already on it (plan §3.2):
    // staff contact those residents and reschedule or cancel each one.
    $existing = $pdo->prepare(
        'SELECT COUNT(*) FROM court_reservations WHERE reservation_date = ? AND status = ?'
    );
    $existing->execute([$date, COURT_STATUS_CONFIRMED]);
    $count = (int) $existing->fetchColumn();

    log_activity($staff_id, "Blocked court date $date" . ($reason !== '' ? "  $reason" : ''));

    $msg = 'Date blocked. Residents can no longer request the court on ' . $dateObj->format('M j, Y') . '.';
    if ($count > 0) {
        $msg .= " {$count} confirmed reservation" . ($count === 1 ? ' is' : 's are') . ' still on that day. '
            . 'Open them from the "Reservations that day" column below, contact the residents, and reschedule or cancel each one.';
    }
    redirect('blocked-dates.php', $msg, 'success');
}

function handle_unblock(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        redirect('blocked-dates.php', 'Invalid request.', 'error');
    }
    $staff_id = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare('SELECT blocked_date FROM court_blocked_dates WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        redirect('blocked-dates.php', 'That block was already removed.', 'error');
    }

    $del = $pdo->prepare('DELETE FROM court_blocked_dates WHERE id = ?');
    $del->execute([$id]);

    log_activity($staff_id, "Unblocked court date {$row['blocked_date']}");
    redirect('blocked-dates.php', 'Date reopened for booking.', 'success');
}

/**
 * Remove several blocked dates at once  the "Remove" button on the
 * Blocked Dates page's selection toolbar. Same hard DELETE as
 * handle_unblock() (a blocked date carries no history worth keeping),
 * one audit line per date, all-or-nothing in a transaction.
 */
function handle_bulk_unblock(): void
{
    global $pdo;

    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array) ($_POST['ids'] ?? [])),
        static fn ($n) => $n > 0
    )));
    if (!$ids) {
        redirect('blocked-dates.php', 'Nothing was selected.', 'error');
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, blocked_date FROM court_blocked_dates WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        redirect('blocked-dates.php', 'Those blocks were already removed.', 'error');
    }

    $staff_id = (int) $_SESSION['user_id'];
    try {
        $pdo->beginTransaction();

        $found = array_column($rows, 'id');
        $ph = implode(',', array_fill(0, count($found), '?'));
        $pdo->prepare("DELETE FROM court_blocked_dates WHERE id IN ($ph)")->execute($found);

        foreach ($rows as $row) {
            log_activity($staff_id, "Unblocked court date {$row['blocked_date']}");
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Bulk unblock failed: ' . $e->getMessage());
        redirect('blocked-dates.php', 'Something went wrong. Please try again.', 'error');
    }

    $n = count($rows);
    redirect('blocked-dates.php', $n . ' date' . ($n === 1 ? '' : 's') . ' reopened for booking.', 'success');
}
