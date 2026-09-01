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

require_role([ROLE_ADMIN, ROLE_SECRETARY]);

// --- pending queue -----------------------------------------------------
$pending = $pdo->query(
    "SELECT cr.id, cr.resident_id, cr.purpose, cr.reservation_date, cr.time_start, cr.time_end, cr.date_created,
            rr.firstname, rr.midname, rr.lastname
     FROM court_reservations cr
     JOIN resident_records rr ON cr.resident_id = rr.id
     WHERE cr.status = 'Pending'
     ORDER BY cr.reservation_date ASC, cr.time_start ASC"
)->fetchAll();

$today = new DateTimeImmutable('today');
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
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <?= court_calendar_styles() ?>
    <style>
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .summary-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:var(--spacing-16); margin-bottom:var(--spacing-24); }
        .summary-card { background:var(--color-white); padding:var(--spacing-16) var(--spacing-24); border-radius:var(--border-radius-lg); box-shadow:var(--shadow-sm); }
        .summary-card h3 { font-size:var(--font-size-small); color:var(--color-text-light); text-transform:uppercase; margin-bottom:var(--spacing-8); }
        .summary-card .value { font-size:var(--font-size-2xl); font-weight:var(--font-weight-bold); }
        .row-actions form { display:inline; }
        details.reject-inline { margin-top:6px; }
        details.reject-inline > summary { cursor:pointer; color:var(--color-danger); font-weight:var(--font-weight-medium); font-size:var(--font-size-small); list-style:none; }
        details.reject-inline > summary::-webkit-details-marker { display:none; }
        details.reject-inline textarea { width:100%; margin:6px 0; }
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
            <nav class="sidebar">
                <ul class="sidebar-menu">
                    <li><a href="<?= esc(BASE_URL) ?>/modules/admin/dashboard.php">Dashboard</a></li>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/residents/index.php">Resident Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/resident-verification/index.php">Resident Verification</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY, ROLE_BHW], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/survey-review/index.php">Survey Review</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/officials/index.php">Officials & Staff</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/households/index.php">Household Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/blotters/index.php">Blotter Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/document-requests/index.php">Document Requests</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_SECRETARY], true)): ?>
                        <li><a href="index.php" class="active">Court Reservations</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/announcements/index.php">Announcements</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/users/index.php">System Users</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/revenue/index.php">Revenue Records</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/reports/index.php">Reports</a></li>
                    <?php endif; ?>
                    <?php if (in_array($_SESSION['user_access'], [ROLE_ADMIN, ROLE_CHAIRMAN], true)): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/activity-logs/index.php">Activity Logs</a></li>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_access'] === ROLE_ADMIN): ?>
                        <li><a href="<?= esc(BASE_URL) ?>/modules/admin/utilities/backup-restore.php">Backup & Restore</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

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
                    <div class="summary-card"><h3>Pending requests</h3><div class="value"><?= count($pending) ?></div></div>
                    <div class="summary-card"><h3>Upcoming approved</h3><div class="value"><?= $upcoming_approved ?></div></div>
                    <div class="summary-card"><h3>Blocked dates ahead</h3><div class="value"><?= $blocked_upcoming ?></div></div>
                </div>

                <div class="toolbar">
                    <h2 style="margin:0;">Pending requests</h2>
                    <div class="toolbar-actions">
                        <a href="blocked-dates.php" class="btn btn-secondary">Manage Blocked Dates</a>
                    </div>
                </div>

                <div class="table-container">
                    <table class="table-striped">
                        <thead>
                            <tr>
                                <th>Requester</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Purpose</th>
                                <th>Requested</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pending)): ?>
                                <tr><td colspan="6" class="text-center">No pending reservation requests.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($pending as $r): ?>
                                <tr>
                                    <td><?= esc(trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname'])) ?></td>
                                    <td><?= esc(format_date($r['reservation_date'], 'M d, Y')) ?><br><span class="text-muted"><?= esc(format_date($r['reservation_date'], 'l')) ?></span></td>
                                    <td><?= esc(date('g:i A', strtotime($r['time_start']))) ?> &ndash; <?= esc(date('g:i A', strtotime($r['time_end']))) ?></td>
                                    <td><?= nl2br(esc(mb_strimwidth((string) $r['purpose'], 0, 140, '…'))) ?></td>
                                    <td><?= esc(format_date($r['date_created'], 'M d, Y')) ?></td>
                                    <td class="row-actions">
                                        <form method="post" action="controller.php?action=approve">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                            <button type="submit" class="btn btn-primary">Approve</button>
                                        </form>
                                        <details class="reject-inline">
                                            <summary>Reject…</summary>
                                            <form method="post" action="controller.php?action=reject">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                                <textarea name="reason" rows="2" class="form-input" placeholder="Reason — the resident will see this" required></textarea>
                                                <button type="submit" class="btn btn-danger">Confirm rejection</button>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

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
