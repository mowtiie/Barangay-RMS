<?php
/**
 * A redirect kept for old links and controller.php's post-submit target: My Reservations is the
 * #my-reservations section of index.php.
 */

require_once __DIR__ . '/../../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/court-reservation/index.php#my-reservations');
exit;
