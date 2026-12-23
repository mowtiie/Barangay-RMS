<?php
/**
 * Password hashing and verification (shared by staff `users` and resident `resident_records`) and
 * session create/destroy.
 * Needs includes/session.php and config/db.php loaded first; init.php does that.
 */

// ---------------------------------------------------------------------
// WHY WE NEVER STORE PLAINTEXT PASSWORDS
// ---------------------------------------------------------------------
// If the `users` table is ever read by someone who shouldn't have
// access, a SQL injection bug elsewhere, a leaked database backup, a
// misconfigured server, a plaintext password column hands that
// attacker every single user's real password immediately. Because
// people reuse passwords across sites, that's not just "this app is
// compromised," it's "this user's email/bank/social accounts are now
// at risk too." We store a HASH instead: a one-way transformation of
// the password that can be checked against but never turned back into
// the original password.
//
// WHY NOT MD5 OR SHA1?
// MD5 and SHA1 are general-purpose hashing algorithms designed to be
// FAST: which is exactly the wrong property for password storage.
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
// of memory and CPU time per hash, slow enough that checking one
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
 * anywhere except a password column, never log it, never echo it.
 */
function hash_password(string $password): string {
    return password_hash($password, PASSWORD_ARGON2ID);
}

/**
 * Checks a plaintext password (what the user just typed into the login
 * form) against a stored hash (what's in the database). Returns true
 * only if they match. This is the ONLY correct way to check a password
 *  never compare $password === $storedPassword, and never re-hash the
 * input and compare hash strings by hand (password_verify() correctly
 * re-derives the salt and algorithm parameters that are embedded inside
 * the hash itself, so a plain string comparison would always fail).
 */
