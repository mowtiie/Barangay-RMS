<?php
/**
 * =====================================================================
 * STAFF LOGIN  modules/admin/login.php
 * =====================================================================
 * Login page for the Record Management System side (System
 * Administrator, Barangay Chairman, Barangay Secretary, Barangay
 * Health Worker). Residents don't use this page  see
 * modules/resident/register.php for the public portal side.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/document-signatory.php'; // document_image_data_uri() + barangay settings

// Barangay seal for the header (Barangay Settings, letterhead). Falls back
// to the bundled placeholder seal until a real one is uploaded.
$login_seal = document_image_data_uri(barangay_setting('seal_barangay'))
    ?? (BASE_URL . '/assets/images/seal-placeholder.svg');

// Support ?logout=1 (e.g. a "Logout" link elsewhere pointing here) by
// destroying the session before anything else runs. destroy_session()
// redirects and exits on its own.
if (isset($_GET['logout'])) {
    destroy_session();
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // -------------------------------------------------------------
    // STEP 1: CSRF check FIRST, before touching the database at all.
    // A request without a valid token never gets far enough to try a
    // username/password, no matter what it contains.
    // -------------------------------------------------------------
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
    }

    // trim() the identifier (people copy-paste with stray whitespace
    // sometimes) but deliberately do NOT trim the password  a
    // password legitimately containing a leading/trailing space (rare,
    // but possible) should still work exactly as the user set it.
    // "identifier" because the login field now accepts either a
    // username or an email (2026-09)  see get_user_from_db().
    $identifier = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = 'Invalid username or password.';
    } elseif (login_is_locked_out($identifier)) {
        // H2  too many recent failures for this identifier + IP. Refuse
        // before touching the DB or running Argon2id, so a brute-force
        // loop gets no useful signal and no compute out of us.
        $error = 'Too many failed login attempts. Please wait '
            . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.';
        error_log('Login lockout (staff): identifier=' . $identifier . ' ip=' . login_client_ip());
    } else {
        // get_user_from_db() uses a PDO prepared statement  whatever
        // the user typed is never concatenated into SQL, so there's no
        // way for it to be interpreted as anything other than a literal
        // string to match, however it's crafted.
        $user = get_user_from_db($identifier);

        if ($user && verify_password($password, $user['password'])) {
            // 2026-10 (docs/plans/OTP_PLAN.md): every staff role, System
            // Administrator included, enters a one-time code next, unless
            // this browser is a remembered device or OTP_ENABLED=0. The
            // failure counter is only cleared once the code is right, so
            // wrong codes keep counting toward the same lockout.
            $step = otp_login_begin($pdo, 'staff', $user, $identifier);
            if ($step['done']) {
                clear_login_attempts($identifier);
                header('Location: ' . $step['redirect']);
                exit;
            }
            $_SESSION['otp_pending']['state'] = $step['otp'];
            header('Location: ' . BASE_URL . '/modules/admin/verify-otp.php');
            exit;
        }

        // Wrong username/email or password  count it toward the lockout.
        record_failed_login($identifier);

        // -----------------------------------------------------------
        // SECURITY NOTE: same generic error either way.
        // We deliberately say "Invalid username or password" whether
        // the IDENTIFIER didn't match any account or the PASSWORD was
        // wrong for a real one. If we said "no such account" vs "wrong
        // password" separately, an attacker could use that difference
        // to enumerate which usernames/emails are real accounts before
        // even attempting to guess a password  a much smaller, more
        // targetted attack surface than starting from nothing.
        // -----------------------------------------------------------
        $error = 'Invalid username or password.';

        if ($user) {
            // Identifier WAS a real account, so we have a valid users.id
            // to attach this to in user_logs.
            log_activity((int)$user['id'], 'Failed login attempt (wrong password)');
        } else {
            // Identifier doesn't match any account -> there's no users.id
            // we could legally attach a user_logs row to (that column is
            // NOT NULL with a foreign key to users.id). Falling back
            // to PHP's own error log instead of silently dropping this
            //  see the GOTCHA note on log_activity() in helpers.php.
            error_log('Failed login attempt for unknown identifier: ' . $identifier);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Keep the staff login out of search-engine results. Not a security
         control (the path is guessable)  just keeps the administrative
         subsystem off the public web's index. -->
    <meta name="robots" content="noindex, nofollow">
    <title>Staff Login | <?= esc(BARANGAY_NAME) ?> RMS</title>
    <?php theme_boot(); ?>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }

        /* Same blurred-photo-backdrop treatment as the resident portal's
           hero (modules/resident/index.php .hero), adapted for a
           full-viewport page instead of a bounded section: position:fixed
           + inset:0 pins each layer to the viewport directly, so unlike
           .hero there's no need to oversize by 10px and clip via
           overflow:hidden on the container  body's own overflow:hidden
           doesn't reliably clip an absolutely-positioned overflowing
           child anyway (a body/html "propagate overflow to the viewport"
           quirk silently turns body's own used overflow back to visible,
           independent of what getComputedStyle reports), which is what
           happened here before this was switched to fixed positioning. */
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background-image: url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg'); /* fallback */
            background-image: image-set(url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.webp') type('image/webp'), url('<?= esc(BASE_URL) ?>/assets/images/hero-photo.jpg') type('image/jpeg'));
            background-size: cover;
            background-position: center;
            filter: blur(4px);
            z-index: -1;
        }

        body::after {
            content: '';
            position: fixed;
            inset: 0;
            background: linear-gradient(135deg, rgba(30, 58, 138, 0.75) 0%, rgba(59, 130, 246, 0.75) 100%);
            z-index: -1;
        }

        .login-card {
            background: var(--color-surface);
            padding: 32px;
            border-radius: 8px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.35);
            width: 100%;
            max-width: 400px;
        }
        .login-head {
            text-align: center;
            margin-bottom: 24px;
        }
        .login-seal {
            width: 72px;
            height: 72px;
            object-fit: contain;
            margin-bottom: 12px;
        }
        .login-card h1 {
            font-size: 36px;
            text-align: center;
            margin-bottom: 4px;
            color: var(--color-accent-strong);
        }
        .login-subtitle {
            margin: 0;
            font-size: var(--font-size-small);
            color: var(--color-text-light);
        }
        .login-capslock {
            margin: 6px 0 0;
            font-size: var(--font-size-small);
            color: var(--color-danger);
        }
        .login-notice {
            margin: 20px 0 0;
            padding-top: 16px;
            border-top: 1px solid var(--color-border);
            text-align: center;
            font-size: var(--font-size-small);
            color: var(--color-text-light);
        }
        .login-card .form-group {
            margin-bottom: 20px;
        }
        .login-card button {
            width: 100%;
        }
        .login-switch {
            margin: 20px 0 0;
            text-align: center;
            font-size: var(--font-size-small);
            color: var(--color-text-light);
        }

        /* Mobile: drop the boxed-card look  fields sit directly on the
           page instead of a second box floating over the blurred photo
           backdrop. That backdrop stays (same treatment as the resident
           portal's hero, see the comment on body::before above), so the
           heading/labels switch to white here for contrast against it
           the .form-input fields themselves keep their own white
           background regardless, so they're unaffected. */
        @media (max-width: 767.98px) {
            .login-card {
                background: none;
                box-shadow: none;
                border-radius: 0;
                max-width: none;
                width: 100%;
                padding: var(--spacing-24);
            }

            .login-card h1,
            .login-card label,
            .login-subtitle,
            .login-notice,
            .login-switch {
                color: var(--color-white);
            }
            .login-notice {
                border-top-color: rgba(255, 255, 255, 0.35);
            }
            .login-switch a {
                color: var(--color-white);
                text-decoration: underline;
            }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-head">
            <?php if ($login_seal): ?>
                <img class="login-seal" src="<?= $login_seal ?>" alt="<?= esc(BARANGAY_NAME) ?> seal">
            <?php endif; ?>
            <h1>Staff Sign-in</h1>
            <p class="login-subtitle">Record Management System &middot; <?= esc(BARANGAY_NAME) ?></p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error" role="alert" aria-live="assertive"><?= esc($error) ?></div>
        <?php endif; ?>

        <form method="post" action="login.php" id="staff-login-form">
            <?= csrf_input() ?>

            <div class="form-group">
                <label for="username">Username or Email</label>
                <input type="text" id="username" name="username" class="form-input" autocomplete="username" required autofocus>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-input" autocomplete="current-password" required aria-describedby="login-capslock">
                <p class="login-capslock" id="login-capslock" role="status" hidden>Caps Lock is on.</p>
            </div>

            <button type="submit" class="btn btn-primary" id="staff-login-submit">Log In</button>
        </form>

        <p class="login-notice">Authorized barangay personnel only. Sign-in activity is logged.</p>

        <!-- Cross-link to the separate resident login (2026-10): the portal
             home opens the resident login modal via ?login=1. -->
        <p class="login-switch">
            Resident? <a href="<?= esc(BASE_URL) ?>/modules/resident/index.php?login=1">Sign in to the portal</a>
        </p>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
    <script>
        (function () {
            var form = document.getElementById('staff-login-form');
            var button = document.getElementById('staff-login-submit');
            var password = document.getElementById('password');
            var hint = document.getElementById('login-capslock');

            // Block double-submits (each POST counts toward the lockout).
            form.addEventListener('submit', function () {
                button.disabled = true;
                button.textContent = 'Signing in…';
            });

            // Caps Lock hint while typing in the password field.
            function checkCaps(e) {
                if (typeof e.getModifierState === 'function') {
                    hint.hidden = !e.getModifierState('CapsLock');
                }
            }
            password.addEventListener('keydown', checkCaps);
            password.addEventListener('keyup', checkCaps);
            password.addEventListener('blur', function () { hint.hidden = true; });

            // Back/forward cache can restore the page with the button still disabled.
            window.addEventListener('pageshow', function () {
                button.disabled = false;
                button.textContent = 'Log In';
            });
        })();
    </script>
</body>
</html>
