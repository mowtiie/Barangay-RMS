<?php
/**
 * =====================================================================
 * COURT RESERVATIONS — STAFF QUEUE — modules/admin/court-reservations/index.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.4, staff side (Phase 8B). Two things on one page:
 *   1. Every Pending reservation, oldest date first, with Approve /
 *      Reject actions.
 *   2. A READ-ONLY month calendar (same colour coding as the resident
 *      booking view — shared via court_render_calendar()) so staff see
 *      the whole picture before approving.
 *
 * Role: System Administrator + Barangay Secretary (per the Phase 8B
 * spec). Not Chairman — matches how the other e-service staff queues
 * (Document Requests is Admin/Chairman/Secretary, but this one the spec
 * pins to Admin+Secretary; kept as written). Not BHW.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';

require_permission('court_reservations.view');

// --- reservation list -------------------------------------------------
// Status filter. Defaults to Pending (the queue that needs a decision);
// Approved / Rejected / All are the decision history, one dropdown away.
$status_options = ['Pending', 'Approved', 'Rejected', 'All'];
$status_filter = $_GET['status'] ?? 'Pending';
if (!in_array($status_filter, $status_options, true)) {
    $status_filter = 'Pending';
}

// The Status column only matters once the list mixes statuses. In the
// default "Pending" queue every row is Pending, so drop the column there.
$show_status_col = $status_filter !== 'Pending';

$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = ITEMS_PER_PAGE;
$offset = ($page - 1) * $per_page;

$res_where = '1=1';
$res_params = [];
if ($status_filter !== 'All') {
    $res_where = 'cr.status = ?';
    $res_params[] = $status_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM court_reservations cr WHERE $res_where");
$count_stmt->execute($res_params);
$total = (int) $count_stmt->fetchColumn();
$total_pages = max(1, (int) ceil($total / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

// Column sort. Default: the Pending queue shows the soonest booking
// first (act before the date passes); the history views show the most
// recent first — so the default direction follows the status filter.
// See resolve_sort() / sort_th() in includes/list-controls.php.
$sort = resolve_sort([
    'requester' => ['rr.lastname', 'rr.firstname'],
    'date'      => ['cr.reservation_date', 'cr.time_start'],
    'time'      => 'cr.time_start',
    'purpose'   => 'cr.purpose',
    'status'    => 'cr.status',
    'requested' => 'cr.date_created',
], 'date', $status_filter === 'Pending' ? 'asc' : 'desc', 'cr.id');

$list_stmt = $pdo->prepare(
    "SELECT cr.id, cr.resident_id, cr.purpose, cr.reservation_date, cr.time_start, cr.time_end,
            cr.date_created, cr.status, cr.rejection_reason,
            rr.firstname, rr.midname, rr.lastname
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

$today = new DateTimeImmutable('today');
$pending_count = (int) $pdo->query(
    "SELECT COUNT(*) FROM court_reservations WHERE status = 'Pending'"
)->fetchColumn();
$upcoming_approved = (int) $pdo->query(
    "SELECT COUNT(*) FROM court_reservations WHERE status = 'Approved' AND reservation_date >= CURDATE()"
)->fetchColumn();
$blocked_upcoming = (int) $pdo->query(
    "SELECT COUNT(*) FROM court_blocked_dates WHERE blocked_date >= CURDATE()"
)->fetchColumn();

// --- read-only calendar ---------------------------------------------------
$currentMonth = $today->format('Y-m');
$maxMonth = $today->modify('+' . COURT_BOOKING_HORIZON_DAYS . ' days')->format('Y-m');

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
    <title>Court Reservations — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <?= court_calendar_styles() ?>
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .summary-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:var(--spacing-16); margin-bottom:var(--spacing-24); }
        .summary-card { background:var(--color-surface); padding:var(--spacing-16) var(--spacing-24); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm); }
        .summary-card h3 { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:var(--spacing-8); }
        .summary-card .value { font-size:var(--font-size-2xl); font-weight:var(--font-weight-bold); }
    </style>
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <span><?= esc($_SESSION['username']) ?></span>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php?logout=1">Log out</a>
            </nav>
            <button class="hamburger" aria-label="Toggle menu">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </header>

        <div class="admin-layout">
            <?php render_admin_sidebar('court_reservations'); ?>

            <div class="main-content">
                <div class="page-header">
                    <h1>Court Reservations</h1>
                    <p class="text-muted">Approve or reject resident booking requests, and see the full court calendar.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error"><ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <div class="summary-grid">
                    <div class="summary-card"><h3>Pending requests</h3><div class="value"><?= $pending_count ?></div></div>
                    <div class="summary-card"><h3>Upcoming approved</h3><div class="value"><?= $upcoming_approved ?></div></div>
                    <div class="summary-card"><h3>Blocked dates ahead</h3><div class="value"><?= $blocked_upcoming ?></div></div>
                </div>

                <div class="toolbar">
                    <form method="get" action="index.php" class="list-toolbar">
                        <span class="list-toolbar__label">Show</span>
                        <select name="status" class="form-select" data-autosubmit aria-label="Reservation status">
                            <?php foreach ($status_options as $opt): ?>
                                <option value="<?= esc($opt) ?>" <?= $status_filter === $opt ? 'selected' : '' ?>>
                                    <?= $opt === 'All' ? 'All statuses' : esc($opt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="btn btn-secondary">Apply</button></noscript>
                        <?php if ($status_filter !== 'Pending'): ?>
                            <a href="index.php" class="btn btn-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                    <div class="toolbar-actions">
                        <a href="blocked-dates.php" class="btn btn-secondary">Manage Blocked Dates</a>
                    </div>
                </div>

                <?php render_list_toolbar([
                    'single' => [
                        ['label' => 'Open', 'href' => 'view.php?id={id}', 'class' => 'btn-primary'],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <?= sort_th('requester', 'Requester', $sort) ?>
                                <?= sort_th('date', 'Date', $sort) ?>
                                <?= sort_th('time', 'Time', $sort) ?>
                                <?= sort_th('purpose', 'Purpose', $sort) ?>
                                <?php if ($show_status_col): ?><?= sort_th('status', 'Status', $sort) ?><?php endif; ?>
                                <?= sort_th('requested', 'Requested', $sort, 'desc') ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reservations)): ?>
                                <tr><td colspan="<?= $show_status_col ? 7 : 6 ?>" class="text-center">No <?= $status_filter === 'All' ? '' : strtolower($status_filter) . ' ' ?>reservations found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($reservations as $r): ?>
                                <tr>
                                    <?= render_select_td((int) $r['id']) ?>
                                    <td><?= esc(trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname'])) ?></td>
                                    <td><?= esc(format_date($r['reservation_date'], 'M d, Y')) ?><br><span class="text-muted"><?= esc(format_date($r['reservation_date'], 'l')) ?></span></td>
                                    <td><?= esc(date('g:i A', strtotime($r['time_start']))) ?> &ndash; <?= esc(date('g:i A', strtotime($r['time_end']))) ?></td>
                                    <td><?= nl2br(esc(mb_strimwidth((string) $r['purpose'], 0, 140, '…'))) ?></td>
                                    <?php if ($show_status_col): ?>
                                        <td><span class="badge" style="background-color:<?= court_status_badge_color($r['status']) ?>;"><?= esc($r['status']) ?></span></td>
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
                            if ($status_filter !== 'Pending') {
                                $query['status'] = $status_filter;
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
                    <p class="text-muted" style="text-align:center;">Read-only overview — hover a day for details. Approvals happen from the queue above.</p>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
