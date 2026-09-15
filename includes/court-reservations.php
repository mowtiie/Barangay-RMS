<?php
/**
 * =====================================================================
 * COURT RESERVATION DOMAIN HELPERS — includes/court-reservations.php
 * =====================================================================
 * Shared logic for MODULE_SPEC.md 1.1.4 (Court Reservation). Used by:
 *   - modules/resident/court-reservation/  (Phase 8A — calendar + booking)
 *   - modules/admin/court-reservations/    (Phase 8B — approve/reject queue,
 *     read-only calendar overview, court_blocked_dates CRUD)
 *
 * NOT auto-loaded by includes/init.php — require_once this only on the
 * pages that deal with court reservations.
 *
 * STATUS VALUES: court_reservations.status is 'Pending' | 'Approved' |
 * 'Rejected' (schema comment) — the COURT_STATUS_* constants for these
 * already exist in includes/constants.php; this file just adds the
 * behaviour around them.
 * =====================================================================
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/barangay-settings.php';

/**
 * Bookable window, local time — editable by the Chairman/Secretary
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

/** How far ahead a resident may book (days from today). */
const COURT_BOOKING_HORIZON_DAYS = 365;

/**
 * How long a Pending-Payment reservation holds its slot before it
 * auto-expires and releases it (Phase 13). PayMongo Links never expire
 * on their own (see modules/webhooks/paymongo-webhook.php's header), so
 * this is enforced entirely by court_expire_stale_pending_payments()'s
 * lazy sweep. Plain code constant, same convention as
 * COURT_BOOKING_HORIZON_DAYS — not admin-configurable.
 */
const COURT_PAYMENT_WINDOW_MINUTES = 30;

/** Flat fee for one court reservation, in pesos. Editable on the admin Fees page. */
function court_reservation_fee(): float
{
    return (float) barangay_setting('court_reservation_fee');
}

/**
 * Flip any 'Pending Payment' reservation whose payment window has lapsed
 * to 'Expired' — slot_lock goes NULL, freeing the slot. No cron exists in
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
 * A unique 6-char reference code for a court reservation — same alphabet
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
 * Pending = neutral (waiting on staff), Approved = green, Rejected =
 * red. Matches the "gray while nothing has happened yet" convention the
 * document-request tracker uses.
 */
