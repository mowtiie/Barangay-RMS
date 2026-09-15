<?php
/**
 * =====================================================================
 * RESIDENTS PORTAL — SERVICES — modules/resident/services.php
 * =====================================================================
 * Phase 15: this content moved to <section id="services"> on index.php
 * (one scrolling Home page — see modules/resident/partials/header.php's
 * header comment). This file is now just a redirect, kept so anything
 * that still links straight to services.php — includes/role-guard.php's
 * require_feature() (the "this e-service is switched off" bounce
 * target), modules/resident/partials/verification-notice.php, the
 * survey/document-request "Cancel" links — keeps working unchanged.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

header('Location: ' . BASE_URL . '/modules/resident/index.php#services');
exit;
