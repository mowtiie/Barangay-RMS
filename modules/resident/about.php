<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — ABOUT — modules/resident/about.php
 * =====================================================================
 * Phase 15: this content moved to <section id="about"> on index.php
 * (one scrolling Home page — see modules/resident/partials/header.php's
 * header comment). This file is now just a redirect, kept in case
 * anything still links straight to about.php.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/index.php#about');
exit;
