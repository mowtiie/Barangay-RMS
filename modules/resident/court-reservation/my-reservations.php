<?php
/**
 * A redirect kept for old links: My Reservations is the ?tab=reservations tab of index.php.
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/court-reservation/index.php?tab=reservations');
exit;
