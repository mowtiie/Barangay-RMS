<?php
/**
 * Shared logic for Court Reservation (MODULE_SPEC 1.1.4), used by the resident booking pages and the
 * staff pages.
 * Status values: 'Pending Payment' | 'Confirmed' | 'Cancelled' | 'Expired', plus legacy 'Pending' /
 * 'Rejected' (COURT_STATUS_* in includes/constants.php; docs/plans/COURT_REVISION_PLAN.md).
 * Not auto-loaded by init.php.
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/sms-helper.php';

/**
 * Bookable window, local time, editable by the Chairman/Secretary
 * through 2.8.5 Barangay Settings (docs/MODULE_SPEC.md) instead of the
 * hardcoded COURT_HOUR_OPEN/COURT_HOUR_CLOSE constants this replaced.
 * Enforced server-side in the booking controller and surfaced as the
 * <input type="time"> min/max hints.
 */
function court_hour_open(): string
{
    return barangay_setting('court_hour_open');
}

function court_hour_close(): string
{
    return barangay_setting('court_hour_close');
}

/** How far ahead a resident may book (days from today). Barangay Settings. */
function court_booking_horizon_days(): int
{
    return (int) barangay_setting('court_booking_horizon_days');
}

/**
 * How long a Pending-Payment reservation holds its slot before it
 * auto-expires and releases it (Phase 13). A PayMongo checkout is not
 * closed when the hold lapses (a late payment is handled in modules/webhooks/paymongo-webhook.php), so
 * this is enforced entirely by court_expire_stale_pending_payments()'s
 * lazy sweep. Set in Barangay Settings (2026-10). A booking keeps the
 * window it was created with (payment_expires_at is stored), so a change
 * only affects new bookings.
 */
function court_payment_window_minutes(): int
{
    return (int) barangay_setting('court_payment_window_minutes');
}

/** Flat fee for one court reservation, in pesos. Editable on the admin Fees page. */
function court_reservation_fee_centavos(): int
{
    return money_parse((string) barangay_setting('court_reservation_fee')) ?? 0;
}

function court_reservation_fee(): float
{
    return court_reservation_fee_centavos() / 100;
}

/**
 * Flip any 'Pending Payment' reservation whose payment window has lapsed
 * to 'Expired', slot_lock goes NULL, freeing the slot. No cron exists in
 * this app, so call this at the top of any page that reads court
 * availability or a resident's own reservations (booking index, my-
 * reservations, the booking controller before its conflict checks, and
 * the admin queue) so staleness never survives more than one page load.
 *
 * @return int how many rows were expired (usually 0)
 */
function court_expire_stale_pending_payments(PDO $pdo): int
{
    $stmt = $pdo->prepare(
        'UPDATE court_reservations
         SET status = ?
         WHERE status = ? AND payment_expires_at IS NOT NULL AND payment_expires_at < NOW()'
    );
    $stmt->execute([COURT_STATUS_EXPIRED, COURT_STATUS_PENDING_PAYMENT]);
    return $stmt->rowCount();
}

/**
 * A unique 6-char reference code for a court reservation, same alphabet
 * and pre-check-loop shape as generate_ref_code() in
 * includes/document-requests.php, just scoped to court_reservations.
 */
function generate_court_ref_code(PDO $pdo): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // A-Z + 2-9, minus I and O
    $check = $pdo->prepare('SELECT 1 FROM court_reservations WHERE ref_code = ?');

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $check->execute([$code]);
        if ($check->fetchColumn() === false) {
            return $code;
        }
    }

    throw new RuntimeException('Could not generate a unique court reservation reference code after 20 attempts.');
}

/**
 * Badge colour for a reservation status, resident-facing palette:
 * Pending Payment = amber, Confirmed = green, Cancelled / Rejected =
 * red. Matches the "gray while nothing has happened yet" convention the
 * document-request tracker uses.
 */
function court_status_badge_color(?string $status): string
{
    return match ($status) {
        COURT_STATUS_PENDING_PAYMENT => 'var(--color-warning)',
        COURT_STATUS_PENDING         => 'var(--color-text-light)',
        COURT_STATUS_CONFIRMED       => 'var(--color-success)',
        COURT_STATUS_CANCELLED       => 'var(--color-danger)',
        COURT_STATUS_REJECTED        => 'var(--color-danger)',
        COURT_STATUS_EXPIRED         => 'var(--color-text-light)',
        default                      => 'var(--color-text-light)',
    };
}

