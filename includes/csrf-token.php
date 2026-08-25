<?php
/**
 * =====================================================================
 * CSRF PROTECTION — includes/csrf-token.php
 * =====================================================================
 * CSRF (Cross-Site Request Forgery) is an attack where a page on some
 * OTHER website tricks a logged-in user's browser into submitting a
 * request to THIS app — e.g. a hidden auto-submitting form on evil.com
 * that POSTs to our /modules/admin/archive-resident.php. The browser
 * happily attaches the user's real session cookie to that request,
 * because cookies are sent automatically to whatever domain they belong
 * to, regardless of which page triggered the request. Without a
 * defense, our server would process that request as if the real logged
 * -in user meant to do it.
 *
 * A CSRF token defeats this because it's a per-session secret value
 * that evil.com's page has no way to know or guess — it's not stored in
 * a cookie (which gets sent automatically), it has to be read out of
 * OUR page's HTML and included as a normal form field. A third-party
 * site can make the browser send a request, but it can't read the
 * token out of a page it doesn't control, so its forged request arrives
 * without a valid token and gets rejected.
 *
 * RULE: every form that changes state (login, register, add/update/
 * archive a record, approve a request, etc.) must include csrf_input()
 * in the form, and the handler that processes the POST must call
 * verify_csrf_token() before doing anything else. Plain GET requests
 * that only read data don't need this — CSRF only matters for actions
 * that change something.
 * =====================================================================
 */

/**
 * Returns the current session's CSRF token, creating one if this is the
 * first form rendered this session. Reusing the same token for the
 * whole session (rather than generating a new one per form) keeps
 * things simple and works fine for this app — just don't reuse it
 * across different USERS, which we don't, since it lives in $_SESSION.
 */
function generate_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        // random_bytes() is a cryptographically secure random source —
        // NOT the same thing as rand() or mt_rand(), which are
        // predictable enough that an attacker could potentially guess
        // or brute-force a token generated with them.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Convenience function for templates: echoes (well, returns — echo it
 * yourself) a ready-to-use hidden <input> carrying the CSRF token.
 * Drop this inside every <form> that submits via POST:
 *
 *   <form method="post" action="save.php">
 *     <?= csrf_input() ?>
 *     ... other fields ...
 *   </form>
 */
function csrf_input(): string {
    $token = generate_csrf_token();
    // htmlspecialchars() here isn't strictly necessary since our own
    // random_bytes()-generated token can never contain HTML-special
    // characters, but escaping any value we place into HTML is the
    // habit worth keeping regardless of the source.
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Call this as the FIRST thing a POST handler does, before touching the
 * database or doing anything else. hash_equals() (rather than ===) is
 * used deliberately: a plain string comparison exits as soon as it
 * finds a mismatched character, which means comparing a correct token
 * takes microscopically longer than comparing a wrong one — in theory,
 * with enough repeated attempts, that timing difference could let an
 * attacker guess the token one character at a time (a "timing attack").
 * hash_equals() always takes the same amount of time no matter how much
 * of the string matches, closing that side channel off entirely.
 */
function verify_csrf_token(?string $submitted_token): bool {
    if (empty($_SESSION['csrf_token']) || empty($submitted_token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted_token);
}