function verify_password(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

/**
 * Looks up a staff account by username OR email, joined with its role
 * name from user_access (e.g. 'System Administrator') so callers don't
 * have to make a second query just to find out what role this user has.
 *
 * Uses a PDO PREPARED STATEMENT: the `?` placeholders and the actual
 * $identifier value are sent to MySQL as two SEPARATE things, so
 * whatever the user typed into the login field, even something
 * like `' OR '1'='1`, can never be interpreted as part of the SQL
 * command. This is what makes SQL injection against this query
 * impossible, no matter what a malicious user types.
 *
 * The OR is safe from a "which account did I match" standpoint because
 * users.username AND users.email both carry a UNIQUE constraint (see
 * docs/DATABASE_SCHEMA.sql), so at most one row can ever satisfy either
 * side, there's no ambiguity to resolve.
 *
 * Only matches active accounts (archive IS NULL), an archived staff
 * account should not be able to log in even if the password is right.
 *
 * @param string $identifier whatever the user typed into the login
 *        field, a username or an email, we don't ask them which
 * @return array|false the user row (with access_name) as an associative
 *         array, or false if no matching active user exists
 */
function get_user_from_db(string $identifier) {
    global $pdo;

    $stmt = $pdo->prepare(
        'SELECT u.*, ua.access_name
         FROM users u
         JOIN user_access ua ON u.user_access = ua.id
         WHERE (u.username = ? OR u.email = ?) AND u.archive IS NULL'
    );
    $stmt->execute([$identifier, $identifier]);

    // config/db.php sets PDO::ATTR_DEFAULT_FETCH_MODE to FETCH_ASSOC,
    // so fetch() here returns a plain ['column' => value] array (or
    // false if no row matched) without us having to specify that again.
    return $stmt->fetch();
}

/**
 * A portal account that exists but was weeded (marked Deceased or Moved Out): id and status, or null. Used only to write the
 * staff-visible Audit Trail line for a sign-in attempt on it. The person trying is never told: the login answers exactly as for an
 * account that does not exist.
 *
 * @return array{id:int, residency_status:string}|null
 */
function resident_weeded_account(string $identifier): ?array {
    global $pdo;

    $stmt = $pdo->prepare(
        "SELECT id, residency_status FROM resident_records
         WHERE (username = ? OR email = ?) AND username IS NOT NULL AND archive IS NULL
           AND residency_status <> 'Active'
         LIMIT 1"
    );
    $stmt->execute([$identifier, $identifier]);
    $row = $stmt->fetch();

    return $row ? ['id' => (int) $row['id'], 'residency_status' => (string) $row['residency_status']] : null;
}

/**
 * Resident-side counterpart to get_user_from_db() (Phase 6B), looks up
 * a resident's PORTAL account by username OR email. Residents aren't in
 * `users` (see the schema note on resident_records), so this is a
 * separate query against a separate table, not a parameter to the staff
 * version.
 *
 * The OR only became safe to add once resident_records.email carried a
 * UNIQUE constraint too (2026-09, scripts/migrations/migrate-resident-email-unique.php)
 *  before that, two residents could share an email and this query could
 * match either one of them depending on row order. Don't remove the
 * `email` side of the OR without confirming that migration has actually
 * run everywhere this code is deployed.
 *
 * Deliberately does NOT filter on verification_status here, the
 * caller (modules/resident/login.php) needs to see a Pending/Rejected
 * row too, so it can show the resident a specific reason instead of the
 * generic "invalid username or password" a missing row would imply.
 * Only matches accounts that actually have portal credentials
 * (username IS NOT NULL) and aren't archived.
 *
 * DOES filter residency_status = 'Active': a resident who has been
 * "weeded" (marked Deceased or Moved Out in Resident Records) can no
 * longer use their portal account, and we don't disclose *why* on a
 * login page, so the generic failure message is the right behaviour.
 *
 * @param string $identifier whatever the user typed into the login
 *        field, a username or an email, we don't ask them which
 * @return array|false the resident row, or false if no matching account exists
 */
function get_resident_from_db(string $identifier) {
    global $pdo;

    $stmt = $pdo->prepare(
        "SELECT * FROM resident_records
         WHERE (username = ? OR email = ?) AND username IS NOT NULL AND archive IS NULL
           AND residency_status = 'Active'"
    );
    $stmt->execute([$identifier, $identifier]);

    return $stmt->fetch();
}

/**
 * Marks the current session as "logged in" as a specific staff user.
 * Call this ONLY after verify_password() has already succeeded.
 *
 * @param int $user_id users.id
 * @param string $username the staff account's username, for display
 * @param string $user_access the ROLE NAME string (e.g. 'System
 *        Administrator'), not the numeric user_access.id, role-guard.php
 *        compares $_SESSION['user_access'] against the human-readable
 *        role names in includes/constants.php, so we resolve the id to a name
 *        once here (get_user_from_db() already joins it in) instead of
 *        every page having to look it up again.
 * @param string|null $profile_pic users.profile_pic (a relative
 *        /uploads/... path, or null), cached here for the navbar avatar
 *        (staff_navbar_avatar_html() in includes/helpers.php) so every
 *        admin page can render it without a query of its own. Like
 *        $username above, this is a snapshot from login time: if an
 *        Admin uploads a new photo for an already-logged-in account (in
 *        Staff Accounts, or their own), the navbar won't pick it up until
 *        that session's next login, same staleness the username itself
 *        already has, not something new this introduces.
 */
function create_session(int $user_id, string $username, string $user_access, ?string $profile_pic = null): void {
    // WHY REGENERATE THE SESSION ID HERE:
    // Session fixation is an attack where someone tricks a victim into
    // using a session ID the attacker already knows (e.g. via a crafted
    // link), waits for the victim to log in, then uses that same ID to
    // ride along as the now-authenticated user. Issuing a brand-new
    // session ID at the exact moment a login succeeds, while keeping
    // the session DATA, closes that hole: whatever ID existed before
    // login is worthless afterward.
    session_regenerate_id(true); // true = delete the old session file too

    $_SESSION['user_id'] = $user_id;
    $_SESSION['username'] = $username;
    $_SESSION['user_access'] = $user_access;
    $_SESSION['profile_pic'] = $profile_pic;
    $_SESSION['last_activity'] = time();
    // Fresh login = account was just read from the DB; no need for
    // role-guard.php's revalidation to re-query it on the very next page.
    $_SESSION['role_checked_at'] = time();
    // Cache this role's data-driven permission list (module 2.8.4) so
    // has_permission() is an in-memory check, not a query per guard.
    // Guarded by function_exists() because create-admin.php / the demo
    // seeder pull in this file without the rest of init.php.
    $_SESSION['permissions'] = function_exists('session_permission_snapshot')
        ? session_permission_snapshot($user_access)
        : [];

    // Staff see the responsibilities notice (and replace a temporary password) before any page opens: require_login() sends
    // them to modules/admin/first-login.php while this is set.
    $_SESSION['staff_notice_pending'] = false;
    global $pdo;
    if ($user_access !== ROLE_RESIDENT && isset($pdo)) {
        try {
            $stmt = $pdo->prepare('SELECT must_change_password, notice_version FROM users WHERE id = ?');
            $stmt->execute([$user_id]);
            if ($row = $stmt->fetch()) {
                $_SESSION['staff_notice_pending'] = (int) $row['must_change_password'] === 1
                    || (int) $row['notice_version'] < STAFF_NOTICE_VERSION;
            }
        } catch (PDOException $e) {
            // Columns not created yet (migrate-staff-notice.php): no gate.
        }
    }

    // A resident registered in person has a temporary password: nothing else opens until they replace it.
    $_SESSION['resident_password_pending'] = false;
    if ($user_access === ROLE_RESIDENT && isset($pdo)) {
        try {
            $stmt = $pdo->prepare('SELECT must_change_password FROM resident_records WHERE id = ?');
            $stmt->execute([$user_id]);
            $_SESSION['resident_password_pending'] = (int) $stmt->fetchColumn() === 1;
        } catch (PDOException $e) {
            // Column not created yet (migrate-resident-walkin.php): no gate.
        }
    }
}

/**
 * The Log out link for 'staff' or 'resident'. It carries the session's CSRF token, so another site cannot sign a user out
 * with a plain link or image. The token in the URL dies with the session it logs out.
 */
function logout_url(string $type): string
{
    $page = $type === 'staff' ? '/modules/admin/login.php' : '/modules/resident/login.php';
    return BASE_URL . $page . '?logout=1&token=' . urlencode(generate_csrf_token());
}

/** A ?logout=1 request carrying this session's token (see logout_url()). */
function logout_request_valid(): bool
{
    return isset($_GET['logout']) && verify_csrf_token(is_string($_GET['token'] ?? null) ? $_GET['token'] : null);
}

/**
 * Logs the current user out: wipes all session data, expires the
 * session cookie in the browser, destroys the session server-side, and
 * redirects to a login page. Always call this instead of just doing
 * unset($_SESSION['user_id']), that alone would leave other session
 * data (and the session file on disk) behind.
 *
 * @param string|null $redirect_url where to send the browser after
 *        logout. Defaults to the STAFF login page for backward
 *        compatibility with existing callers (modules/admin/login.php's
 *        bare destroy_session() call), pass an explicit URL for any
 *        other kind of session, e.g. modules/resident/login.php passes
 *        its own path so a resident logging out doesn't land on the
 *        staff login screen.
 */
function destroy_session(?string $redirect_url = null): void {
    $redirect_url = $redirect_url ?? (BASE_URL . '/modules/admin/login.php');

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

    header('Location: ' . $redirect_url);
    exit;
}

// =====================================================================
// LOGIN RATE LIMITING
// =====================================================================
// Every FAILED login (and wrong code) writes a login_attempts row keyed by what was typed in the login field plus the
// client IP. Within LOGIN_LOCKOUT_WINDOW_MINUTES, further attempts are refused before verify_password() runs when any of
// these is reached: 5 for that identifier+IP, 20 for the identifier from any IP, 30 from the IP for any identifier.
// A successful login clears only its own identifier+IP rows.
// The identifier is the literal string typed, so a username and its email count separately; resolving them to one account
// would need the account lookup before the throttle, which defeats checking the throttle first.
// Trade-off of the account-wide limit: someone who knows a username can lock that account for 15 minutes with 20 wrong
// tries. The high threshold keeps that rare; the per-IP limits alone could not stop guessing from many IPs.

const LOGIN_LOCKOUT_THRESHOLD = 5;
const LOGIN_LOCKOUT_WINDOW_MINUTES = 15;
// Wider limits on top of identifier+IP (2026-11 security review): one account guessed from many IPs, and one IP spraying
// many accounts. Set high enough that a mobile carrier's shared IP or a stranger mistyping someone's name rarely trips them.
const LOGIN_LOCKOUT_ACCOUNT_THRESHOLD = 20;
const LOGIN_LOCKOUT_IP_THRESHOLD = 30;
// Keys in login_attempts that are not login identifiers (they start with '#', which no username or email can).
const REGISTER_ATTEMPT_KEY = '#register';

/**
 * The client's IP, clamped to the column width. We deliberately use
 * REMOTE_ADDR only and never trust X-Forwarded-For / X-Real-IP here 
 * those are client-settable, so honouring them would let an attacker
 * dodge the throttle by sending a new fake IP on every request. If this
 * app is ever put behind a real reverse proxy, set the trusted proxy
 * handling in one place (the web server / a front controller), not here.
 */
function login_client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/**
 * What to write to the PHP error log for a typed login identifier: a short fingerprint, never the text. People sometimes
 * type their password into the username box. The same string always gives the same fingerprint, so repeats still line up.
 */
function login_log_identifier(string $identifier): string
{
    return 'id#' . substr(hash('sha256', mb_strtolower(trim($identifier))), 0, 12);
}

/** Any of the three limits above reached for this identifier and the current IP. Call BEFORE get_user_from_db(). */
function login_is_locked_out(string $username): bool
{
    global $pdo;

    // Cutoff computed in PHP and bound as a normal parameter, no INTERVAL
    // expression, nothing interpolated into the SQL.
    $cutoff = date('Y-m-d H:i:s', time() - LOGIN_LOCKOUT_WINDOW_MINUTES * 60);

    $key = substr($username, 0, 50);
    $ip = login_client_ip();

    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(username = ? AND ip_address = ?), 0),
            COALESCE(SUM(username = ?), 0),
            COALESCE(SUM(ip_address = ? AND username NOT LIKE '#%'), 0)
         FROM login_attempts
         WHERE attempt_time > ? AND (username = ? OR ip_address = ?)"
    );
    $stmt->execute([$key, $ip, $key, $ip, $cutoff, $key, $ip]);
    [$pair, $account, $from_ip] = array_map('intval', $stmt->fetch(PDO::FETCH_NUM));

    return $pair >= LOGIN_LOCKOUT_THRESHOLD
        || $account >= LOGIN_LOCKOUT_ACCOUNT_THRESHOLD
        || $from_ip >= LOGIN_LOCKOUT_IP_THRESHOLD;
}