/**
 * Is this date closed by the barangay (event/holiday)? Returns the
 * reason string (may be '' if staff left it blank) when blocked, or
 * null when it isn't.
 *
 * @param string $date 'Y-m-d'
 */
function court_blocked_reason(PDO $pdo, string $date): ?string
{
    $stmt = $pdo->prepare('SELECT reason FROM court_blocked_dates WHERE blocked_date = ?');
    $stmt->execute([$date]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }
    return (string) ($row['reason'] ?? '');
}

/**
 * Does a reservation with the given status already occupy any part of
 * [$startDT, $endDT) on this date? Half-open interval overlap: two
 * ranges overlap iff, new_start < existing_end, AND, new_end > existing_start
 * (so a booking that starts exactly when another ends does NOT count as
 * an overlap).
 *
 * @param string   $date      'Y-m-d'
 * @param string   $startDT    'Y-m-d H:i:s'
 * @param string   $endDT      'Y-m-d H:i:s'
 * @param string   $status     which reservations to check against ('Confirmed' by default)
 * @param int|null $excludeId, a reservation id to ignore (for 8B re-checks on an existing row)
 */
function court_overlap_exists(
    PDO $pdo,
    string $date,
    string $startDT,
    string $endDT,
    string $status = COURT_STATUS_CONFIRMED,
    ?int $excludeId = null
): bool {
    $sql = 'SELECT 1 FROM court_reservations
            WHERE reservation_date = ?
              AND status = ?
              AND time_start < ?
              AND time_end   > ?';
    $params = [$date, $status, $endDT, $startDT];
    if ($excludeId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() !== false;
}

/* ---------------------------------------------------------------------
 * 2026-10 revision (docs/plans/COURT_REVISION_PLAN.md §6): there is no staff
 * approval step any more, so the partial-overlap check that approval used
 * to do now happens when a slot is booked, confirmed or rescheduled. All
 * three take the same per-date named lock first, so two requests for the
 * same day run one after the other; other days stay parallel.
 * ------------------------------------------------------------------- */

/**
 * Take the per-date lock. GET_LOCK is a MySQL/MariaDB named lock: held by
 * this connection until released (or the connection closes), independent
 * of transactions. The database name is part of the lock name because
 * named locks are server-wide.
 *
 * @return bool false if it couldn't be taken within $timeout seconds
 */
function court_date_lock(PDO $pdo, string $date, int $timeout = 10): bool
{
    $stmt = $pdo->prepare("SELECT GET_LOCK(CONCAT(DATABASE(), ':court:', ?), ?)");
    $stmt->execute([$date, $timeout]);
    return (int) $stmt->fetchColumn() === 1;
}

function court_date_unlock(PDO $pdo, string $date): void
{
    $stmt = $pdo->prepare("SELECT RELEASE_LOCK(CONCAT(DATABASE(), ':court:', ?))");
    $stmt->execute([$date]);
}

/**
 * Why [$startDT, $endDT) on $date can't be booked, or null if it can.
 * Call while holding court_date_lock() for $date.
 *
 * Holding the slot: Confirmed, legacy Pending (paid, from before the
 * revision), and Pending Payment whose payment window hasn't lapsed. An
 * unpaid hold counts so that two residents can never both pay for
 * overlapping times.
 *
 * @param int|null $excludeId the reservation being confirmed/rescheduled
 */
function court_slot_conflict(PDO $pdo, string $date, string $startDT, string $endDT, ?int $excludeId = null): ?string
{
    $blockedReason = court_blocked_reason($pdo, $date);
    if ($blockedReason !== null) {
        return 'The barangay has closed the court on that date'
            . ($blockedReason !== '' ? ': ' . $blockedReason : '') . '.';
    }

    $sql = "SELECT status, time_start, time_end FROM court_reservations
             WHERE reservation_date = ?
               AND time_start < ? AND time_end > ?
               AND (status IN (?, ?)
                    OR (status = ? AND (payment_expires_at IS NULL OR payment_expires_at > NOW())))";
    $params = [$date, $endDT, $startDT, COURT_STATUS_CONFIRMED, COURT_STATUS_PENDING, COURT_STATUS_PENDING_PAYMENT];
    if ($excludeId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY time_start LIMIT 1');
    $stmt->execute($params);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }

    $range = date('g:i A', strtotime($row['time_start'])) . ' to ' . date('g:i A', strtotime($row['time_end']));
    return $row['status'] === COURT_STATUS_PENDING_PAYMENT
        ? "Someone is paying for the court from {$range} that day. Please pick a time that doesn't overlap."
        : "The court is already booked from {$range} that day. Please pick a time that doesn't overlap.";
}

/** "Oct 12, 2026 (9:00 AM–11:00 AM)" for messages. */
function court_when(array $reservation): string
{
    return date('M j, Y', strtotime($reservation['reservation_date']))
        . ' (' . date('g:i A', strtotime($reservation['time_start']))
        . '–' . date('g:i A', strtotime($reservation['time_end'])) . ')';
}

/**
 * Tell the resident something changed on their reservation: lights the
 * portal bell (resident_seen = 0, cleared when they open My Reservations)
 * and sends an SMS unless they opted out of court SMS.
 *
 * @param array $reservation needs id, resident_id; contact_no is looked up if missing
 */
function court_notify_resident(PDO $pdo, array $reservation, string $message): void
{
    $pdo->prepare('UPDATE court_reservations SET resident_seen = 0 WHERE id = ?')
        ->execute([(int) $reservation['id']]);

    $resident_id = (int) ($reservation['resident_id'] ?? 0);
    if ($resident_id <= 0 || !resident_wants_sms($pdo, $resident_id, 'court_reservation')) {
        return;
    }

    $contact = $reservation['contact_no'] ?? null;
    if ($contact === null) {
        $stmt = $pdo->prepare('SELECT contact_no FROM resident_records WHERE id = ?');
        $stmt->execute([$resident_id]);
        $contact = $stmt->fetchColumn() ?: null;
    }
    send_sms_notification($contact, BARANGAY_NAME . ': ' . $message);
}

/* ---------------------------------------------------------------------
 * Reservation policy (docs/plans/COURT_REVISION_PLAN.md §4, balanced version,
 * pending adviser approval). One source for the booking form, the
 * confirmation and Terms of Service, reading the same settings staff are
 * warned against when they reschedule.
 * ------------------------------------------------------------------- */

/** A resident-requested reschedule must be asked for at least this many days before. */
function court_reschedule_notice_days(): int
{
    return (int) barangay_setting('court_reschedule_notice_days');
}

/** Free reschedules a resident may ask for per reservation (0 = none). */
function court_resident_reschedule_limit(): int
{
    return (int) barangay_setting('court_resident_reschedule_limit');
}

/** How many times this reservation was rescheduled at the resident's request. */
function court_resident_reschedule_count(PDO $pdo, int $reservation_id): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM court_reservation_reschedules WHERE reservation_id = ? AND requested_by = 'Resident'"
    );
    $stmt->execute([$reservation_id]);
    return (int) $stmt->fetchColumn();
}

