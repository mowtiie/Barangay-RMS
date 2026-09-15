<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — SERVICES — modules/resident/services.php
 * =====================================================================
 * Phase 15 moved this content to <section id="services"> on index.php;
 * Phase 16 moved the actual (login-gated) services again, into a
 * login-gated portal with no hub page of its own — a resident lands
 * straight on resident_landing_url() (includes/resident-sidebar.php),
 * same "no dashboard" convention as the staff side. Nothing in this
 * codebase links here anymore (require_feature()'s bounce, the
 * verification notice, and the Survey/Document Request "Cancel" links
 * all call resident_landing_url() directly now), but this stub is kept
 * as a safe landing spot for any old bookmark/QR code: send a logged-in
 * resident into the portal, everyone else to the public Home page's
 * read-only preview.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

header('Location: ' . ($is_resident
    ? resident_landing_url()
    : BASE_URL . '/modules/resident/index.php#services'));
exit;
