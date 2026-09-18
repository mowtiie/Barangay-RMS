<?php
/**
 * =====================================================================
 * BLOCKED COURT DATES — modules/admin/court-reservations/blocked-dates.php
 * =====================================================================
 * MODULE_SPEC.md 1.1.4 — the "dates blocked for barangay events/
 * holidays" the calendar shows as unavailable, separate from dates that
 * simply have a booking. Small add/remove CRUD over court_blocked_dates
 * (added in Phase 8A). Add + remove both POST to
 * controller.php?action=block|unblock, same as every other admin module.
 *
 * Role: System Administrator + Barangay Secretary.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/court-reservations.php';

require_permission('court_reservations.blocked_dates');

$blocked = $pdo->query(
    "SELECT b.id, b.blocked_date, b.reason, b.date_added,
            u.fname, u.lname,
            (SELECT COUNT(*) FROM court_reservations cr
              WHERE cr.reservation_date = b.blocked_date AND cr.status IN ('Pending','Approved')) AS reservation_count
     FROM court_blocked_dates b
     LEFT JOIN users u ON b.added_by = u.id
     ORDER BY b.blocked_date ASC"
)->fetchAll();

$today = (new DateTimeImmutable('today'))->format('Y-m-d');

$message = get_message();
$flash = get_form_errors();
$errors = $flash['errors'];
$old = $flash['old'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blocked Court Dates — Barangay Balibago RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        .past-row td { color: var(--color-text-light); }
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
                <p><a href="index.php" class="back-link">&larr; Back to reservations</a></p>
                <div class="page-header">
                    <h1>Blocked Court Dates</h1>
                </div>
                <p class="text-muted">Close the court for a barangay event or holiday. Residents can't request a booking on a blocked date, and it shows red on the calendar.</p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
                <?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error"><ul><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <div class="card" style="margin-bottom:var(--spacing-24);">
                    <div class="card-header"><h2>Block a date</h2></div>
                    <div class="card-body">
                        <form method="post" action="controller.php?action=block">
                            <?= csrf_input() ?>
                            <div class="form-row" style="display:flex; gap:var(--spacing-16); flex-wrap:wrap; align-items:flex-end;">
                                <div class="form-group" style="min-width:180px;">
                                    <label for="blocked_date">Date *</label>
                                    <input type="date" id="blocked_date" name="blocked_date" class="form-input" required
                                           min="<?= esc($today) ?>" value="<?= esc($old['blocked_date'] ?? '') ?>">
                                </div>
                                <div class="form-group" style="flex:1; min-width:220px;">
                                    <label for="reason">Reason</label>
                                    <input type="text" id="reason" name="reason" class="form-input" maxlength="255"
                                           placeholder="e.g. Barangay Fiesta, Independence Day" value="<?= esc($old['reason'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <button type="submit" class="btn btn-primary">Block Date</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <?php render_list_toolbar([
                    'bulk' => [
                        [
                            'label'       => 'Remove',
                            'form_action' => 'controller.php?action=bulk_unblock',
                            'noun'        => 'blocked date',
                            'verb'        => 'Remove',
                        ],
                    ],
                ]); ?>

                <div class="table-container">
                    <table class="table-striped" data-selectable>
                        <thead>
                            <tr>
                                <?= render_select_th() ?>
                                <th>Date</th>
                                <th>Reason</th>
                                <th>Reservations that day</th>
                                <th>Blocked by</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($blocked)): ?>
                                <tr><td colspan="5" class="text-center">No blocked dates. The calendar is open except where residents have bookings.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($blocked as $b): ?>
                                <?php $isPast = $b['blocked_date'] < $today; ?>
                                <tr class="<?= $isPast ? 'past-row' : '' ?>">
                                    <?= render_select_td((int) $b['id']) ?>
                                    <td>
                                        <?= esc(format_date($b['blocked_date'], 'M d, Y')) ?>
                                        <span class="text-muted">(<?= esc(format_date($b['blocked_date'], 'l')) ?>)</span>
                                        <?php if ($isPast): ?><span class="text-muted"> — past</span><?php endif; ?>
                                    </td>
                                    <td><?= esc($b['reason'] ?? '—') ?></td>
                                    <td><?= (int) $b['reservation_count'] > 0
                                            ? '<strong>' . (int) $b['reservation_count'] . '</strong>'
                                            : '0' ?></td>
                                    <td><?= esc(trim(($b['fname'] ?? '') . ' ' . ($b['lname'] ?? '')) ?: 'Unknown') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