/**
 * Why a reschedule the RESIDENT asks for today falls outside the policy
 * (§4), as staff-facing sentences; [] = within policy. Staff can still go
 * ahead by ticking "exception for a valid reason", the policy lets them.
 * A barangay-initiated reschedule is never checked.
 *
 * @param array $reservation needs id, reservation_date
 * @return string[]
 */
function court_reschedule_policy_issues(PDO $pdo, array $reservation): array
{
    $issues = [];
    $notice = court_reschedule_notice_days();
    $days_before = (int) (new DateTimeImmutable('today'))
        ->diff(new DateTimeImmutable($reservation['reservation_date']))->format('%r%a');
    if ($days_before < $notice) {
        $issues[] = "The resident is asking {$days_before} day" . ($days_before === 1 ? '' : 's')
            . " before the reservation; the policy needs at least {$notice}.";
    }

    $limit = court_resident_reschedule_limit();
    $used = court_resident_reschedule_count($pdo, (int) $reservation['id']);
    if ($used >= $limit) {
        $issues[] = $limit === 0
            ? 'The policy allows no reschedules at the resident\'s request.'
            : "This reservation was already rescheduled {$used} time" . ($used === 1 ? '' : 's')
                . " at the resident's request; the policy allows {$limit}.";
    }
    return $issues;
}

