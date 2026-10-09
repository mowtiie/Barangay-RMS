<?php
/**
 * A redirect kept for old bookmarks and QR codes: a logged-in resident goes to resident_landing_url(),
 * everyone else to the Home page's #services section.
 */

require_once __DIR__ . '/../../includes/init.php';

$is_resident = IS_LOGGED_IN && (($_SESSION['user_access'] ?? null) === ROLE_RESIDENT);

header('Location: ' . ($is_resident
    ? resident_landing_url()
    : BASE_URL . '/modules/resident/index.php#services'));
exit;
