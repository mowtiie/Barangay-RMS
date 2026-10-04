<?php
/**
 * =====================================================================
 * ROLE-BASED ACCESS CONTROL (RBAC)  includes/role-guard.php
 * =====================================================================
 * Every protected page should call require_login() or require_role([...])
 * as the FIRST thing it does, before any other logic runs. Never rely on
 * just hiding a menu link  if the URL is reachable, it must be guarded
 * here too, since a user can always type/bookmark the URL directly.
 *
 * -----------------------------------------------------------------
 * THE 5 ROLES (per CLAUDE.md) AND WHAT EACH ONE CAN ACCESS
 * -----------------------------------------------------------------
 * 1. System Administrator  IT role, NOT a super-user (adviser revision
 *    2026-09). ONLY: staff user accounts (2.8.1), Backup & Restore
 *    (2.8.3), and reading the Audit Trail report. NO access to any
 *    resident/household/blotter/document/revenue/officials record,
 *    resident verification, survey review, announcements, or the
 *    operational reports  an IT admin has no reason to see resident PII
 *    or financial records (least privilege / RA 10173).
 * 2. Barangay Chairman  Everything the Secretary can do, PLUS Officials
 *    & Staff records and the Audit Trail report. NO user accounts, NO
 *    backup/restore.
 * 3. Barangay Secretary  Resident/household/blotter/document/revenue
 *    records, resident verification, survey review, the five operational
 *    reports, announcements, court reservations. NO Officials records,
 *    NO Audit Trail, NO system config. Verifies and finalizes resident
 *    data that BHWs collect.
 * 4. Barangay Health Worker (BHW)  Data-collection modules only:
 *    Survey intake + review. NO document processing, reports, system
 *    config, or audit trail.
 * 5. Resident  Public portal only: register, request documents, track
 *    requests, reserve the court, take the survey, view announcements,
 *    use the chatbot. (Resident accounts live in resident_records, not
 *    `users`  see the schema note there. This file's require_role()
 *    still works for a Resident session, as long as whatever sets up
 *    that session also sets $_SESSION['user_access'] = 'Resident'.)
 *
 * When you add a new page, ask "which of these 5 roles should reach
 * this?" and call require_role([...]) with exactly that list  don't
 * default to "any logged-in user."
 * =====================================================================
 */

// require_role() calls log_activity() on a denied attempt, which lives
// in helpers.php  require it here directly so this file works
// correctly no matter what order the including page loaded things in.
require_once __DIR__ . '/helpers.php';
// require_permission() (below) and revalidate_staff_session() (which
// refreshes the cached permission list) need the lookup functions in
// permissions.php. Same belt-and-suspenders require as helpers.php.
require_once __DIR__ . '/permissions.php';
// require_login() (below) calls maybe_run_automatic_backup() on every
// staff request  same belt-and-suspenders require.
require_once __DIR__ . '/backup-helper.php';
// ...and maybe_run_data_retention(), the same kind of fallback trigger
// for the daily retention cleanup (includes/data-retention.php).
require_once __DIR__ . '/data-retention.php';
// ...and the queued-email sender (payment acknowledgements), piggybacked
// on both staff and resident requests below.
require_once __DIR__ . '/payment-acknowledgement.php';

/**
 * How often a logged-in STAFF session re-checks its account against the
 * live `users` row (H3). The session caches user_access from login time;
 * without this, archiving a staff member or changing their role would
 * only take effect at the 30-minute idle timeout (or when they next
 * close the browser). 60s keeps the extra query rare while making a
 * revoked account unusable almost immediately.
 */
const SESSION_REVALIDATE_SECONDS = 60;

/**
 * The most basic gate: is ANYONE logged in? Use this directly only for
 * pages every logged-in role can see (rare)  most pages should use
 * require_role() instead, since "logged in" alone says nothing about
 * which of the 5 roles is allowed.
 */