/**
 * The full reservation policy as short paragraphs under headings (escape when printing). One source for the booking
 * form, the dialog under My Reservations, the Terms of Service and the FAQ. Docs: COURT_REVISION_PLAN.md section 4.
 *
 * @return array<string, string[]> heading => paragraphs
 */
function court_policy_groups(): array
{
    $days = court_reschedule_notice_days();
    $limit = court_resident_reschedule_limit();
    $phone = trim(barangay_setting('contact_phone'));
    $contact = 'contact the barangay hall' . ($phone !== '' ? ' on ' . $phone : '');
    $day_words = $days . ' day' . ($days === 1 ? '' : 's');
    $minutes = court_payment_window_minutes();

    $groups = [
        'Payment and confirmation' => [
            'Your reservation is confirmed **as soon as your payment goes through**. Reservations are paid in advance, and **the fee is paid in full when you book**.',
            "Until you pay, the time you chose is held for you for **{$minutes} minutes**. If the payment is not completed in that time, the hold is released and someone else can book the same time.",
        ],
        'Cancelling and refunds' => [
            '**You cannot cancel a reservation yourself**, and **a paid reservation cannot be refunded at your request**. This includes the case where you no longer need the court.',
            'If you do not show up, or you ask to cancel late without a valid reason, **the fee is not refunded**.',
            'Only the barangay can cancel a reservation, and only when the court cannot be used (see "If the barangay cancels or moves your reservation" below).',
        ],
    ];
    if ($limit > 0) {
        $times = $limit === 1 ? 'one time' : "up to {$limit} times";
        $groups['Changing your date (rescheduling)'] = [
            'Need a different date? ' . ucfirst($contact) . " **at least {$day_words} before** your reservation. We will move it **{$times}, free of charge**, to another date and time that is open.",
            'A change of date is **not a refund**. The fee you paid stays with the new date, and you do not pay again.',
            "If you ask less than {$day_words} before, **the barangay decides case by case**. Emergencies are covered below.",
        ];
    } else {
        $groups['Changing your date (rescheduling)'] = [
            'A reservation cannot be moved at your request. If you have a problem with your date, ' . $contact . ' and explain.',
        ];
    }
    $groups['Emergencies'] = [
        "For an emergency (illness, death in the family, calamity), {$contact} even if it is less than {$day_words} before. Staff **may move your reservation at their discretion**, and will write down the reason.",
    ];
    $groups['If the barangay cancels or moves your reservation'] = [
        'If the court cannot be used on your date (for example an event, a repair or emergency use by the barangay, or a declared calamity or typhoon signal), we will contact you.',
        'You can choose **a new schedule**, which the barangay will move as often as needed until it suits you, or **a refund of your full payment**.',
        'A refund is arranged with you by the barangay hall. **It is not paid back through the website**, and we will agree with you how you receive it.',
    ];
    return $groups;
}

/** A policy paragraph for display: escaped, with **key terms** shown in bold. */
function court_policy_html(string $paragraph): string
{
    return preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', esc($paragraph));
}

/** A policy paragraph as plain text (no bold markers). */
function court_policy_plain(string $paragraph): string
{
    return str_replace('**', '', $paragraph);
}


/**
 * The policy as one flat list of paragraphs (escape when printing).
 *
 * @return string[]
 */
function court_policy_items(): array
{
    return array_merge(...array_values(court_policy_groups()));
}

/** Changes whenever the policy text does, so a remembered agreement never covers wording the resident has not seen. */
function court_policy_hash(): string
{
    return md5(json_encode(court_policy_items()));
}