const REGISTER_HOURLY_LIMIT = 10;

/**
 * Registration attempts from this IP in the last hour have reached REGISTER_HOURLY_LIMIT. Checked before the ID upload is
 * stored or screened, so an anonymous loop cannot fill the disk or run OCR on every request. Rows live in login_attempts
 * under REGISTER_ATTEMPT_KEY, which the login limits ignore.
 */
function register_is_throttled(): bool
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND ip_address = ? AND attempt_time > ?');
    $stmt->execute([REGISTER_ATTEMPT_KEY, login_client_ip(), date('Y-m-d H:i:s', time() - 3600)]);
    return (int) $stmt->fetchColumn() >= REGISTER_HOURLY_LIMIT;
}

function record_register_attempt(): void
{
    record_failed_login(REGISTER_ATTEMPT_KEY);
}

/**
 * Records one failed login for username + current IP, and opportunistically
 * prunes rows older than a day so the table can't grow without bound.
 */
function record_failed_login(string $username): void
{
    global $pdo;

    $pdo->prepare(
        'INSERT INTO login_attempts (username, ip_address, attempt_time) VALUES (?, ?, NOW())'
    )->execute([substr($username, 0, 50), login_client_ip()]);

    $pdo->prepare('DELETE FROM login_attempts WHERE attempt_time < ?')
        ->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

/**
 * Clears the failed-attempt rows for username + current IP. Call this on
 * a SUCCESSFUL login so a user who mistyped a few times isn't still
 * counted against the threshold on their next visit.
 */
function clear_login_attempts(string $username): void
{
    global $pdo;

    $pdo->prepare('DELETE FROM login_attempts WHERE username = ? AND ip_address = ?')
        ->execute([substr($username, 0, 50), login_client_ip()]);
}
