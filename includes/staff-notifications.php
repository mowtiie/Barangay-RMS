<?php
/**
 * =====================================================================
 * STAFF NOTIFICATION BELL — includes/staff-notifications.php
 * =====================================================================
 * A navbar bell for the Barangay Chairman / Secretary showing how many
 * items are currently awaiting staff action across three queues:
 * Document Requests, Court Reservations, Resident Verification.
 *
 * This is a QUEUE-DEPTH indicator, not a "new since you last looked"
 * feed — the count always reflects what's outstanding right now,
 * computed with the exact same WHERE clause each module's own list page
 * already uses as its default filter (see the comment on each query
 * below), so the badge and the page it links to can never disagree. No
 * new tables, no per-user "seen" tracking, no schema changes.
 *
 * Reuses the resident portal's notification-bell markup/CSS/JS
 * (assets/css/components.css, initNotificationBell() in assets/js/ui.js)
 * completely unchanged — same .notification-bell / .bell-toggle /
 * .notification-dropdown / .badge-count classes, so the existing
 * open/close toggle just works with zero new JS. That JS also clears
 * the little badge number the moment the dropdown is opened (it was
 * written for the announcements "mark as seen" bell) — harmless here:
 * it only fades the red dot for the rest of THIS page view, not the
 * underlying count, and it comes back on the very next page load since
 * this is a live query, not a stored "seen" flag.
 *
 * AUTO-OPEN ONCE PER LOGIN: the first time this renders in a session
 * with something to show, the dropdown starts already `open` — the
 * closest thing to a pop-up without building a second component.
 * $_SESSION['staff_notif_popup_shown'] suppresses it for the rest of
 * the session; a fresh login clears the session, so it fires again next
 * time.
 *
 * Visibility per section mirrors the SAME require_permission() keys
 * that already gate each module's own index.php (document_requests.view
 * / court_reservations.view / resident_verification.view) — an Admin or
 * BHW, who can't open any of these three pages, gets no section for it,
 * and if that leaves nothing at all (true for both of those roles today)
 * the bell prints nothing. No role check is duplicated here; if the
 * 2.8.4 permission matrix changes who can see a module, this follows
 * automatically.
 *
 * Required centrally from includes/init.php (next to admin-sidebar.php),
 * so every page — admin or resident — can call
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
 * — resident pages never call this, but a role check would be cheap
 * insurance if one ever did).
 */
function render_staff_notification_bell(): void
{
    global $pdo;

    $sections = [];

    // --- Document Requests (Secretary/Chairman; "Open" = Submitted or
    // Evaluation — same definition modules/admin/document-requests/
    // index.php uses for its default status filter). ---------------
    if (has_permission('document_requests.view')) {
        $submitted  = docreq_status_id($pdo, DOCREQ_STATUS_SUBMITTED);
        $evaluation = docreq_status_id($pdo, DOCREQ_STATUS_EVALUATION);

        $count_stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM document_request WHERE archive IS NULL AND docreq_status IN (?, ?)'
        );
        $count_stmt->execute([$submitted, $evaluation]);

        $items_stmt = $pdo->prepare(
            'SELECT dr.firstname, dr.lastname, dt.doctype_name, dr.date_added
             FROM document_request dr
             JOIN document_type dt ON dr.doc_type = dt.id
             WHERE dr.archive IS NULL AND dr.docreq_status IN (?, ?)
             ORDER BY dr.date_added ASC
             LIMIT 5'
        );
        $items_stmt->execute([$submitted, $evaluation]);

        $sections[] = [
            'label' => 'Document Requests',
            'href'  => '/modules/admin/document-requests/index.php',
            'count' => (int) $count_stmt->fetchColumn(),
            'items' => array_map(static fn (array $r): array => [
                'title' => $r['firstname'] . ' ' . $r['lastname'] . ' — ' . $r['doctype_name'],
                'date'  => $r['date_added'],
            ], $items_stmt->fetchAll()),
        ];
    }

    // --- Court Reservations (Secretary/Chairman; "Pending" — same
    // default status filter as modules/admin/court-reservations/
    // index.php). Reservation date shown, not the submission date —
    // that's the date staff actually need to weigh. ------------------
    if (has_permission('court_reservations.view')) {
        $count_stmt = $pdo->query("SELECT COUNT(*) FROM court_reservations WHERE status = 'Pending'");

        $items_stmt = $pdo->query(
            "SELECT r.firstname, r.lastname, cr.reservation_date
             FROM court_reservations cr
             JOIN resident_records r ON cr.resident_id = r.id
             WHERE cr.status = 'Pending'
             ORDER BY cr.date_created ASC
             LIMIT 5"
        );

        $sections[] = [
            'label' => 'Court Reservations',
            'href'  => '/modules/admin/court-reservations/index.php',
            'count' => (int) $count_stmt->fetchColumn(),
            'items' => array_map(static fn (array $r): array => [
                'title' => $r['firstname'] . ' ' . $r['lastname'],
                'date'  => $r['reservation_date'],
            ], $items_stmt->fetchAll()),
        ];
    }

    // --- Resident Verification (Secretary/Chairman; same WHERE as
    // modules/admin/resident-verification/index.php). ----------------
    if (has_permission('resident_verification.view')) {
        $count_stmt = $pdo->query(
            "SELECT COUNT(*) FROM resident_records
             WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL"
        );

        $items_stmt = $pdo->query(
            "SELECT firstname, lastname, date_added FROM resident_records
             WHERE verification_status = 'Pending' AND username IS NOT NULL AND archive IS NULL
             ORDER BY date_added ASC
             LIMIT 5"
        );

        $sections[] = [
            'label' => 'Resident Registrations',
            'href'  => '/modules/admin/resident-verification/index.php',
            'count' => (int) $count_stmt->fetchColumn(),
            'items' => array_map(static fn (array $r): array => [
                'title' => $r['firstname'] . ' ' . $r['lastname'],
                'date'  => $r['date_added'],
            ], $items_stmt->fetchAll()),
        ];
    }

    if (!$sections) {
        return;
    }

    $total = array_sum(array_column($sections, 'count'));

    // Auto-open once per login session — see the file header comment.
    // Only "spends" the one-time reveal once there's actually something
    // to show, so logging in to an empty queue doesn't burn it — the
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

    foreach ($sections as $section) {
        $href = esc(BASE_URL . $section['href']);
        echo '        <div class="notification-dropdown-header">'
            . esc($section['label']) . ' (' . $section['count'] . ')</div>' . "\n";

        if (empty($section['items'])) {
            echo '        <p class="notification-empty">All caught up.</p>' . "\n";
        } else {
            foreach ($section['items'] as $item) {
                echo '        <a href="' . $href . '" class="notification-item">' . "\n";
                echo '            <div class="notification-item-title">' . esc($item['title']) . '</div>' . "\n";
                echo '            <div class="notification-item-date">' . esc(format_date($item['date'], 'M d, Y')) . '</div>' . "\n";
                echo '        </a>' . "\n";
            }
        }

        echo '        <a href="' . $href . '" class="notification-dropdown-footer">View all</a>' . "\n";
    }

    echo '    </div>' . "\n";
    echo '</div>' . "\n";
}