/**
 * Everything the resident calendar needs for one month, in three
 * queries instead of one-per-day. Returns a map keyed by 'Y-m-d':
 *
 *   [
 *     '2026-09-25' => [
 *       'blocked_reason' => 'Barangay Fiesta',   // or null
 *       'approved'       => [ ['start'=>'09:00','end'=>'12:00','purpose'=>'...'], ... ],  // Confirmed (key name predates the revision)
 *       'held'           => [ ['start'=>'1:00 PM','end'=>'3:00 PM'], ... ],  // awaiting payment
 *       'pending_count'  => 2,
 *     ],
 *     ...
 *   ]
 *
 * Only dates that have SOMETHING (blocked / approved / pending) appear
 * in the map; the caller treats a missing date as fully open.
 */
function court_month_availability(PDO $pdo, int $year, int $month): array
{
    $first = sprintf('%04d-%02d-01', $year, $month);
    $last = date('Y-m-t', strtotime($first));

    $out = [];
    $ensure = function (string $d) use (&$out): void {
        if (!isset($out[$d])) {
            $out[$d] = ['blocked_reason' => null, 'approved' => [], 'pending_count' => 0, 'held' => []];
        }
    };

    $b = $pdo->prepare('SELECT blocked_date, reason FROM court_blocked_dates WHERE blocked_date BETWEEN ? AND ?');
    $b->execute([$first, $last]);
    foreach ($b as $row) {
        $d = $row['blocked_date'];
        $ensure($d);
        $out[$d]['blocked_reason'] = (string) ($row['reason'] ?? '');
    }

    $a = $pdo->prepare(
        "SELECT reservation_date, time_start, time_end, purpose
         FROM court_reservations
         WHERE status = ? AND reservation_date BETWEEN ? AND ?
         ORDER BY time_start"
    );
    $a->execute([COURT_STATUS_CONFIRMED, $first, $last]);
    foreach ($a as $row) {
        $d = $row['reservation_date'];
        $ensure($d);
        $out[$d]['approved'][] = [
            'start'   => date('g:i A', strtotime($row['time_start'])),
            'end'     => date('g:i A', strtotime($row['time_end'])),
            'purpose' => $row['purpose'] ?? '',
        ];
    }

    // Pending Payment (and legacy Pending) hold their time too, since the
    // 2026-10 revision a new booking can't overlap them (court_slot_conflict()),
    // so list their times ('held') for the resident to avoid, not just a count.
    $p = $pdo->prepare(
        "SELECT reservation_date, time_start, time_end
         FROM court_reservations
         WHERE status IN (?, ?) AND reservation_date BETWEEN ? AND ?
         ORDER BY time_start"
    );
    $p->execute([COURT_STATUS_PENDING, COURT_STATUS_PENDING_PAYMENT, $first, $last]);
    foreach ($p as $row) {
        $d = $row['reservation_date'];
        $ensure($d);
        $out[$d]['pending_count']++;
        $out[$d]['held'][] = [
            'start' => date('g:i A', strtotime($row['time_start'])),
            'end'   => date('g:i A', strtotime($row['time_end'])),
        ];
    }

    return $out;
}

/**
 * The <style> block for the month calendar. Emitted by both the
 * resident booking page and the staff overview so the colour coding
 * ("same colour coding as the resident view", per the Phase 8B spec)
 * can only ever be defined once.
 */
