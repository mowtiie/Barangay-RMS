<?php
/**
 * =====================================================================
 * RESIDENT LOGIN — modules/resident/login.php
 * =====================================================================
 * Login page for resident portal accounts (resident_records) — the
 * counterpart to modules/admin/login.php, which is staff-only (`users`).
 * Didn't exist before Phase 6B; register.php previously pointed here
 * with a "coming soon" note.
 *
 * PHASE 6B GATE: a resident account only logs in successfully once
 * verification_status = 'Verified' (MODULE_SPEC.md's Registration
 * section: "Only after verification does the resident get full
 * e-services access."). Pending/Rejected accounts get a specific
 * message instead of a session — see the verification_status branch
 * below.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

// Support ?logout=1 the same way modules/admin/login.php does, but
// redirect back here afterward instead of the staff login page —
// see the $redirect_url param destroy_session() gained in Phase 6B.
if (isset($_GET['logout'])) {
    destroy_session(BASE_URL . '/modules/resident/login.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    // "identifier" because the login field accepts either a username or
    // an email (2026-09) — see get_resident_from_db().
    $identifier = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = 'Invalid username or password.';
    } elseif (login_is_locked_out($identifier)) {
        // H2 — same throttle the staff login uses, keyed on identifier + IP.
        $error = 'Too many failed login attempts. Please wait '
            . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.';
        error_log('Login lockout (resident): identifier=' . $identifier . ' ip=' . login_client_ip());
    } else {
        $resident = get_resident_from_db($identifier);

        if ($resident && verify_password($password, (string)$resident['password'])) {
            // Correct password (whatever the verification_status) — this
            // isn't a brute-force attempt, so clear the failure counter.
            clear_login_attempts($identifier);
            // Password is correct — now gate on verification, not just
            // "does an account exist." Deliberately distinct messages
            // here (unlike the login failure below) because the
            // resident already proved who they are; telling them WHY
            // they can't in yet isn't an enumeration risk the way
            // "wrong username vs wrong password" would be.
            if ($resident['verification_status'] === VERIFICATION_VERIFIED) {
                create_session((int)$resident['id'], $resident['username'], ROLE_RESIDENT);
                // NOTE: no log_activity() call — user_logs.user_id has a
                // NOT NULL foreign key to the STAFF `users` table, and a
                // resident has no row there. See activity-logger.php's
                // GOTCHA comment and register.php's matching note.
                error_log('Resident login: identifier=' . $identifier . ', resident_records.id=' . $resident['id']);
                header('Location: ' . BASE_URL . '/modules/resident/index.php');
                exit;
            } elseif ($resident['verification_status'] === VERIFICATION_REJECTED) {
                $error = 'Your registration was not approved'
                    . (!empty($resident['rejection_reason']) ? ': ' . $resident['rejection_reason'] : '.')
                    . ' Please visit the barangay hall for assistance.';
            } else {
                // Pending, or somehow NULL (shouldn't happen for an
                // account that went through register.php, but treat it
                // the same as Pending rather than silently letting it in).
                $error = 'Your account is pending verification. You\'ll be notified once approved.';
            }
        } else {
            // Same generic message whether the identifier doesn't match
            // any account or the password was wrong — see
            // modules/admin/login.php's matching comment for why (avoids
            // username/email enumeration).
            $error = 'Invalid username or password.';
            record_failed_login($identifier);
            error_log('Failed resident login attempt for identifier: ' . $identifier);
        }
    }
}

$page_title = 'Login — Barangay Balibago Portal';
require __DIR__ . '/partials/header.php';
?>

<style>
    .auth-card-wrap {
        max-width: 420px;
        margin: 48px auto 0;
        padding: 0 var(--spacing-16);
    }

    .auth-card {
        background-color: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-md);
        padding: var(--spacing-32);
        margin-bottom: var(--spacing-24);
    }

    .auth-card-icon {
        text-align: center;
        margin-bottom: var(--spacing-24);
        font-size: 32px;
    }

    .auth-card h1 {
        margin: 0 0 var(--spacing-4) 0;
        font-size: var(--font-size-2xl);
        text-align: center;
        color: var(--color-text);
    }

    .auth-card-subtitle {
        text-align: center;
        color: var(--color-text-light);
        font-size: var(--font-size-base);
        margin: 0;
    }

    .auth-form-actions {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-8);
    }

    .auth-submit-btn {
        width: 100%;
    }

    .auth-divider {
        display: flex;
        align-items: center;
        gap: var(--spacing-12);
        margin: var(--spacing-24) 0;
        color: var(--color-text-light);
        font-size: var(--font-size-small);
    }

    .auth-divider::before,
    .auth-divider::after {
        content: '';
        flex: 1;
        height: 1px;
        background-color: var(--color-border);
    }

    @media (max-width: 480px) {
        .auth-card {
            padding: var(--spacing-24) var(--spacing-16);
        }

        .auth-card h1 {
            font-size: 24px;
        }
    }
</style>

<div class="auth-card-wrap">
    <?php if ($error): ?>
        <div class="alert alert-error"><?= esc($error) ?></div>
    <?php endif; ?>

    <div class="auth-card">
        <div class="auth-card-icon">🔐</div>
        <h1>Resident Login</h1>
        <p class="auth-card-subtitle">Access your barangay e-services account</p>

        <form method="post" action="login.php" style="margin-top: var(--spacing-24);">
            <?= csrf_input() ?>

            <div class="form-group">
                <label for="username">Username or Email</label>
                <input type="text" id="username" name="username" class="form-input" autocomplete="username" required autofocus>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-input" autocomplete="current-password" required>
            </div>

            <div class="auth-form-actions">
                <button type="submit" class="btn btn-primary auth-submit-btn">Log In</button>
            </div>
        </form>

        <div class="auth-divider">or</div>

        <a href="register.php" class="btn btn-secondary auth-submit-btn">Create an Account</a>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
