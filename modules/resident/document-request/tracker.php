<?php
/**
 * =====================================================================
 * REQUEST TRACKER  modules/resident/document-request/tracker.php
 * =====================================================================
 * Used to be its own page (MODULE_SPEC.md 1.1.2). Folded into the
 * bottom of index.php (the "My Requests" section, #my-requests) so
 * submitting and checking status are the same page, not a click-through
 *  same pattern already used for Court Reservation's My Reservations
 * section. This is now just a redirect, kept as a safe landing spot for
 * any old bookmark/link  including includes/chatbot-rules.php's "track
 * my request" reply and controller.php's post-submit redirects, both of
 * which now point at index.php#my-requests directly.
 * 2026-10: My Documents is now its own tab, index.php?tab=documents.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/document-request/index.php?tab=documents');
exit;