function court_calendar_styles(): string
{
    return <<<'CSS'
<style>
    /* Two-column layout: calendar on left, booking panel on right (sticky on desktop) */
    .cal-layout { display: flex; gap: var(--spacing-24); align-items: flex-start; }
    .cal-main { flex: 1; min-width: 0; }
    .booking-sidebar { flex: 0 0 340px; }

    .cal-wrap { background: var(--color-surface); padding: var(--spacing-16); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); }
    .cal-head { display:flex; align-items:center; justify-content:space-between; gap: var(--spacing-8); margin-bottom: var(--spacing-16); }
    .cal-head h2 { margin: 0; font-size: var(--font-size-large); flex:1; text-align:center; }
    .cal-head .btn { padding: var(--spacing-8) var(--spacing-12); }

    /* minmax(0, 1fr), not plain 1fr, a long tag ("Reserved", "3 pending")
       in one cell would otherwise set that column's min-content floor and
       blow it out wider than the rest (visible on narrow phones, where
       there's no slack to absorb it). minmax(0,*) lets every column stay
       an equal 1/7th and wrap its own text instead. */
    .cal-grid { display:grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; margin-bottom: var(--spacing-16); }
    .cal-dow { text-align:center; font-size: var(--font-size-small); color: var(--color-text-light); font-weight: var(--font-weight-bold); padding: var(--spacing-8) 0; }
    .cal-cell { border:2px solid var(--color-border); border-radius: var(--border-radius-md); min-height: 68px; padding: 6px; font-size: var(--font-size-small); background: var(--color-surface-2); color: var(--color-text); overflow: hidden; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; transition: all 0.2s ease; }
    .cal-cell .num { font-weight: var(--font-weight-bold); display: block; }
    .cal-cell.is-empty { border:none; background:transparent; }
    a.cal-cell { text-decoration: none; cursor: pointer; }
    a.cal-cell:hover { border-color: var(--color-primary); transform: translateY(-2px); box-shadow: var(--shadow-sm); }
    a.cal-cell:focus-visible { outline: 2px solid var(--color-primary-light); outline-offset: 2px; }

    .cal-cell.day--past { background: var(--color-surface-2); color: var(--color-text-light); border-color: var(--color-border); }
    /* Day-state colors reuse the app's alert tokens (base.css) rather than
       their own hardcoded hex, those already have real light/dark pairs
       with readable text-on-background contrast in both themes, which
       fixed hex values sitting flat between themes did not (dark mode's
       light body text landed on these same pale backgrounds unchanged,
       making the day number nearly invisible). */
    .cal-cell.day--open { background: var(--alert-success-bg); border-color: var(--alert-success-text); }
    .cal-cell.day--pending { background: var(--alert-info-bg); border-color: var(--alert-info-text); }
    .cal-cell.day--reserved { background: var(--alert-error-bg); border-color: var(--alert-error-text); }
    .cal-cell.day--blocked { background: var(--alert-error-bg); border-color: var(--alert-error-text); color: var(--color-text-light); cursor: not-allowed; }
    .cal-cell.day--selected { outline: 3px solid var(--color-primary); outline-offset: 1px; box-shadow: inset 0 0 0 1px var(--color-surface); }

    /* Highlight today */
    .cal-cell.day--today { box-shadow: inset 0 0 0 3px var(--color-primary); }
    .cal-cell.day--today .num::after { content: ''; display: block; width: 6px; height: 6px; margin: 2px auto 0; border-radius: 50%; background: currentColor; }

    .cal-tag { display:block; margin-top: 3px; font-size: 10px; line-height: 1.2; font-weight: var(--font-weight-bold); overflow-wrap: break-word; }
    .cal-tag.t-reserved { color: var(--alert-error-text); }
    .cal-tag.t-pending { color: var(--alert-info-text); }
    .cal-tag.t-blocked { color: var(--alert-error-text); }
    .cal-mark { display: block; margin-top: 3px; font-size: 12px; line-height: 1; font-weight: var(--font-weight-bold); }
    .day--reserved .cal-mark, .day--blocked .cal-mark { color: var(--alert-error-text); }
    .day--pending .cal-mark { color: var(--alert-info-text); }

    /* Phone-width calendar: cells shrink, drop the text tag for cleaner look */
    @media (max-width: 768px) {
        .cal-layout { flex-direction: column; }
        .booking-sidebar { flex: 1; width: 100%; }
        .cal-head h2 { font-size: var(--font-size-base); }
        .cal-head .btn { padding: var(--spacing-4) var(--spacing-12); font-size: var(--font-size-small); }
        .cal-grid { gap: 4px; }
        .cal-cell { min-height: 48px; padding: 4px; font-size: 11px; }
        .cal-cell .num { font-size: var(--font-size-base); }
        .cal-tag { display: none; }
        .cal-dow { padding: var(--spacing-4) 0; font-size: 11px; }
    }

    @media (max-width: 480px) {
        .cal-wrap { padding: var(--spacing-12); }
        .cal-head h2 { font-size: 14px; }
        .cal-head .btn { padding: var(--spacing-4) var(--spacing-8); font-size: 11px; }
        .cal-grid { gap: 3px; }
        .cal-cell { min-height: 44px; padding: 2px; font-size: 10px; border-width: 1px; }
    }

    .cal-legend { display:flex; gap: var(--spacing-12); flex-wrap:wrap; margin: var(--spacing-12) 0 0; padding: var(--spacing-12) 0; border-top: 1px solid var(--color-border); font-size: var(--font-size-small); }
    .cal-legend span { display:inline-flex; align-items:center; gap: 6px; }
    .swatch { width: 16px; height: 16px; border-radius: 3px; border: 1px solid var(--color-border); display: inline-block; flex-shrink: 0; }

    /* Booking panel styles */
    .booking-panel { background: var(--color-surface); padding: var(--spacing-16); border-radius: var(--border-radius-lg); box-shadow: var(--shadow-sm); }
    .booking-panel h3 { margin-top: 0; margin-bottom: var(--spacing-12); font-size: var(--font-size-large); }
    .booking-panel h4 { margin: var(--spacing-12) 0 var(--spacing-8); font-size: var(--font-size-base); }

    .booking-empty-state { text-align: center; padding: var(--spacing-12) 0; }
    .booking-empty-state h3 { margin: var(--spacing-8) 0; font-size: var(--font-size-large); }
    .booking-empty-state p { margin: 0; line-height: 1.5; }
    .booking-empty-state ol { font-size: var(--font-size-small); margin-bottom: 0; }

    .booking-form-wrapper { }
    .booking-form-wrapper .form-group { margin-bottom: var(--spacing-12); }
    .booking-form-wrapper .form-actions { margin-top: var(--spacing-16); }

    @media (max-width: 768px) {
        .booking-panel { padding: var(--spacing-16); }
    }
