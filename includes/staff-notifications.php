<?php
/**
 * The staff navbar bell: a QUEUE-DEPTH indicator (what is outstanding right now), not a "new since you
 * looked" feed. Each count uses the same WHERE as the module's own list page, so the badge and the
 * page it links to cannot disagree. No tables and no per-user "seen" tracking.
 * - Counts only, never names (no PII on this surface); "View all" goes to the queue page, which has
 *   its own permission gate.
 * - Reuses the resident bell's markup, CSS and JS (initNotificationBell() in assets/js/ui.js). That JS
 *   hides the badge number when opened; harmless here because the count is live and returns on the next
 *   page load.
 * - Opens once per login when something is pending ($_SESSION['staff_notif_popup_shown']).
 * - A section appears only if the user has the permission that gates its page; with none, the bell
 *   prints nothing. Sections: court refunds owed, resident registrations, the CBMR still to submit.
 *   Blotters are deliberately not one.
 * Required by init.php, so any page can call render_staff_notification_bell().
 */

require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/document-requests.php'; // DOCREQ_STATUS_* + docreq_status_id()

/**
 * What is waiting for the signed-in staff member, one number per queue, each with the same WHERE as the list
 * page it points to. Shared by the bell and the sidebar badges so the two cannot disagree. A queue the user has
 * no permission for stays 0.
 *
 * @return array{court_refunds:int, registrations:int, census:int, cbmr:int}
 */
function staff_queue_counts(PDO $pdo): array
{
    static $counts = null;
    if ($counts !== null) {
        return $counts;
    }

    $counts = ['court_refunds' => 0, 'registrations' => 0, 'census' => 0, 'cbmr' => 0];

    if (has_permission('court_reservations.manage')) {
        $counts['court_refunds'] = (int) $pdo->query("SELECT COUNT(*) FROM court_reservations WHERE refund_status = 'Due'")->fetchColumn();
    }
    if (has_permission('resident_verification.view')) {
        $counts['registrations'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM resident_records
             WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL"
        )->fetchColumn();
    }
    if (has_permission('survey_review.view')) {
        $counts['census'] = (int) $pdo->query("SELECT COUNT(*) FROM survey_submissions WHERE verification_status = 'Pending'")->fetchColumn();
    }
    if (has_permission('cbmr.edit')) {
        require_once __DIR__ . '/cbmr.php';
        $counts['cbmr'] = cbmr_pending_report($pdo) ? 1 : 0;
    }

    return $counts;
}

/**
 * Emit the bell + dropdown, or nothing at all if the current session
 * has permission to none of the three queues (Admin, BHW, or a resident
 *  resident pages never call this, but a role check would be cheap
 * insurance if one ever did).
 */
function render_staff_notification_bell(): void
{
    global $pdo;

    $sections = [];
    $counts = staff_queue_counts($pdo);

    // No Document Requests entry since the 2026-10 revision (Phase 5):
    // online requests are issued automatically, so there's no staff queue
    // to count (docs/plans/DOCREQ_REVISION_PLAN.md §13).

    // --- Court Reservations: refunds owed (2026-10 revision, bookings
    // confirm on payment, so there is no approval queue; what still needs
    // staff is paying back a cancelled reservation). Same filter as the
    // list page link: ?status=All&refund=Due. ----------------------------
    if (has_permission('court_reservations.manage')) {
        $sections[] = [
            'label' => 'Court Reservations',
            'href'  => '/modules/admin/court-reservations/index.php?status=All&refund=Due',
            'noun'  => ['refund owed', 'refunds owed'],
            'count' => $counts['court_refunds'],
        ];
    }

    // --- Resident Verification (Secretary/Chairman; same WHERE as
    // modules/admin/resident-verification/index.php). ----------------
    if (has_permission('resident_verification.view')) {
        $sections[] = [
            'label' => 'Resident Registrations',
            'href'  => '/modules/admin/resident-verification/index.php',
            'count' => $counts['registrations'],
        ];
    }

    // --- CBMR: the most recently ended quarter has no submitted report
    // (includes/cbmr.php). Only for staff who can enter it. ----------------
    if (has_permission('cbmr.edit')) {
        require_once __DIR__ . '/cbmr.php';
        $pending = cbmr_pending_report($pdo);
        $sections[] = [
            'label' => 'CBMR',
            'href'  => '/modules/admin/cbmr/index.php',
            'noun'  => $pending && $pending['overdue']
                ? ['quarterly report overdue', 'quarterly reports overdue']
                : ['quarterly report to submit', 'quarterly reports to submit'],
            'count' => $pending ? 1 : 0,
        ];
    }

    if (!$sections) {
        return;
    }

    $total = array_sum(array_column($sections, 'count'));

    // Auto-open once per login session, see the file header comment.
    // Only "spends" the one-time reveal once there's actually something
    // to show, so logging in to an empty queue doesn't burn it, the
    // popup still fires the first time a page load finds something
    // pending, even later in the same session.
    $auto_open = $total > 0 && empty($_SESSION['staff_notif_popup_shown']);
    if ($total > 0) {
        $_SESSION['staff_notif_popup_shown'] = true;
    }

    echo '<div class="notification-bell">' . "\n";
    echo '    <button type="button" class="bell-toggle" aria-label="Notifications">' . "\n";
    echo '        &#128276;' . "\n";
    if ($total > 0) {
        echo '        <span class="badge-count">' . ($total > 9 ? '9+' : $total) . '</span>' . "\n";
    }
    echo '    </button>' . "\n";
    echo '    <div class="notification-dropdown' . ($auto_open ? ' open' : '') . '">' . "\n";
    echo '        <div class="staff-notif-header">Pending Items</div>' . "\n";

    foreach ($sections as $section) {
        $href = esc(BASE_URL . $section['href']);
        $status_text = ($section['count'] === 0)
            ? 'All caught up'
            : ($section['count'] . ' ' . ($section['noun'] ?? ['awaiting action', 'awaiting action'])[$section['count'] === 1 ? 0 : 1]);

        echo '        <a href="' . $href . '" class="staff-notif-item">' . "\n";
        echo '            <div class="staff-notif-item__icon">' . "\n";

        // Map section label to nav_icon() key
        $icon_key = match ($section['label']) {
            'Document Requests'     => 'document_requests',
            'Court Reservations'    => 'court_reservations',
            'Resident Registrations' => 'resident_verification',
            'CBMR'      => 'reports',
            default                 => '',
        };
        if ($icon_key) {
            echo '                ' . nav_icon($icon_key) . "\n";
        }

        echo '            </div>' . "\n";
        echo '            <div class="staff-notif-item__content">' . "\n";
        echo '                <div class="staff-notif-item__title">' . esc($section['label']) . '</div>' . "\n";
        echo '                <div class="staff-notif-item__status">' . esc($status_text) . '</div>' . "\n";
        echo '            </div>' . "\n";

        if ($section['count'] > 0) {
            echo '            <div class="staff-notif-item__count">' . $section['count'] . '</div>' . "\n";
        }

        echo '        </a>' . "\n";
    }

    echo '    </div>' . "\n";
    echo '</div>' . "\n";
}