function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/admin/login.php');
        exit;
    }

    // H3  re-validate a STAFF session against its live account, so an
    // archived or demoted staff member loses access within the minute
    // instead of riding their cached role until the idle timeout.
    // Residents live in resident_records and are handled by
    // require_resident_login() below, so skip them here.
    if (($_SESSION['user_access'] ?? null) !== ROLE_RESIDENT) {
        revalidate_staff_session();

        // Piggybacks the "is a scheduled backup overdue" check onto
        // staff traffic only, never resident-facing pages  see
        // includes/backup-helper.php's AUTOMATIC BACKUPS section. A
        // no-op unless .env's BACKUP_AUTO_INTERVAL_HOURS is set, and
        // throttled even then so this costs almost nothing per request.
        global $pdo;
        maybe_run_automatic_backup($pdo, (int) $_SESSION['user_id']);

        // Same idea for the daily data-retention cleanup: a fallback for
        // hosts without cron, throttled per session, a no-op when it
        // already ran in the last 24h or DATA_RETENTION_ENABLED=0.
        maybe_run_data_retention($pdo);

        // Sends any queued payment-acknowledgement emails: a fallback for
        // hosts without the every-5-minutes cron. Throttled per session;
        // a single cheap query when nothing is queued.
        maybe_send_queued_emails($pdo);
    }
}

/**
 * Re-reads the current staff session's role from the database (at most
 * once every SESSION_REVALIDATE_SECONDS) and:
 *   - destroys the session if the account is gone or archived
 *     (users.controller.php sets archive = NOW() on removal), or
 *   - refreshes $_SESSION['user_access'] so a role change takes effect
 *     on the next guarded page rather than only after re-login.
 * Called from require_login(); every protected page reaches it via
 * require_login() or require_role().
 */
