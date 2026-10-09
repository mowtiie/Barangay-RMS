<?php
/**
 * A short URL (<site>/staff, wired in .htaccess) that only redirects to modules/admin/login.php, so
 * staff can be handed one easy address. Linked ONLY from the resident login modal ("Barangay staff?
 * Sign in here"), not the home page, navbar or footer.
 * The staff login is not a secret (the path is guessable and the login defends itself: CSRF,
 * per-username+IP lockout, enumeration-safe errors, Argon2id, OTP, 60-second role revalidation).
 * Keeping it off the portal's other pages and out of search results (noindex on the login page) cuts
 * opportunistic bot traffic and keeps the two subsystems separate.
 */

require_once __DIR__ . '/includes/init.php';

header('Location: ' . BASE_URL . '/modules/admin/login.php', true, 302);
exit;
