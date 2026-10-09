<?php
/**
 * A redirect kept for old links: the About content moved to <section id="about"> on index.php (one
 * scrolling Home page).
 */

require_once __DIR__ . '/../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/index.php#about');
exit;
