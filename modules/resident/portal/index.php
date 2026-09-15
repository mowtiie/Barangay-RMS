<?php
/**
 * =====================================================================
 * RESIDENT PORTAL — modules/resident/portal/index.php
 * =====================================================================
 * REVISION: this used to be a dashboard/hub page (a tile grid of the
 * four e-services). Per the same "no dashboard" convention CLAUDE.md
 * documents for the staff side (admin_landing_url() — land on the
 * first accessible page, not an intermediate menu), this is now just a
 * thin redirect to resident_landing_url() (includes/resident-sidebar.php),
 * kept as a safe landing spot the same way services.php/about.php were
 * kept after Phase 15 — nothing in this codebase links here directly
 * anymore (login.php, the public header's profile icon, require_feature()'s
 * bounce, and the Cancel/"Back to Portal" links all call
 * resident_landing_url() themselves), but an old bookmark still resolves.
 *
 * The actual portal chrome (sidebar + navbar) lives in partials/
 * header.php + footer.php, shared by the six login-gated service pages
 * (document-request/, survey/, court-reservation/) — unaffected by this
 * change.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . resident_landing_url());
exit;
