<?php
/**
 * =====================================================================
 * COURT RESERVATIONS  STAFF LIST  modules/admin/court-reservations/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.4, staff side. Two things on one page:
 *   1. The reservation list, upcoming confirmed first (2026-10 revision:
 *      no approval queue; open one in view.php to reschedule / cancel /
 *      record a refund  docs/plans/COURT_REVISION_PLAN.md).
 *   2. A READ-ONLY month calendar (same colour coding as the resident
 *      booking view  shared via court_render_calendar()).
 *
 * Access: require_permission('court_reservations.view'); by default
 * Barangay Chairman + Barangay Secretary (the System Administrator is
 * IT-only and has no access). Not BHW.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';

require_permission('court_reservations.view');

court_expire_stale_pending_payments($pdo); // no cron  keep the calendar/queue fresh on every load

// --- reservation list -------------------------------------------------
// 2026-10 revision (docs/plans/COURT_REVISION_PLAN.md §3.2): no approval queue.
// The default view is UPCOMING confirmed reservations (soonest first)
// the ones staff might need to reschedule or cancel. 'Confirmed' includes
// past ones; Pending Payment shows in-flight checkouts; Cancelled /
// Expired / Rejected (legacy) are history. Refund status and a single
// date (the Blocked Dates page links here with ?date=) are extra filters.
$status_options = [
    'Upcoming'                   => 'Upcoming',
    COURT_STATUS_CONFIRMED       => 'Confirmed (incl. past)',
    COURT_STATUS_PENDING_PAYMENT => 'Pending Payment',
    COURT_STATUS_CANCELLED       => 'Cancelled',
    COURT_STATUS_EXPIRED         => 'Expired',
    COURT_STATUS_REJECTED        => 'Rejected (before 2026-10)',
    'All'                        => 'All statuses',
];
$status_filter = (string) ($_GET['status'] ?? 'Upcoming');
if (!isset($status_options[$status_filter])) {
    $status_filter = 'Upcoming';
}

$refund_options = ['' => 'Any', COURT_REFUND_DUE => 'Refund due', COURT_REFUND_REFUNDED => 'Refunded'];
$refund_filter = (string) ($_GET['refund'] ?? '');
if (!isset($refund_options[$refund_filter])) {
    $refund_filter = '';
}

$date_filter = (string) ($_GET['date'] ?? '');
$date_obj = DateTimeImmutable::createFromFormat('Y-m-d', $date_filter);
if (!$date_obj || $date_obj->format('Y-m-d') !== $date_filter) {
    $date_filter = '';
}

// The Status column only matters once the list mixes statuses.
$show_status_col = $status_filter === 'All' || $status_filter === COURT_STATUS_CANCELLED
    || $status_filter === COURT_STATUS_EXPIRED || $refund_filter !== '';

// Search by ref_code or resident name  the "someone's at the counter,
// find their booking" lookup this page previously had no way to do
// (status filter + pagination only). Same LIKE-on-a-few-columns shape as
// document-requests/index.php's search.
$search = trim($_GET['q'] ?? '');

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$res_where = '1=1';
$res_params = [];
if ($status_filter === 'Upcoming') {
    $res_where .= ' AND cr.status = ? AND cr.time_end >= NOW()';
    $res_params[] = COURT_STATUS_CONFIRMED;
} elseif ($status_filter !== 'All') {
    $res_where .= ' AND cr.status = ?';
    $res_params[] = $status_filter;
}
if ($refund_filter !== '') {
    $res_where .= ' AND cr.refund_status = ?';
    $res_params[] = $refund_filter;
}
if ($date_filter !== '') {
    $res_where .= ' AND cr.reservation_date = ?';
    $res_params[] = $date_filter;
}
if ($search !== '') {
    $res_where .= ' AND (cr.ref_code LIKE ? OR rr.firstname LIKE ? OR rr.midname LIKE ? OR rr.lastname LIKE ?)';
    $like = '%' . $search . '%';
    $res_params[] = $like;
    $res_params[] = $like;
    $res_params[] = $like;
    $res_params[] = $like;
}

$count_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM court_reservations cr
     JOIN resident_records rr ON cr.resident_id = rr.id
     WHERE $res_where"
);
$count_stmt->execute($res_params);
$total = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

// Column sort. Default: Upcoming shows the soonest booking first; the
// history views show the most recent first.
// See resolve_sort() / sort_th() in includes/list-controls.php.
$sort = resolve_sort([
    'first'     => 'rr.firstname',
    'middle'    => 'rr.midname',
    'last'      => 'rr.lastname',
    'date'      => ['cr.reservation_date', 'cr.time_start'],
    'time'      => 'cr.time_start',
    'purpose'   => 'cr.purpose',
    'status'    => 'cr.status',
    'requested' => 'cr.date_created',
], 'date', $status_filter === 'Upcoming' ? 'asc' : 'desc', 'cr.id');

$list_stmt = $pdo->prepare(
    "SELECT cr.id, cr.resident_id, cr.purpose, cr.reservation_date, cr.time_start, cr.time_end,
            cr.date_created, cr.status, cr.rejection_reason, cr.refund_status,
            rr.firstname, rr.midname, rr.lastname,
            EXISTS(SELECT 1 FROM court_reservation_transactions crt WHERE crt.reservation_id = cr.id) AS is_paid
     FROM court_reservations cr
     JOIN resident_records rr ON cr.resident_id = rr.id
     WHERE $res_where
     {$sort['sql']}
     LIMIT ? OFFSET ?"
);
$bind = 1;
foreach ($res_params as $v) {
    $list_stmt->bindValue($bind++, $v, PDO::PARAM_STR);
}
$list_stmt->bindValue($bind++, $per_page, PDO::PARAM_INT);
$list_stmt->bindValue($bind++, $offset, PDO::PARAM_INT);
$list_stmt->execute();
$reservations = $list_stmt->fetchAll();

// Refunds owed (cancelled by the barangay, or paid after the slot was
// gone). Shown whatever the current filter, like the staff bell.
$refund_due_count = (int) $pdo->query(
    "SELECT COUNT(*) FROM court_reservations WHERE refund_status = 'Due'"
)->fetchColumn();

$today = new DateTimeImmutable('today');

// --- read-only calendar ---------------------------------------------------
$currentMonth = $today->format('Y-m');
$maxMonth = $today->modify('+' . court_booking_horizon_days() . ' days')->format('Y-m');

$ym = (string) ($_GET['ym'] ?? $currentMonth);
if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
    $ym = $currentMonth;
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
$avail = court_month_availability($pdo, $year, $month);

$message = get_message();
$flash = get_form_errors();
$errors = $flash['errors'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Court Reservations | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <?= court_calendar_styles() ?>
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php render_admin_navbar(); ?>

        <div class="admin-layout">
            <?php render_admin_sidebar('court_reservations'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Court Reservations</h1>
                    <p class="text-muted">Reservations are confirmed automatically when the resident pays. Select one and click Manage to reschedule or cancel it if the court can't be used, and record refunds.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error"><ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <?php if ($refund_due_count > 0): ?>
                    <div class="alert alert-error">
                        <?= $refund_due_count ?> refund<?= $refund_due_count === 1 ? ' is' : 's are' ?> owed to residents.
                        <a href="index.php?<?= esc(http_build_query(['status' => 'All', 'refund' => COURT_REFUND_DUE])) ?>">Show <?= $refund_due_count === 1 ? 'it' : 'them' ?></a>,
                        then mark each one refunded once it has been paid back.
                    </div>
                <?php endif; ?>

                <div class="toolbar-actions" style="justify-content:flex-end; margin-bottom:var(--spacing-8);">
                    <a href="blocked-dates.php" class="btn btn-primary">Manage Blocked Dates</a>
                </div>

                <?php render_filter_bar([
                    'search'  => [
                        'value'       => $search,
                        'placeholder' => 'Search reference code or resident name…',
                        'label'       => 'Search court reservations',
                    ],
                    'filters' => [
                        [
                            'name'    => 'status',
                            'chip'    => 'Status',
                            'value'   => $status_filter,
                            'default' => 'Upcoming',
                            'options' => $status_options,
                        ],
                        [
                            'name'    => 'refund',
                            'chip'    => 'Refund',
                            'value'   => $refund_filter,
                            'default' => '',
                            'options' => $refund_options,
                        ],
                        [
                            'name'    => 'date',
                            'chip'    => 'Date',
                            'value'   => $date_filter,
                            'default' => '',
                            'options' => ['' => 'Any date'] + ($date_filter !== '' ? [$date_filter => format_date($date_filter, 'M j, Y')] : []),
                        ],
                    ],
                ]); ?>

                <?php render_list_toolbar([
                    'single' => [
                        ['label' => 'Manage', 'href' => 'view.php?id={id}', 'class' => 'btn-primary'],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('first', 'First Name', $sort) ?>
                                <?= sort_th('middle', 'Middle Name', $sort) ?>
                                <?= sort_th('last', 'Last Name', $sort) ?>
                                <?= sort_th('date', 'Date', $sort) ?>
                                <?= sort_th('time', 'Time', $sort) ?>
                                <?= sort_th('purpose', 'Purpose', $sort) ?>
                                <?php if ($show_status_col): ?><?= sort_th('status', 'Status', $sort) ?><?php endif; ?>
                                <?= sort_th('requested', 'Requested', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reservations)): ?>
                                <tr><td colspan="<?= $show_status_col ? 9 : 8 ?>" class="text-center">No reservations found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($reservations as $r): ?>
                                <tr>
                                    <?= render_select_td((int) $r['id']) ?>
                                    <td><?= esc($r['firstname']) ?></td>
                                    <td><?= esc($r['midname'] ?? '') ?></td>
                                    <td><?= esc($r['lastname']) ?></td>
                                    <td><?= esc(format_date($r['reservation_date'], 'M d, Y')) ?><br><span class="text-muted"><?= esc(format_date($r['reservation_date'], 'l')) ?></span></td>
                                    <td><?= esc(date('g:i A', strtotime($r['time_start']))) ?> &ndash; <?= esc(date('g:i A', strtotime($r['time_end']))) ?></td>
                                    <td><?= nl2br(esc(mb_strimwidth((string) $r['purpose'], 0, 140, '…'))) ?></td>
                                    <?php if ($show_status_col): ?>
                                        <td>
                                            <span class="badge" style="background-color:<?= court_status_badge_color($r['status']) ?>;"><?= esc($r['status']) ?></span>
                                            <?php if ($r['refund_status'] === COURT_REFUND_DUE): ?>
                                                <span class="badge" style="background-color:var(--color-danger);">Refund due</span>
                                            <?php elseif ($r['refund_status'] === COURT_REFUND_REFUNDED): ?>
                                                <span class="badge" style="background-color:var(--color-text-light);">Refunded</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td><?= esc(format_date($r['date_created'], 'M d, Y')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="text-center mt-24">
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <?php
                            $query = ['page' => $p];
                            if ($status_filter !== 'Upcoming') {
                                $query['status'] = $status_filter;
                            }
                            if ($refund_filter !== '') {
                                $query['refund'] = $refund_filter;
                            }
                            if ($date_filter !== '') {
                                $query['date'] = $date_filter;
                            }
                            if ($search !== '') {
                                $query['q'] = $search;
                            }
                            if (isset($_GET['sort'])) {
                                $query['sort'] = $sort['key'];
                                $query['dir'] = $sort['dir'];
                            }
                            ?>
                            <?php if ($p === $page): ?>
                                <strong class="btn btn-secondary" style="cursor:default;"><?= $p ?></strong>
                            <?php else: ?>
                                <a href="index.php?<?= esc(http_build_query($query)) ?>" class="btn btn-secondary"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

                <div class="cal-wrap" style="margin-top:var(--spacing-32);">
                    <div class="cal-head">
                        <?php if ($showPrev): ?>
                            <a class="btn btn-secondary" href="?ym=<?= esc($prevYm) ?>">&larr; Prev</a>
                        <?php else: ?>
                            <span class="btn btn-secondary" style="opacity:.4;cursor:default;">&larr; Prev</span>
                        <?php endif; ?>
                        <h2><?= esc($viewDate->format('F Y')) ?></h2>
                        <?php if ($showNext): ?>
                            <a class="btn btn-secondary" href="?ym=<?= esc($nextYm) ?>">Next &rarr;</a>
                        <?php else: ?>
                            <span class="btn btn-secondary" style="opacity:.4;cursor:default;">Next &rarr;</span>
                        <?php endif; ?>
                    </div>

                    <?= court_render_calendar($year, $month, $avail, $today) ?>
                    <?= court_calendar_legend() ?>
                    <p class="text-muted" style="text-align:center;">Read-only overview. Hover a day for details; select a reservation in the list above and click Manage to change it.</p>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
