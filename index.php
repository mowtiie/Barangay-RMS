<?php
/**
 * =====================================================================
 * SITE ROOT — index.php
 * =====================================================================
 * Apache looks for index.php at the document root before anything else;
 * without one here, "Options -Indexes" (see .htaccess) blocks a
 * directory listing and the bare domain root 403s instead of showing
 * anything. Serves the Residents Portal home page directly (a require,
 * not a redirect — a redirect would put modules/resident/index.php in
 * the address bar of what's meant to be the public site's own front
 * page).
 * =====================================================================
 */

require __DIR__ . '/modules/resident/index.php';
