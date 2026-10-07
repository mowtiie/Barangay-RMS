<?php
/**
 * =====================================================================
 * STAFF ENTRY POINT  staff.php
 * =====================================================================
 * A short, memorable URL for barangay staff to reach the Record
 * Management System login:  <site>/staff   (or <site>/staff.php).
 *
 * This does nothing but redirect to modules/admin/login.php. It exists
 * so staff can be handed one easy address instead of the full
 * ".../modules/admin/login.php" path.
 *
 * LINKED ONLY from the resident login modal ("Barangay staff? Sign in
 * here", 2026-10), not from the home page, navbar or footer. The staff
 * login is not a secret  the path is guessable and the login
 * page defends itself (CSRF, per-username+IP lockout, enumeration-safe
 * errors, Argon2id, OTP, 60s session-role revalidation). Keeping it off
 * the portal's other pages (and out of search results  see the noindex
 * tag on the login page) cuts opportunistic scanner/bot traffic and
 * keeps the two subsystems cleanly separate.
 * The extensionless "/staff" form is wired up in .htaccess.
 * =====================================================================
 */

require_once __DIR__ . '/includes/init.php';

header('Location: ' . BASE_URL . '/modules/admin/login.php', true, 302);
exit;