function court_status_badge_color(?string $status): string
{
    return match ($status) {
        COURT_STATUS_PENDING_PAYMENT => 'var(--color-warning)',
        COURT_STATUS_PENDING         => 'var(--color-text-light)',
        COURT_STATUS_APPROVED        => 'var(--color-success)',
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
 * ranges overlap iff  new_start < existing_end  AND  new_end > existing_start
 * (so a booking that starts exactly when another ends does NOT count as
 * an overlap).
 *
 * @param string   $date      'Y-m-d'
 * @param string   $startDT    'Y-m-d H:i:s'
 * @param string   $endDT      'Y-m-d H:i:s'
 * @param string   $status     which reservations to check against ('Approved' by default)
 * @param int|null $excludeId  a reservation id to ignore (for 8B re-checks on an existing row)
 */
function court_overlap_exists(
    PDO $pdo,
    string $date,
    string $startDT,
    string $endDT,
    string $status = COURT_STATUS_APPROVED,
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

/**
 * Everything the resident calendar needs for one month, in three
 * queries instead of one-per-day. Returns a map keyed by 'Y-m-d':
 *
 *   [
 *     '2026-09-25' => [
 *       'blocked_reason' => 'Barangay Fiesta',   // or null
 *       'approved'       => [ ['start'=>'09:00','end'=>'12:00','purpose'=>'...'], ... ],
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
            $out[$d] = ['blocked_reason' => null, 'approved' => [], 'pending_count' => 0];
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
         WHERE status = 'Approved' AND reservation_date BETWEEN ? AND ?
         ORDER BY time_start"
    );
    $a->execute([$first, $last]);
    foreach ($a as $row) {
        $d = $row['reservation_date'];
        $ensure($d);
        $out[$d]['approved'][] = [
            'start'   => date('g:i A', strtotime($row['time_start'])),
            'end'     => date('g:i A', strtotime($row['time_end'])),
            'purpose' => $row['purpose'] ?? '',
        ];
    }

    // Includes Pending Payment (Phase 13) — a slot mid-checkout should
    // still show as unavailable-ish on the calendar, not silently "Open".
    $p = $pdo->prepare(
        "SELECT reservation_date, COUNT(*) AS c
         FROM court_reservations
         WHERE status IN (?, ?) AND reservation_date BETWEEN ? AND ?
         GROUP BY reservation_date"
    );
    $p->execute([COURT_STATUS_PENDING, COURT_STATUS_PENDING_PAYMENT, $first, $last]);
    foreach ($p as $row) {
        $d = $row['reservation_date'];
        $ensure($d);
        $out[$d]['pending_count'] = (int) $row['c'];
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
    .cal-wrap { max-width: 820px; margin: 0 auto; }
    .cal-head { display:flex; align-items:center; justify-content:space-between; gap: var(--spacing-8); margin-bottom: var(--spacing-16); }
    .cal-head h2 { margin: 0; font-size: var(--font-size-large); text-align:center; }
    /* minmax(0, 1fr), not plain 1fr — a long tag ("Reserved", "3 pending")
       in one cell would otherwise set that column's min-content floor and
       blow it out wider than the rest (visible on narrow phones, where
       there's no slack to absorb it). minmax(0,*) lets every column stay
       an equal 1/7th and wrap its own text instead. */
    .cal-grid { display:grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .cal-dow { text-align:center; font-size: var(--font-size-small); color: var(--color-text-light); font-weight: var(--font-weight-bold); padding: 4px 0; }
    .cal-cell { border:1px solid var(--color-border); border-radius: var(--border-radius-md); min-height: 74px; padding: 6px; font-size: var(--font-size-small); background: var(--color-surface); color: var(--color-text); overflow: hidden; }
    .cal-cell .num { font-weight: var(--font-weight-bold); }
    .cal-cell.is-empty { border:none; background:transparent; }
    a.cal-cell { display:block; color: inherit; text-decoration: none; }
    a.cal-cell:hover { border-color: var(--color-primary); box-shadow: var(--shadow-sm); }
    .cal-cell.day--past { background: var(--color-bg); color: var(--color-text-light); }
    /* Day-state colors reuse the app's alert tokens (base.css) rather than
       their own hardcoded hex — those already have real light/dark pairs
       with readable text-on-background contrast in both themes, which
       fixed hex values sitting flat between themes did not (dark mode's
       light body text landed on these same pale backgrounds unchanged,
       making the day number nearly invisible). */
    .cal-cell.day--open { background: var(--alert-success-bg); border-color: var(--alert-success-text); }
    .cal-cell.day--pending { background: var(--alert-info-bg); border-color: var(--alert-info-text); }
    .cal-cell.day--reserved { background: var(--alert-error-bg); border-color: var(--alert-error-text); }
    .cal-cell.day--blocked { background: var(--alert-error-bg); border-color: var(--alert-error-text); color: var(--color-text-light); }
    .cal-cell.day--selected { outline: 2px solid var(--color-primary); outline-offset: 1px; }
    .cal-tag { display:block; margin-top: 4px; font-size: 11px; line-height: 1.3; overflow-wrap: break-word; }
    .cal-tag.t-reserved { color: var(--alert-error-text); }
    .cal-tag.t-pending { color: var(--alert-info-text); }
    .cal-tag.t-blocked { color: var(--alert-error-text); }

    /* Phone-width calendar: cells only get ~40-50px each across 7 columns,
       so shrink padding/min-height and drop the text tag — "3 pending"
       wrapping across two lines was blowing out row heights unevenly.
       The cell background colour (see the legend below the grid) still
       carries the same open/pending/reserved/blocked meaning on its own. */
    @media (max-width: 480px) {
        .cal-head h2 { font-size: var(--font-size-base); }
        .cal-head .btn { padding: var(--spacing-4) var(--spacing-8); font-size: var(--font-size-small); }
        .cal-grid { gap: 3px; }
        .cal-cell { min-height: 40px; padding: 3px; font-size: 11px; }
        .cal-tag { display: none; }
    }
    .cal-legend { display:flex; gap: var(--spacing-16); flex-wrap:wrap; margin: var(--spacing-16) 0; font-size: var(--font-size-small); }
    .cal-legend span { display:inline-flex; align-items:center; gap:6px; }
    .swatch { width:14px; height:14px; border-radius:3px; border:1px solid var(--color-border); display:inline-block; }
    .booking-panel { max-width: 560px; margin: var(--spacing-24) auto 0; }
</style>
CSS;
}

/** The legend row that goes under the calendar. */
function court_calendar_legend(): string
{
    return '<div class="cal-legend">'
        . '<span><span class="swatch" style="background:var(--alert-success-bg);border-color:var(--alert-success-text);"></span> Open</span>'
        . '<span><span class="swatch" style="background:var(--alert-info-bg);border-color:var(--alert-info-text);"></span> Pending request(s)</span>'
        . '<span><span class="swatch" style="background:var(--alert-error-bg);border-color:var(--alert-error-text);"></span> Reserved / closed</span>'
        . '<span><span class="swatch" style="background:var(--color-bg);"></span> Past</span>'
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
 * @param callable|null  $linkFor      fn(string $date): ?string — return a
 *      URL to make that day a clickable <a>, or null to keep it a plain
 *      read-only <div>. Called only for non-past, non-blocked days. Pass
 *      null for a fully read-only calendar (the staff overview).
 */
function court_render_calendar(
    int $year,
    int $month,
    array $avail,
    DateTimeImmutable $today,
    ?string $selectedDate = null,
    ?callable $linkFor = null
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
            $isBlocked = $info !== null && $info['blocked_reason'] !== null;
            $hasApproved = $info !== null && !empty($info['approved']);
            $hasPending = $info !== null && ($info['pending_count'] ?? 0) > 0;

            $stateClass = $isPast ? 'day--past'
                : ($isBlocked ? 'day--blocked'
                : ($hasApproved ? 'day--reserved'
                : ($hasPending ? 'day--pending' : 'day--open')));
            $selectedClass = ($selectedDate !== null && $cellDate === $selectedDate) ? ' day--selected' : '';

            [$tag, $tagClass] = $isBlocked ? ['Closed', 't-blocked']
                : ($hasApproved ? ['Reserved', 't-reserved']
                : ($hasPending ? [$info['pending_count'] . ' pending', 't-pending'] : [null, '']));

            $titleBits = [];
            if ($isBlocked) {
                $titleBits[] = 'Closed' . ($info['blocked_reason'] !== '' ? ': ' . $info['blocked_reason'] : '');
            }
            foreach (($info['approved'] ?? []) as $ap) {
                $titleBits[] = 'Approved ' . $ap['start'] . '–' . $ap['end'];
            }
            if ($hasPending) {
                $titleBits[] = $info['pending_count'] . ' pending request(s)';
            }
            $title = implode(' · ', $titleBits);

            $href = ($linkFor !== null && !$isPast && !$isBlocked) ? $linkFor($cellDate) : null;
            $titleAttr = $title !== '' ? ' title="' . esc($title) . '"' : '';
            ?>
            <?php if ($href !== null): ?>
                <a class="cal-cell <?= $stateClass . $selectedClass ?>" href="<?= esc($href) ?>"<?= $titleAttr ?>>
                    <span class="num"><?= $dayNum ?></span>
                    <?php if ($tag !== null): ?><span class="cal-tag <?= $tagClass ?>"><?= esc($tag) ?></span><?php endif; ?>
                </a>
            <?php else: ?>
                <div class="cal-cell <?= $stateClass . $selectedClass ?>"<?= $titleAttr ?>>
                    <span class="num"><?= $dayNum ?></span>
                    <?php if ($tag !== null): ?><span class="cal-tag <?= $tagClass ?>"><?= esc($tag) ?></span><?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php
    return ob_get_clean();
}
