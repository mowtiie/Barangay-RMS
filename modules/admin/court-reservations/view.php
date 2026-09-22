<?php
/**
 * =====================================================================
 * COURT RESERVATION  ONE REQUEST  modules/admin/court-reservations/view.php
 * =====================================================================
 * The detail page for a single reservation, opened from the queue's
 * "Open" toolbar button (the queue is now a checkbox-select list  the
 * per-row Approve / Reject buttons moved HERE).
 *
 * Approve / Reject still POST to controller.php?action=approve|reject
 * exactly as before  the transaction-safe overlap re-check, the SMS
 * notification, and the audit line are all unchanged; this page only
 * moves where the two buttons live.
 *
 * Role: same as the queue  court_reservations.view to open it,
 * court_reservations.decide (checked again in the controller) to act.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';

require_permission('court_reservations.view');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect(BASE_URL . '/modules/admin/court-reservations/index.php', 'No reservation selected.', 'error');
}

$stmt = $pdo->prepare(
    "SELECT cr.*, rr.firstname, rr.midname, rr.lastname, rr.contact_no, rr.email
     FROM court_reservations cr
     JOIN resident_records rr ON cr.resident_id = rr.id
     WHERE cr.id = ?"
);
$stmt->execute([$id]);
$res = $stmt->fetch();

if (!$res) {
    redirect(BASE_URL . '/modules/admin/court-reservations/index.php', 'Reservation not found.', 'error');
}

$requester = trim($res['firstname'] . ' ' . ($res['midname'] ? $res['midname'] . ' ' : '') . $res['lastname']);
$is_pending = $res['status'] === COURT_STATUS_PENDING;
$can_decide = has_permission('court_reservations.decide');
$blocked_reason = $is_pending ? court_blocked_reason($pdo, $res['reservation_date']) : null;

$message = get_message();
$flash = get_form_errors();
$errors = $flash['errors'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservation #<?= (int) $res['id'] ?>  Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .detail-list { display:grid; grid-template-columns:max-content 1fr; gap:var(--spacing-8) var(--spacing-24); margin:0; }
        .detail-list dt { font-weight:var(--font-weight-bold); color:var(--color-text-light); }
        .detail-list dd { margin:0; }
        .badge { color:#fff; padding:4px 10px; border-radius:4px; font-size:12px; font-weight:bold; display:inline-block; }
        .decide-row { margin-top:var(--spacing-24); max-width:560px; }
        .decide-row textarea { width:100%; margin-bottom:var(--spacing-16); }
        .decide-actions { display:flex; gap:var(--spacing-16); }
    </style>
</head>
<body>
    <div class="admin-container">
        <header class="navbar">
            <div class="navbar-brand">Barangay RMS</div>
            <nav class="navbar-menu">
                <?php render_staff_notification_bell(); ?>
                <a href="<?= esc(BASE_URL) ?>/modules/admin/profile/index.php" class="navbar-identity<?= empty($_SESSION['profile_pic']) ? '' : ' navbar-identity--has-photo' ?>"><?= staff_navbar_avatar_html() . esc($_SESSION['username']) ?></a>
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
                <p><a href="index.php" class="back-link">&larr; Back to queue</a></p>
                <div class="page-header">
                    <h1>Reservation #<?= (int) $res['id'] ?></h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error"><ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <div class="section">
                    <dl class="detail-list">
                        <dt>Requester</dt>
                        <dd><?= esc($requester) ?></dd>

                        <dt>Contact</dt>
                        <dd><?= esc($res['contact_no'] ?: '') ?><?= $res['email'] ? ' · ' . esc($res['email']) : '' ?></dd>

                        <dt>Date</dt>
                        <dd><?= esc(format_date($res['reservation_date'], 'l, M j, Y')) ?></dd>

                        <dt>Time</dt>
                        <dd><?= esc(date('g:i A', strtotime($res['time_start']))) ?> &ndash; <?= esc(date('g:i A', strtotime($res['time_end']))) ?></dd>

                        <dt>Purpose</dt>
                        <dd><?= nl2br(esc($res['purpose'])) ?></dd>

                        <dt>Requested on</dt>
                        <dd><?= esc(format_date($res['date_created'], 'M j, Y g:i A')) ?></dd>

                        <dt>Status</dt>
                        <dd><span class="badge" style="background-color:<?= court_status_badge_color($res['status']) ?>;"><?= esc($res['status']) ?></span></dd>

                        <?php if ($res['status'] === COURT_STATUS_REJECTED && $res['rejection_reason']): ?>
                            <dt>Rejection reason</dt>
                            <dd><?= nl2br(esc($res['rejection_reason'])) ?></dd>
                        <?php endif; ?>
                    </dl>

                    <?php if (!$is_pending): ?>
                        <p class="text-muted mt-24">This request has already been decided  nothing more to do here.</p>
                    <?php elseif (!$can_decide): ?>
                        <p class="text-muted mt-24">You don't have permission to approve or reject reservations.</p>
                    <?php else: ?>
                        <?php if ($blocked_reason !== null): ?>
                            <div class="alert alert-error mt-24">
                                That date is now blocked<?= $blocked_reason !== '' ? ' (' . esc($blocked_reason) . ')' : '' ?>.
                                Reject this request, or remove the block first.
                            </div>
                        <?php endif; ?>
                        <div class="decide-row">
                            <div class="form-group">
                                <label for="reason">Rejection reason</label>
                                <p class="text-muted"><small>Only needed if rejecting — the resident sees this.</small></p>
                                <textarea id="reason" name="reason" form="reject-form" rows="3" class="form-input" required></textarea>
                            </div>
                            <div class="decide-actions">
                                <form method="post" action="controller.php?action=approve">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="btn btn-primary"
                                            data-confirm="Approve <?= esc($requester) ?>'s reservation for <?= esc(format_date($res['reservation_date'], 'M j, Y')) ?>?">
                                        Approve
                                    </button>
                                </form>
                                <form id="reject-form" method="post" action="controller.php?action=reject">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="btn btn-danger">Reject reservation</button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
