<?php
/**
 * =====================================================================
 * AUTHENTICATION HELPERS — includes/auth-helpers.php
 * =====================================================================
 * Password hashing/verification and session-creation/destruction for
 * STAFF logins (the `users` table — System Administrator, Barangay
 * Secretary, Barangay Chairman, Barangay Health Worker). Resident
 * accounts live in resident_records instead (see the schema comment on
 * that table) and will get their own login flow later, but the same
 * hash_password()/verify_password() functions apply to both, since
 * password hashing has nothing to do with which table a user lives in.
 *
 * Assumes includes/session.php and config/db.php have already been
 * required (init.php does this in the right order) — get_user_from_db()
 * needs the global $pdo, and create_session()/destroy_session() need an
 * active session.
 * =====================================================================
 */

// ---------------------------------------------------------------------
// WHY WE NEVER STORE PLAINTEXT PASSWORDS
// ---------------------------------------------------------------------
// If the `users` table is ever read by someone who shouldn't have
// access — a SQL injection bug elsewhere, a leaked database backup, a
// misconfigured server — a plaintext password column hands that
// attacker every single user's real password immediately. Because
// people reuse passwords across sites, that's not just "this app is
// compromised," it's "this user's email/bank/social accounts are now
// at risk too." We store a HASH instead: a one-way transformation of
// the password that can be checked against but never turned back into
// the original password.
//
// WHY NOT MD5 OR SHA1?
// MD5 and SHA1 are general-purpose hashing algorithms designed to be
// FAST — which is exactly the wrong property for password storage.
// Modern hardware (especially GPUs) can compute billions of MD5/SHA1
// hashes per second, so an attacker who steals the password column can
// brute-force or "rainbow table" their way through most passwords in
// minutes to hours. They were never designed to resist that kind of
// attack, and password_hash()/password_verify() with MD5 or SHA1 isn't
// even supported by PHP's password_* API in the first place.
//
// WHY PASSWORD_ARGON2ID?
// Argon2id is a modern, DELIBERATELY SLOW hashing algorithm built
// specifically for passwords. It's tunable to use a meaningful amount
// of memory and CPU time per hash — slow enough that checking one
// login attempt is imperceptible to a real user (a few milliseconds),
// but expensive enough that trying billions of guesses against a
// stolen hash becomes impractical. It also automatically generates and
// embeds a random "salt" per password, so two users with the same
// password get completely different hashes, and precomputed rainbow
// tables don't work against it at all. This is the winning algorithm
// from the 2015 Password Hashing Competition and PHP's own
// recommendation for new code.

/**
 * Turns a plaintext password into a secure, salted Argon2id hash that's
 * safe to store in the database. Never store the return value of this
 * anywhere except a password column — never log it, never echo it.
 */
function hash_password(string $password): string {
    return password_hash($password, PASSWORD_ARGON2ID);
}

/**
 * Checks a plaintext password (what the user just typed into the login
 * form) against a stored hash (what's in the database). Returns true
 * only if they match. This is the ONLY correct way to check a password
 * — never compare $password === $storedPassword, and never re-hash the
 * input and compare hash strings by hand (password_verify() correctly
 * re-derives the salt and algorithm parameters that are embedded inside
 * the hash itself, so a plain string comparison would always fail).
 */
function verify_password(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

/**
 * Looks up a staff account by username, joined with its role name from
 * user_access (e.g. 'System Administrator') so callers don't have to
 * make a second query just to find out what role this user has.
 *
 * Uses a PDO PREPARED STATEMENT: the `?` placeholder and the actual
 * $username value are sent to MySQL as two SEPARATE things, so
 * whatever the user typed into the username field — even something
 * like `' OR '1'='1` — can never be interpreted as part of the SQL
 * command. This is what makes SQL injection against this query
 * impossible, no matter what a malicious user types.
 *
 * Only matches active accounts (archive IS NULL) — an archived staff
 * account should not be able to log in even if the password is right.
 *
 * @return array|false the user row (with access_name) as an associative
 *         array, or false if no matching active user exists
 */
function get_user_from_db(string $username) {
    global $pdo;

    $stmt = $pdo->prepare(
        'SELECT u.*, ua.access_name
         FROM users u
         JOIN user_access ua ON u.user_access = ua.id
         WHERE u.username = ? AND u.archive IS NULL'
    );
    $stmt->execute([$username]);

    // config/db.php sets PDO::ATTR_DEFAULT_FETCH_MODE to FETCH_ASSOC,
    // so fetch() here returns a plain ['column' => value] array (or
    // false if no row matched) without us having to specify that again.
    return $stmt->fetch();
}

/**
 * Marks the current session as "logged in" as a specific staff user.
 * Call this ONLY after verify_password() has already succeeded.
 *
 * @param int $user_id users.id
 * @param string $username the staff account's username, for display
 * @param string $user_access the ROLE NAME string (e.g. 'System
 *        Administrator'), not the numeric user_access.id — role-guard.php
 *        compares $_SESSION['user_access'] against the human-readable
 *        role names listed in CLAUDE.md, so we resolve the id to a name
 *        once here (get_user_from_db() already joins it in) instead of
 *        every page having to look it up again.
 */
function create_session(int $user_id, string $username, string $user_access): void {
    // WHY REGENERATE THE SESSION ID HERE:
    // Session fixation is an attack where someone tricks a victim into
    // using a session ID the attacker already knows (e.g. via a crafted
    // link), waits for the victim to log in, then uses that same ID to
    // ride along as the now-authenticated user. Issuing a brand-new
    // session ID at the exact moment a login succeeds — while keeping
    // the session DATA — closes that hole: whatever ID existed before
    // login is worthless afterward.
    session_regenerate_id(true); // true = delete the old session file too

    $_SESSION['user_id'] = $user_id;
    $_SESSION['username'] = $username;
    $_SESSION['user_access'] = $user_access;
    $_SESSION['last_activity'] = time();
}

/**
 * Logs the current user out: wipes all session data, expires the
 * session cookie in the browser, destroys the session server-side, and
 * redirects to the login page. Always call this instead of just doing
 * unset($_SESSION['user_id']) — that alone would leave other session
 * data (and the session file on disk) behind.
 */
function destroy_session(): void {
    $_SESSION = [];

    // Explicitly expire the cookie in the browser. session_destroy()
    // alone only removes the session data server-side; without this,
    // the browser would keep sending the (now-meaningless) old cookie.
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    // NOTE: only /modules/admin/login.php exists right now (staff
    // side). Once the resident portal has its own login page (Phase 6/7),
    // this should redirect based on which kind of account was logged
    // out instead of always going to the staff login.
    header('Location: ' . BASE_URL . '/modules/admin/login.php');
    exit;
}
