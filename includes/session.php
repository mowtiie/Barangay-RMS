<?php
/**
 * Starts the PHP session with secure cookie settings and enforces the inactivity timeout; required
 * first by init.php. It does not decide who may go where: that is includes/role-guard.php.
 */

// ---------------------------------------------------------------------
// Detect HTTPS (needed for the 'secure' cookie flag below)
// ---------------------------------------------------------------------
// On your local XAMPP setup you're almost certainly on plain http://,
// not https://. If we hardcoded 'secure' => true, the browser would
// refuse to ever send the session cookie back over http, and every
// login would silently appear to fail (you'd be logged in for exactly
// one request, then look logged out again). So we detect HTTPS at
// runtime: cookies are locked to HTTPS-only once this actually runs on
// the production domain (CLAUDE.md requires SSL/HTTPS for deployment),
// but local dev over http keeps working.
// X-Forwarded-Proto counts too: behind a TLS-terminating proxy (ngrok, a shared host's balancer) Apache sees plain http,
// and the cookies would otherwise go out without Secure. Trusting the header is safe here: a forged "https" can only
// add Secure, which breaks the forger's own session, never anyone else's. The root .htaccess trusts it the same way.
function request_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

$is_https = request_is_https();

// Refuse a session id the server never issued, so a planted cookie value cannot become someone's session.
ini_set('session.use_strict_mode', '1');

// ---------------------------------------------------------------------
// Cookie settings, MUST be set before session_start()
// ---------------------------------------------------------------------
session_set_cookie_params([
    // 0 = the cookie is a "session cookie": it disappears when the
    // browser closes. We enforce our OWN timeout below on top of this,
    // so we don't need the cookie itself to carry an expiry.
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',

    // Only ever send this cookie back over an encrypted HTTPS
    // connection (once the site is actually running on HTTPS). Without
    // this, someone on the same public wifi could sniff the session
    // cookie in plain text over http and impersonate the logged-in user.
    'secure' => $is_https,

    // Blocks ANY JavaScript (document.cookie) from reading this cookie,
    // including malicious JS injected via an XSS bug elsewhere on the
    // site. If an attacker can't read the cookie, they can't steal the
    // session even if they find an XSS hole, this is why httponly
    // matters as a *second* layer of defense, not a replacement for
    // escaping output properly.
    'httponly' => true,

    // Tells the browser not to send this cookie on most cross-site
    // requests (e.g. a form on evil.com submitting to this app). This
    // is a second, browser-enforced layer of CSRF defense that works
    // alongside (not instead of) the CSRF tokens in csrf-token.php.
    'samesite' => 'Lax',
]);

session_start();

// ---------------------------------------------------------------------
// Inactivity timeout
// ---------------------------------------------------------------------
// If the user has been idle for more than 30 minutes, treat the session
// as expired and wipe it, even though the cookie itself is still
// technically valid. This limits how long a session stays usable if
// someone walks away from a shared/public computer without logging out.
//
// We don't redirect here on purpose: this file runs before we know
// whether the current page even requires login. We just clear the
// session data; require_login() (in role-guard.php), called by whatever
// page actually needs auth, will see no user_id and redirect to the
// login page on its own. That keeps "is the session stale" and "is this
// page allowed" as two separate, single-purpose checks.
const SESSION_TIMEOUT_SECONDS = 30 * 60; // 30 minutes

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT_SECONDS) {
    $_SESSION = [];
    session_unset();
    session_destroy();
    // Start a fresh, empty session so the rest of this request (and the
    // require_once chain in init.php) has a normal $_SESSION to work
    // with instead of a torn-down one.
    session_start();
}

// The page's background check and its event stream (assets/js/ui.js, modules/shared/events.php) must not keep an idle session alive.
if (($_SERVER['HTTP_X_AUTO_REFRESH'] ?? '') !== '1' && !defined('SSE_REQUEST')) {
    $_SESSION['last_activity'] = time();
}

// True once auth-helpers.php's create_session() has run after a
// successful login. Cheap shorthand other pages can check without
// repeating the isset($_SESSION['user_id']) logic every time.
define('IS_LOGGED_IN', isset($_SESSION['user_id']));

// ---------------------------------------------------------------------
// NOTE: "Regenerate session ID on login to prevent session fixation"
// ---------------------------------------------------------------------
// That regeneration deliberately does NOT happen here. This file runs
// on every single request, but a session-fixation defense only needs to
// regenerate the ID at the moment of privilege change, i.e. the instant
// a login succeeds. Regenerating here on every page load wouldn't add
// any real protection and would just add overhead. The actual
// session_regenerate_id(true) call lives in create_session(), in
// includes/auth-helpers.php, see that file for the explanation.