</style>
CSS;
}

/** The legend row that goes under the calendar. $resident: the shorter wording for the booking page. */
function court_calendar_legend(bool $resident = false): string
{
    if ($resident) {
        return '<div class="cal-legend">'
            . '<span><span class="swatch" style="background:var(--alert-success-bg);border-color:var(--alert-success-text);"></span> Open</span>'
            . '<span><span class="swatch" style="background:var(--alert-info-bg);border-color:var(--alert-info-text);"></span> Someone is paying (may free up)</span>'
            . '<span><span class="swatch" style="background:var(--alert-error-bg);border-color:var(--alert-error-text);"></span> &#10005; Reserved or closed</span>'
            . '</div>';
    }
    return '<div class="cal-legend">'
        . '<span><span class="swatch" style="background:var(--alert-success-bg);border-color:var(--alert-success-text);"></span> Open</span>'
        . '<span><span class="swatch" style="background:var(--alert-info-bg);border-color:var(--alert-info-text);"></span> Awaiting payment</span>'
        . '<span><span class="swatch" style="background:var(--alert-error-bg);border-color:var(--alert-error-text);"></span> Reserved / Closed</span>'
        . '<span><span class="swatch" style="background:var(--color-surface-2);border-color:var(--color-border);"></span> Past</span>'
        . '<span><span style="font-size:12px; font-weight:var(--font-weight-bold); color:var(--color-primary);">⊙</span> Today</span>'
        . '</div>';
}

/**
 * Renders one month as a <div class="cal-grid"> … </div>, colour-coded
 * from $avail (as returned by court_month_availability()). This is the
 * ONE place the day-state → colour/tag logic lives; resident and staff
 * pages both call it.
 *
 * @param array         $avail        court_month_availability() output
 * @param DateTimeImmutable $today      "today" at 00:00, for the past/future split
 * @param string|null    $selectedDate 'Y-m-d' to outline, or null
 * @param callable|null, $linkFor      fn(string $date): ?string, return a
 *      URL to make that day a clickable <a>, or null to keep it a plain
 *      read-only <div>. Called only for non-past, non-blocked days. Pass
 *      null for a fully read-only calendar (the staff overview).
 * @param bool $marks  true: a small mark on busy days instead of the word tag (the resident page; the mark
 *      shows at every width, so colour is not the only signal).
 */
