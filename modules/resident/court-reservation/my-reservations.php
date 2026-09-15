<?php
/**
 * =====================================================================
 * MY COURT RESERVATIONS — modules/resident/court-reservation/my-reservations.php
 * =====================================================================
 * Used to be its own page (a table, then a card list). Folded into the
 * bottom of index.php (the "My Reservations" section, #my-reservations)
 * so booking and checking status are the same page, not a click-through
 * — see that file's header comment and the toolbar's "My Reservations"
 * button (now a same-page anchor link, not a navigation). This is now
 * just a redirect, kept as a safe landing spot for any old bookmark/
 * link — including controller.php's own post-submit redirect target,
 * which now points straight at index.php#my-reservations itself.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/court-reservation/index.php#my-reservations');
exit;
