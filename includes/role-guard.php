<?php
/**
 * =====================================================================
 * ROLE-BASED ACCESS CONTROL (RBAC) — includes/role-guard.php
 * =====================================================================
 * Every protected page should call require_login() or require_role([...])
 * as the FIRST thing it does, before any other logic runs. Never rely on
 * just hiding a menu link — if the URL is reachable, it must be guarded
 * here too, since a user can always type/bookmark the URL directly.
 *
 * -----------------------------------------------------------------
 * THE 5 ROLES (per CLAUDE.md) AND WHAT EACH ONE CAN ACCESS
 * -----------------------------------------------------------------
 * 1. System Administrator — Everything: user accounts, system config,
 *    backup/restore, all modules.
 * 2. Barangay Chairman — Everything the Secretary can do, PLUS the
 *    Audit Trail / Activity Logs (2.8.2).
 * 3. Barangay Secretary — Resident/household/blotter/document/revenue
 *    records, reports, announcements. NO system config, NO activity
 *    logs. Verifies and finalizes resident data that BHWs collect.
 * 4. Barangay Health Worker (BHW) — Data-collection modules only:
 *    Survey intake, resident/household encoding for offline residents.
 *    NO document processing, reports, system config, or activity logs.
 * 5. Resident — Public portal only: register, request documents, track
 *    requests, reserve the court, take the survey, view announcements,
 *    use the chatbot. (Resident accounts live in resident_records, not
 *    `users` — see the schema note there. This file's require_role()
 *    still works for a Resident session, as long as whatever sets up
 *    that session also sets $_SESSION['user_access'] = 'Resident'.)
 *
 * When you add a new page, ask "which of these 5 roles should reach
 * this?" and call require_role([...]) with exactly that list — don't
 * default to "any logged-in user."
 * =====================================================================
 */

// require_role() calls log_activity() on a denied attempt, which lives
// in helpers.php — require it here directly so this file works
// correctly no matter what order the including page loaded things in.
require_once __DIR__ . '/helpers.php';

/**
 * The most basic gate: is ANYONE logged in? Use this directly only for
 * pages every logged-in role can see (rare) — most pages should use
 * require_role() instead, since "logged in" alone says nothing about
 * which of the 5 roles is allowed.
 */
function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/admin/login.php');
        exit;
    }
}

/**
 * Restricts a page to a specific set of roles. Always call this at the
 * very top of a protected page, before any output or DB queries run.
 *
 * Example — a page only the Secretary and above should reach:
 *   require_role([ROLE_ADMIN, ROLE_CHAIRMAN, ROLE_SECRETARY]);
 * (ROLE_ADMIN / ROLE_CHAIRMAN / etc. are the role-name constants defined
 * in includes/constants.php — using them instead of typing the string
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
        // show up in Activity Logs (2.8.2) — a real signal someone is
        // probing for access they shouldn't have, or that a menu is
        // linking somewhere it shouldn't.
        log_activity(
            (int)($_SESSION['user_id'] ?? 0),
            'Access denied: tried to reach ' . ($_SERVER['REQUEST_URI'] ?? 'an unknown page')
                . ' (role: ' . ($current_role ?? 'none') . ')'
        );

        http_response_code(403);
        die('403 Forbidden — you do not have permission to view this page.');
    }
}

/**
 * Resident-portal counterpart to require_role(). Use this at the top of
 * any resident-facing page that needs a logged-in RESIDENT (document
 * request, tracker, court reservation, ...).
 *
 * Why not just require_role([ROLE_RESIDENT])? Two reasons:
 *   1. require_login() redirects a logged-out visitor to the STAFF
 *      login page — wrong door for a resident. This sends them to
 *      modules/resident/login.php instead.
 *   2. A logged-in STAFF user hitting a resident page is a wrong-context
 *      mistake, not an attack — bounce them to their dashboard rather
 *      than showing a bare 403.
 *
 * This does NOT check verification_status — a resident only ever gets a
 * session once Verified (modules/resident/login.php), and the pages
 * that care (e.g. the document-request form) re-check it themselves
 * against the live row so a mid-session rejection still takes effect.
 */
function require_resident_login(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/modules/resident/login.php');
        exit;
    }

    if (($_SESSION['user_access'] ?? null) !== ROLE_RESIDENT) {
        // A staff session landed on a resident page.
        header('Location: ' . BASE_URL . '/modules/admin/dashboard.php');
        exit;
    }
}
