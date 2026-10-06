<?php
/**
 * =====================================================================
 * COURT RESERVATIONS CONTROLLER  modules/admin/court-reservations/controller.php
 * =====================================================================
 * Every write for the staff side of Court Reservation. POST-only,
 * CSRF-checked, role-guarded, dispatched by ?action= like every other
 * controller in this codebase:
 *   approve   confirm a Pending request (with a fresh, transaction-safe
 *              overlap re-check  see handle_approve())
 *   reject    decline it, with a reason the resident will see
 *   block     close a date for a barangay event/holiday
 *   unblock   reopen a previously blocked date
 *
 * Phase 13 (mandatory payment): both handle_approve() and handle_reject()
 * still gate on status = COURT_STATUS_PENDING ('Pending') unchanged  no
 * logic change was needed here, only what that status MEANS shifted. It
 * used to mean "just submitted"; now a row only reaches 'Pending' once
 * PayMongo has confirmed payment (see modules/webhooks/paymongo-webhook.php
 * and includes/court-reservations.php's court_expire_stale_pending_payments()).
 * An unpaid attempt sits in 'Pending Payment' and never reaches this queue.
 *
 * Access: gated per action by require_permission('court_reservations.*');
 * by default Barangay Chairman + Barangay Secretary (the System
 * Administrator is IT-only and has no access to this module).
 *
 * -----------------------------------------------------------------
 * NOTIFICATION (MODULE_SPEC.md 1.1.4: "Resident is notified by SMS and
 * an in-app notification"): every approve/reject calls
 * notify_resident_of_reservation(), which (Phase 9A) fires an SMS via
 * send_sms_notification() in includes/sms-helper.php  a stub that logs
 * to `sms_log` until a real gateway is wired in. The in-app half is the
 * resident's My Reservations page, which already reflects the new
 * status + rejection reason.
 * -----------------------------------------------------------------
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';
require_once __DIR__ . '/../../../includes/sms-helper.php';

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

// approve / reject are interim: the 2026-10 revision removes staff approval
// (Phase 2 confirms on payment, Phase 3 replaces these with cancel /
// reschedule / mark refunded  docs/COURT_REVISION_PLAN.md). Until then a
// legacy 'Pending' row approves straight to 'Confirmed'.
switch ($action) {
    case 'approve':
        require_permission('court_reservations.manage');
        handle_approve();
        break;
    case 'reject':
        require_permission('court_reservations.manage');
        handle_reject();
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

/**
 * Notify the resident that their reservation was approved / rejected.
 * SMS goes out via send_sms_notification() (Phase 9A stub → sms_log);
 * the in-app side is My Reservations, which already shows the status.
 *
 * @param array  $reservation  court_reservations row + rr.contact_no,
 *               needs reservation_date/time_start/time_end/contact_no
 * @param string $outcome      'Approved' | 'Rejected'
 * @param string $reason       rejection reason, or '' for an approval
 */
function notify_resident_of_reservation(array $reservation, string $outcome, string $reason = ''): void
{
    $when = date('M j, Y', strtotime($reservation['reservation_date']))
        . ' (' . date('g:i A', strtotime($reservation['time_start']))
        . '–' . date('g:i A', strtotime($reservation['time_end'])) . ')';

    if ($outcome === 'Approved') {
        $msg = "Your court reservation for $when has been approved.";
    } else {
        $msg = "Your court reservation for $when was not approved."
            . ($reason !== '' ? ' Reason: ' . $reason : '');
    }

    global $pdo;

    // Phase 18: flip the in-app "unseen" flag regardless of the SMS
    // preference below  cleared again the next time the resident opens
    // the Court Reservation page's My Reservations section.
    $pdo->prepare('UPDATE court_reservations SET resident_seen = 0 WHERE id = ?')
        ->execute([(int) $reservation['id']]);

    // Phase 17: skip if this resident opted out (every reservation has
    // a resident_id  no walk-in equivalent for court bookings).
    if (!empty($reservation['resident_id']) && !resident_wants_sms($pdo, (int) $reservation['resident_id'], 'court_reservation')) {
        return;
    }

    send_sms_notification($reservation['contact_no'] ?? null, $msg);
}