function revalidate_staff_session(): void {
    global $pdo;

    $checked_at = $_SESSION['role_checked_at'] ?? 0;
    if ((time() - $checked_at) < SESSION_REVALIDATE_SECONDS) {
        return;
    }

    $stmt = $pdo->prepare(
        'SELECT ua.access_name
         FROM users u
         JOIN user_access ua ON u.user_access = ua.id
         WHERE u.id = ? AND u.archive IS NULL'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $live_role = $stmt->fetchColumn();

    if ($live_role === false) {
        // Account archived or deleted since login  cut the session off
        // now. destroy_session() redirects to the staff login and exits.
        destroy_session(BASE_URL . '/modules/admin/login.php');
    }

    $_SESSION['user_access'] = $live_role;
    // Re-snapshot the role's permission list at the same cadence, so an
    // Admin's change in the 2.8.4 matrix reaches a logged-in staff
    // member within SESSION_REVALIDATE_SECONDS  exactly like a role
    // change already does. has_permission() reads this cached array.
    $_SESSION['permissions'] = session_permission_snapshot($live_role);
    $_SESSION['role_checked_at'] = time();
}

/**
 * Restricts a page to a specific set of roles. Always call this at the
 * very top of a protected page, before any output or DB queries run.
 *
 * Example  a page only the Secretary and above should reach:
 *   require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);
 * (ROLE_ADMIN / ROLE_CHAIRMAN / etc. are the role-name constants defined
 * in includes/constants.php  using them instead of typing the string
 * 'System Administrator' by hand avoids typos that would silently lock
 * out (or worse, silently let in) the wrong role.)
 *
 * @param string[] $allowed_roles role names, e.g. ['Barangay Secretary', 'System Administrator']
 */
function require_role(array $allowed_roles): void {
    // You can't have an allowed role without being logged in at all.
    require_login();

    $current_role = $_SESSION['user_access'] ?? null;

    if ($current_role === null || !in_array($current_role, $allowed_roles, true)) {
        // Log the denied attempt BEFORE cutting the request off, so
        // repeated attempts to reach pages a role isn't allowed to see
        // show up in the Audit Trail report  a real signal someone is
        // probing for access they shouldn't have, or that a menu is
        // linking somewhere it shouldn't.
        log_activity(
            (int)($_SESSION['user_id'] ?? 0),
            'Access denied: tried to reach ' . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
                . ' (role: ' . ($current_role ?? 'none') . ')'
        );

        http_response_code(403);
        die('403 Forbidden  you do not have permission to view this page.');
    }
}

/**
 * Data-driven counterpart to require_role() (module 2.8.4). Gate a page
 * or a controller action on a single permission key
 * ("<module>.<action>", e.g. 'residents.edit') instead of a hardcoded
 * role list. The System Administrator can toggle these per role in the
 * Role Permissions matrix; require_role() stays for the few things that
 * must NOT be toggleable (System Users, Backup & Restore, the matrix
 * itself, the Audit Trail).
 *
 * Same contract as require_role(): call it at the very top of a
 * protected page (or the top of a controller's action branch), before
 * any output or DB writes. Logs the denied attempt to the audit trail,
 * then 403s.
 *
 * Reads the permission list cached in $_SESSION by create_session() /
 * revalidate_staff_session()  no per-call query on the hot path.
 */
function require_permission(string $key): void
{
    require_login();

    if (has_permission($key)) {
        return;
    }

    log_activity(
        (int) ($_SESSION['user_id'] ?? 0),
        'Access denied (missing "' . $key . '"): tried to reach '
            . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
            . ' (role: ' . ($_SESSION['user_access'] ?? 'none') . ')'
    );

    http_response_code(403);
    die('403 Forbidden  you do not have permission to view this page.');
}

/**
 * Same as require_permission(), passing if the user holds ANY of $keys.
 * For a page two jobs share, e.g. the document printout, reached both
 * from the request list (document_requests.view) and straight from
 * Walk-in Issuance (document_walkin.issue).
 *
 * @param string[] $keys
 */
function require_any_permission(array $keys): void
{
    require_login();

    if (has_any_permission($keys)) {
        return;
    }

    log_activity(
        (int) ($_SESSION['user_id'] ?? 0),
        'Access denied (missing any of "' . implode('", "', $keys) . '"): tried to reach '
            . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
            . ' (role: ' . ($_SESSION['user_access'] ?? 'none') . ')'
    );

    http_response_code(403);
    die('403 Forbidden  you do not have permission to view this page.');
}

/**
 * Gate a resident-portal page on a feature flag (an e-service the
 * Administrator can switch off globally in 2.8.4). Call AFTER
 * require_resident_login(). On a disabled service, bounces the resident
 * back to the services page with a notice rather than a bare 403.
 */
function require_feature(string $flag): void
{
    if (feature_enabled($flag)) {
        return;
    }
    $_SESSION['message'] = [
        'text' => 'That service is temporarily unavailable. Please try again later or visit the barangay hall.',
        'type' => 'info',
    ];
    header('Location: ' . resident_landing_url());
    exit;
}

/**
 * Resident-portal counterpart to require_role(). Use this at the top of
 * any resident-facing page that needs a logged-in RESIDENT (document
 * request, tracker, court reservation, ...).
 *
 * Why not just require_role([ROLE_RESIDENT])? Two reasons:
 *   1. require_login() redirects a logged-out visitor to the STAFF
 *      login page  wrong door for a resident. This sends them to Home
 *      with the resident login MODAL auto-opened instead (login has no
 *      standalone page of its own  see modules/resident/login.php).
 *   2. A logged-in STAFF user hitting a resident page is a wrong-context
 *      mistake, not an attack  bounce them to the admin side (their
 *      first accessible page) rather than showing a bare 403.
 *
 * Individual pages that care (e.g. the document-request form) also
 * re-check verification_status themselves; the periodic revalidation
 * here (H3) is a centralized backstop  a resident archived or
 * un-verified mid-session loses portal access within the minute on ANY
 * resident page, not only the ones that thought to check.
 */
function require_resident_login(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/resident/index.php?login=1');
        exit;
    }

    if (($_SESSION['user_access'] ?? null) !== ROLE_RESIDENT) {
        // A staff session landed on a resident page.
        header('Location: ' . admin_landing_url());
        exit;
    }

    revalidate_resident_session();

    // A resident back from PayMongo usually lands here before cron runs:
    // send their own queued payment acknowledgement now (throttled).
    global $pdo;
    maybe_send_resident_emails($pdo, (int) $_SESSION['user_id']);
}

/**
 * Resident-side counterpart to revalidate_staff_session(): at most once
 * every SESSION_REVALIDATE_SECONDS, confirm the resident's portal
 * account still exists, isn't archived, is still Verified, and hasn't
 * been "weeded" (residency_status still 'Active'  a resident marked
 * Deceased / Moved Out loses portal access). Any of those failing
 * destroys the session and bounces to the resident login.
 */
function revalidate_resident_session(): void
{
    global $pdo;

    $checked_at = $_SESSION['role_checked_at'] ?? 0;
    if ((time() - $checked_at) < SESSION_REVALIDATE_SECONDS) {
        return;
    }

    $stmt = $pdo->prepare(
        "SELECT verification_status
         FROM resident_records
         WHERE id = ? AND username IS NOT NULL AND archive IS NULL
           AND residency_status = 'Active'"
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $status = $stmt->fetchColumn();

    if ($status === false || $status !== VERIFICATION_VERIFIED) {
        destroy_session(BASE_URL . '/modules/resident/index.php?login=1');
    }

    $_SESSION['role_checked_at'] = time();
}
