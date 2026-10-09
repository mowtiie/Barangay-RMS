<?php
/**
 * =====================================================================
 * RESIDENT LOGIN  modules/resident/login.php
 * =====================================================================
 * Auth endpoint for resident portal accounts (resident_records)  no
 * page of its own anymore (2026-09 revision: login is modal-only, see
 * partials/login-modal.php). This file now only does two things:
 *
 *   - GET  ?logout=1  : destroy the session, same as before.
 *   - GET  (anything else) : a bookmark/old link/require_resident_login()
 *     redirect landed here directly  bounce to Home with ?login=1,
 *     which assets/js/ui.js's initLoginModal() auto-opens the modal for.
 *   - POST : the modal's form target. Always responds with JSON 
 *     {ok:true, redirect:<url>} or {ok:false, error:<message>}  so the
 *     modal can show a failure inline without ever navigating the
 *     browser to a full page.
 *
 * PHASE 6B GATE (unchanged): a resident account only logs in successfully
 * once verification_status = 'Verified' (MODULE_SPEC.md's Registration
 * section: "Only after verification does the resident get full
 * e-services access."). Pending/Rejected accounts get a specific message
 * instead of a session.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

if (isset($_GET['logout'])) {
    destroy_session(BASE_URL . '/modules/resident/index.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/resident/index.php?login=1');
    exit;
}

header('Content-Type: application/json');

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Your session expired  please refresh the page and try again.']);
    exit;
}

// "identifier" because the login field accepts either a username or an
// email (2026-09)  see get_resident_from_db().
$identifier = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($identifier === '' || $password === '') {
    echo json_encode(['ok' => false, 'error' => 'Invalid username or password.']);
    exit;
}

if (login_is_locked_out($identifier)) {
    // H2  same throttle the staff login uses, keyed on identifier + IP.
    error_log('Login lockout (resident): identifier=' . $identifier . ' ip=' . login_client_ip());
    echo json_encode(['ok' => false, 'error' => 'Too many failed login attempts. Please wait '
        . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.']);
    exit;
}

$resident = get_resident_from_db($identifier);

if ($resident && verify_password($password, (string) $resident['password'])) {
    // Correct password (whatever the verification_status)  this isn't a
    // brute-force attempt, so clear the failure counter.
    clear_login_attempts($identifier);

    // Password is correct  now gate on verification, not just "does an
    // account exist." Deliberately distinct messages here (unlike the
    // login failure below) because the resident already proved who they
    // are; telling them WHY they can't in yet isn't an enumeration risk
    // the way "wrong username vs wrong password" would be.
    if ($resident['verification_status'] === VERIFICATION_VERIFIED) {
        // 2026-10 (docs/plans/OTP_PLAN.md): a one-time code comes next, unless
        // this browser is a remembered device or OTP_ENABLED=0. The real
        // session (create_session()) is only created once the code is
        // right  see includes/otp.php. No log_activity() either way:
        // user_logs.user_id is FK'd to the STAFF `users` table.
        $step = otp_login_begin($pdo, 'resident', $resident, $identifier);
        echo json_encode($step['done']
            ? ['ok' => true, 'redirect' => $step['redirect']]
            : ['ok' => true, 'otp_required' => true, 'otp' => $step['otp']]);
        exit;
    }

    if ($resident['verification_status'] === VERIFICATION_REJECTED) {
        $message = 'Your registration was not approved'
            . (!empty($resident['rejection_reason']) ? ': ' . $resident['rejection_reason'] : '.')
            . ' Please visit the barangay hall for assistance.';
        echo json_encode(['ok' => false, 'error' => $message]);
        exit;
    }

    // Pending, or somehow NULL (shouldn't happen for an account that went
    // through register.php, but treat it the same as Pending rather than
    // silently letting it in).
    echo json_encode(['ok' => false, 'error' => 'Your account is pending verification. You\'ll be notified once approved.']);
    exit;
}

// Same generic message whether the identifier doesn't match any account
// or the password was wrong  see modules/admin/login.php's matching
// comment for why (avoids username/email enumeration).
record_failed_login($identifier);
error_log('Failed resident login attempt for identifier: ' . $identifier);
echo json_encode(['ok' => false, 'error' => 'Invalid username or password.']);