function handle_approve(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        redirect('index.php', 'Invalid request.', 'error');
    }
    $staff_id = (int) $_SESSION['user_id'];

    // Read the request first (outside the tx) just to have its details
    // for messaging; the authoritative check happens under lock below.
    $stmt = $pdo->prepare(
        "SELECT cr.*, rr.firstname, rr.lastname, rr.contact_no
         FROM court_reservations cr JOIN resident_records rr ON cr.resident_id = rr.id
         WHERE cr.id = ?"
    );
    $stmt->execute([$id]);
    $res = $stmt->fetch();

    if (!$res) {
        redirect('index.php', 'Reservation not found.', 'error');
    }
    if ($res['status'] !== COURT_STATUS_PENDING) {
        redirect('index.php', 'That request was already decided.', 'error');
    }

    $date = $res['reservation_date'];
    $startDT = $res['time_start'];
    $endDT = $res['time_end'];
    $requester = trim($res['firstname'] . ' ' . $res['lastname']);

    // -----------------------------------------------------------------
    // TRANSACTION-SAFE OVERLAP RE-CHECK (the part that needs real care).
    //
    // Two staff members could approve two *different* Pending requests
    // whose times overlap, on the same day, at the same moment  a plain
    // "SELECT for overlap, then UPDATE" lets both through and you end up
    // with two overlapping Approved reservations.
    //
    // Fix: at the top of the transaction, SELECT ... FOR UPDATE every
    // row for that date. That takes an exclusive row lock on all of
    // them. A second staff member approving another request for the
    // same date now BLOCKS on those locks until this transaction
    // commits, then re-reads and sees this approval  so their overlap
    // check correctly finds the conflict. Reservations on other dates
    // are untouched and stay fully parallel.
    //
    // (The identical-slot case can't even arise here: court_reservations
    // .slot_lock's UNIQUE index already made it impossible for a second
    // non-Rejected row to share this exact date+start+end, so the only
    // thing left to check is a partial time-range overlap.)
    // -----------------------------------------------------------------
    try {
        $pdo->beginTransaction();

        $lock = $pdo->prepare(
            "SELECT id, status, time_start, time_end
             FROM court_reservations
             WHERE reservation_date = ?
             FOR UPDATE"
        );
        $lock->execute([$date]);
        $dateRows = $lock->fetchAll();

        // Re-confirm the target is still Pending (it's in the locked set).
        $target = null;
        foreach ($dateRows as $row) {
            if ((int) $row['id'] === $id) {
                $target = $row;
                break;
            }
        }
        if ($target === null || $target['status'] !== COURT_STATUS_PENDING) {
            $pdo->rollBack();
            redirect('index.php', 'That request was already decided.', 'error');
        }

        // Date got blocked since the resident asked?
        $blockedReason = court_blocked_reason($pdo, $date);
        if ($blockedReason !== null) {
            $pdo->rollBack();
            redirect(
                'index.php',
                'That date is now blocked' . ($blockedReason !== '' ? ' (' . $blockedReason . ')' : '')
                    . '. Reject this request or remove the block first.',
                'error'
            );
        }

        // Overlap against an already-Confirmed reservation on this date?
        foreach ($dateRows as $row) {
            if ($row['status'] !== COURT_STATUS_CONFIRMED) {
                continue;
            }
            if ($startDT < $row['time_end'] && $endDT > $row['time_start']) {
                $pdo->rollBack();
                $clashFrom = date('g:i A', strtotime($row['time_start']));
                $clashTo = date('g:i A', strtotime($row['time_end']));
                redirect(
                    'index.php',
                    "Can't approve {$requester}'s request  the court is already booked from "
                        . "{$clashFrom} to {$clashTo} that day. Reject it instead.",
                    'error'
                );
            }
        }

        $upd = $pdo->prepare(
            "UPDATE court_reservations SET status = 'Confirmed', confirmed_at = NOW() WHERE id = ? AND status = 'Pending'"
        );
        $upd->execute([$id]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            redirect('index.php', 'That request was already decided by someone else.', 'error');
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Court reservation approve failed: ' . $e->getMessage());
        redirect('index.php', 'Something went wrong approving that request. Please try again.', 'error');
    }

    log_activity(
        $staff_id,
        "Approved court reservation #$id (resident #{$res['resident_id']}), $date "
            . date('g:i A', strtotime($startDT)) . '–' . date('g:i A', strtotime($endDT))
    );
    notify_resident_of_reservation($res, 'Approved');

    redirect('index.php', "Reservation approved for $requester on " . date('M j, Y', strtotime($date)) . '.', 'success');
}

function handle_reject(): void
{
    global $pdo;

    $id = (int) ($_POST['id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    if ($id <= 0) {
        redirect('index.php', 'Invalid request.', 'error');
    }
    if ($reason === '') {
        redirect('index.php', 'Please give a reason when rejecting a reservation  the resident sees it.', 'error');
    }
    $staff_id = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare(
        "SELECT cr.*, rr.firstname, rr.lastname, rr.contact_no
         FROM court_reservations cr JOIN resident_records rr ON cr.resident_id = rr.id
         WHERE cr.id = ?"
    );
    $stmt->execute([$id]);
    $res = $stmt->fetch();

    if (!$res) {
        redirect('index.php', 'Reservation not found.', 'error');
    }
    if ($res['status'] !== COURT_STATUS_PENDING) {
        redirect('index.php', 'That request was already decided.', 'error');
    }

    // Single-statement update, guarded by status='Pending'  no
    // transaction needed. Rejecting can't create a conflict (it only
    // frees the slot; slot_lock goes NULL for a Rejected row).
    $upd = $pdo->prepare(
        "UPDATE court_reservations SET status = 'Rejected', rejection_reason = ? WHERE id = ? AND status = 'Pending'"
    );
    $upd->execute([$reason, $id]);
    if ($upd->rowCount() === 0) {
        redirect('index.php', 'That request was already decided by someone else.', 'error');
    }

    $requester = trim($res['firstname'] . ' ' . $res['lastname']);
    log_activity($staff_id, "Rejected court reservation #$id (resident #{$res['resident_id']})  reason: $reason");
    notify_resident_of_reservation($res, 'Rejected', $reason);

    redirect('index.php', "Reservation rejected for $requester.", 'success');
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

    // Heads-up if there are already reservations on that day.
    $existing = $pdo->prepare(
        "SELECT COUNT(*) FROM court_reservations WHERE reservation_date = ? AND status IN ('Pending', 'Confirmed')"
    );
    $existing->execute([$date]);
    $count = (int) $existing->fetchColumn();

    log_activity($staff_id, "Blocked court date $date" . ($reason !== '' ? "  $reason" : ''));

    $msg = 'Date blocked. Residents can no longer request the court on ' . $dateObj->format('M j, Y') . '.';
    if ($count > 0) {
        $msg .= " Note: $count existing reservation(s) for that day are still on the books  review them in the queue.";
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
