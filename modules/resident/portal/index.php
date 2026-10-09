<?php
/**
 * A thin redirect to resident_landing_url() (includes/resident-sidebar.php), kept for old bookmarks.
 * There is no hub page, matching the staff side's "no dashboard" convention (admin_landing_url()).
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . resident_landing_url());
exit;