function court_render_calendar(
    int $year,
    int $month,
    array $avail,
    DateTimeImmutable $today,
    ?string $selectedDate = null,
    ?callable $linkFor = null,
    bool $marks = false
): string {
    $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
    $firstWeekday = (int) date('w', mktime(0, 0, 0, $month, 1, $year));

    ob_start();
    ?>
    <div class="cal-grid">
        <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow): ?>
            <div class="cal-dow"><?= $dow ?></div>
        <?php endforeach; ?>

        <?php for ($i = 0; $i < $firstWeekday; $i++): ?>
            <div class="cal-cell is-empty"></div>
        <?php endfor; ?>

        <?php for ($dayNum = 1; $dayNum <= $daysInMonth; $dayNum++): ?>
            <?php
            $cellDate = sprintf('%04d-%02d-%02d', $year, $month, $dayNum);
            $cellDT = (new DateTimeImmutable($cellDate))->setTime(0, 0);
            $info = $avail[$cellDate] ?? null;

            $isPast = $cellDT < $today;
            $isToday = $cellDT->format('Y-m-d') === $today->format('Y-m-d');
            $isBlocked = $info !== null && $info['blocked_reason'] !== null;
            $hasApproved = $info !== null && !empty($info['approved']);
            $hasPending = $info !== null && ($info['pending_count'] ?? 0) > 0;

            $stateClass = $isPast ? 'day--past'
                : ($isBlocked ? 'day--blocked'
                : ($hasApproved ? 'day--reserved'
                : ($hasPending ? 'day--pending' : 'day--open')));
            $todayClass = $isToday && !$isPast ? ' day--today' : '';
            $selectedClass = ($selectedDate !== null && $cellDate === $selectedDate) ? ' day--selected' : '';

            [$tag, $tagClass] = $isBlocked ? ['Closed', 't-blocked']
                : ($hasApproved ? ['Reserved', 't-reserved']
                : ($hasPending ? [$info['pending_count'] . ' pending', 't-pending'] : [null, '']));

            $titleBits = [];
            if ($isBlocked) {
                $titleBits[] = 'Closed' . ($info['blocked_reason'] !== '' ? ': ' . $info['blocked_reason'] : '');
            }
            foreach (($info['approved'] ?? []) as $ap) {
                $titleBits[] = 'Booked ' . $ap['start'] . '–' . $ap['end'];
            }
            if ($hasPending) {
                $titleBits[] = $info['pending_count'] . ' awaiting payment';
            }
            $title = implode(' · ', $titleBits);

            $href = ($linkFor !== null && !$isPast && !$isBlocked) ? $linkFor($cellDate) : null;
            $titleAttr = $title !== '' ? ' title="' . esc($title) . '"' : '';
            $stateWord = $isPast ? 'past' : ($isBlocked ? 'closed' : ($hasApproved ? 'has a reservation, other times may be open' : ($hasPending ? 'someone is paying' : 'open')));
            $titleAttr .= ' aria-label="' . esc($cellDT->format('F j, Y') . ', ' . $stateWord) . '"';
            $mark = $marks ? ($isBlocked || $hasApproved ? '&#10005;' : ($hasPending ? '&#8943;' : '')) : '';
            if ($marks) {
                $tag = null;
            }
            ?>
            <?php if ($href !== null): ?>
                <a class="cal-cell <?= $stateClass . $todayClass . $selectedClass ?>" href="<?= esc($href) ?>"<?= $titleAttr ?>>
                    <span class="num"><?= $dayNum ?></span>
                    <?php if ($tag !== null): ?><span class="cal-tag <?= $tagClass ?>"><?= esc($tag) ?></span><?php endif; ?>
                    <?php if ($mark !== ''): ?><span class="cal-mark" aria-hidden="true"><?= $mark ?></span><?php endif; ?>
                </a>
            <?php else: ?>
                <div class="cal-cell <?= $stateClass . $todayClass . $selectedClass ?>"<?= $titleAttr ?>>
                    <span class="num"><?= $dayNum ?></span>
                    <?php if ($tag !== null): ?><span class="cal-tag <?= $tagClass ?>"><?= esc($tag) ?></span><?php endif; ?>
                    <?php if ($mark !== ''): ?><span class="cal-mark" aria-hidden="true"><?= $mark ?></span><?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php
    return ob_get_clean();
}
