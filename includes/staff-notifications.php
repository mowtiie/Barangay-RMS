<?php
/**
 * =====================================================================
 * STAFF NOTIFICATION BELL  includes/staff-notifications.php
 * =====================================================================
 * A navbar bell for the Barangay Chairman / Secretary showing how many
 * items are currently awaiting staff action across three queues:
 * Document Requests, Court Reservations, Resident Verification.
 *
 * This is a QUEUE-DEPTH indicator, not a "new since you last looked"
 * feed  the count always reflects what's outstanding right now,
 * computed with the exact same WHERE clause each module's own list page
 * already uses as its default filter (see the comment on each query
 * below), so the badge and the page it links to can never disagree. No
 * new tables, no per-user "seen" tracking, no schema changes.
 *
 * COUNTS ONLY, no individual entries: the dropdown used to list up to 5
 * residents by name per section, which put PII (names) in a UI surface
 * that didn't need it  the same reasoning that took names out of the
 * Audit Trail's log text. "View all" takes staff straight to the real
 * queue page, which already shows full detail with its own permission
 * gate.
 *
 * Reuses the resident portal's notification-bell markup/CSS/JS
 * (assets/css/components.css, initNotificationBell() in assets/js/ui.js)
 * completely unchanged  same .notification-bell / .bell-toggle /
 * .notification-dropdown / .badge-count classes, so the existing
 * open/close toggle just works with zero new JS. That JS also clears
 * the little badge number the moment the dropdown is opened (it was
 * written for the announcements "mark as seen" bell)  harmless here:
 * it only fades the red dot for the rest of THIS page view, not the
 * underlying count, and it comes back on the very next page load since
 * this is a live query, not a stored "seen" flag.
 *
 * AUTO-OPEN ONCE PER LOGIN: the first time this renders in a session
 * with something to show, the dropdown starts already `open`  the
 * closest thing to a pop-up without building a second component.
 * $_SESSION['staff_notif_popup_shown'] suppresses it for the rest of
 * the session; a fresh login clears the session, so it fires again next
 * time.
 *
 * Visibility per section mirrors the SAME require_permission() keys
 * that already gate each module's own index.php (document_requests.view
 * / court_reservations.view / resident_verification.view)  an Admin or
 * BHW, who can't open any of these three pages, gets no section for it,
 * and if that leaves nothing at all (true for both of those roles today)
 * the bell prints nothing. No role check is duplicated here; if the
 * 2.8.4 permission matrix changes who can see a module, this follows
 * automatically.
 *
 * Required centrally from includes/init.php (next to admin-sidebar.php),
 * so every page  admin or resident  can call
 * render_staff_notification_bell() with no extra require_once.
 * Blotters are deliberately NOT a section here: they're filed BY staff,
 * not submitted by residents, and there's no agreed notification need
 * for them yet (confirm before adding one).
 * =====================================================================
 */

require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/document-requests.php'; // DOCREQ_STATUS_* + docreq_status_id()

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

    // No Document Requests entry since the 2026-10 revision (Phase 5):
    // online requests are issued automatically, so there's no staff queue
    // to count (docs/plans/DOCREQ_REVISION_PLAN.md §13).

    // --- Court Reservations: refunds owed (2026-10 revision  bookings
    // confirm on payment, so there is no approval queue; what still needs
    // staff is paying back a cancelled reservation). Same filter as the
    // list page link: ?status=All&refund=Due. ----------------------------
    if (has_permission('court_reservations.manage')) {
        $count_stmt = $pdo->query("SELECT COUNT(*) FROM court_reservations WHERE refund_status = 'Due'");

        $sections[] = [
            'label' => 'Court Reservations',
            'href'  => '/modules/admin/court-reservations/index.php?status=All&refund=Due',
            'noun'  => ['refund owed', 'refunds owed'],
            'count' => (int) $count_stmt->fetchColumn(),
        ];
    }

    // --- Resident Verification (Secretary/Chairman; same WHERE as
    // modules/admin/resident-verification/index.php). ----------------
    if (has_permission('resident_verification.view')) {
        $count_stmt = $pdo->query(
            "SELECT COUNT(*) FROM resident_records
             WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL"
        );

        $sections[] = [
            'label' => 'Resident Registrations',
            'href'  => '/modules/admin/resident-verification/index.php',
            'count' => (int) $count_stmt->fetchColumn(),
        ];
    }

    // --- CBMR: the most recently ended quarter has no submitted report
    // (includes/cbmr.php). Only for staff who can enter it. ----------------
    if (has_permission('cbmr.edit')) {
        require_once __DIR__ . '/cbmr.php';
        $pending = cbmr_pending_report($pdo);
        $sections[] = [
            'label' => 'CBMR (Quarterly)',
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

    // Auto-open once per login session  see the file header comment.
    // Only "spends" the one-time reveal once there's actually something
    // to show, so logging in to an empty queue doesn't burn it  the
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
            'CBMR (Quarterly)'      => 'reports',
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
