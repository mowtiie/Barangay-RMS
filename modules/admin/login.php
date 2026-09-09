<?php
/**
 * =====================================================================
 * STAFF LOGIN — modules/admin/login.php
 * =====================================================================
 * Login page for the Record Management System side (System
 * Administrator, Barangay Chairman, Barangay Secretary, Barangay
 * Health Worker). Residents don't use this page — see
 * modules/resident/register.php for the public portal side.
 * =====================================================================
 */

require_once __DIR__ . '/../../includes/init.php';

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

    // trim() the username (people copy-paste with stray whitespace
    // sometimes) but deliberately do NOT trim the password — a
    // password legitimately containing a leading/trailing space (rare,
    // but possible) should still work exactly as the user set it.
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Invalid username or password.';
    } elseif (login_is_locked_out($username)) {
        // H2 — too many recent failures for this username + IP. Refuse
        // before touching the DB or running Argon2id, so a brute-force
        // loop gets no useful signal and no compute out of us.
        $error = 'Too many failed login attempts. Please wait '
            . LOGIN_LOCKOUT_WINDOW_MINUTES . ' minutes and try again.';
        error_log('Login lockout (staff): username=' . $username . ' ip=' . login_client_ip());
    } else {
        // get_user_from_db() uses a PDO prepared statement — the
        // username the user typed is never concatenated into SQL, so
        // there's no way for it to be interpreted as anything other
        // than a literal string to match, however it's crafted.
        $user = get_user_from_db($username);

        if ($user && verify_password($password, $user['password'])) {
            clear_login_attempts($username);
            create_session((int)$user['id'], $user['username'], $user['access_name']);
            log_activity((int)$user['id'], 'Logged in');
            header('Location: ' . admin_landing_url());
            exit;
        }

        // Wrong username or password — count it toward the lockout.
        record_failed_login($username);

        // -----------------------------------------------------------
        // SECURITY NOTE: same generic error either way.
        // We deliberately say "Invalid username or password" whether
        // the USERNAME didn't exist or the PASSWORD was wrong for a
        // real account. If we said "no such username" vs "wrong
        // password" separately, an attacker could use that difference
        // to enumerate which usernames are real accounts before even
        // attempting to guess a password — a much smaller, more
        // targetted attack surface than starting from nothing.
        // -----------------------------------------------------------
        $error = 'Invalid username or password.';

        if ($user) {
            // Username WAS a real account, so we have a valid users.id
            // to attach this to in user_logs.
            log_activity((int)$user['id'], 'Failed login attempt (wrong password)');
        } else {
            // Username doesn't exist -> there's no users.id we could
            // legally attach a user_logs row to (that column is
            // NOT NULL with a foreign key to users.id). Falling back
            // to PHP's own error log instead of silently dropping this
            // — see the GOTCHA note on log_activity() in helpers.php.
            error_log('Failed login attempt for unknown username: ' . $username);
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
         control (the path is guessable) — just keeps the administrative
         subsystem off the public web's index. -->
    <meta name="robots" content="noindex, nofollow">
    <title>Staff Login — Barangay Balibago RMS</title>
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/components.css">
    <link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/layout.css">
    <script>
        (function () {
            try {
                var t = localStorage.getItem('theme');
                if (t === 'light' || t === 'dark') {
                    document.documentElement.setAttribute('data-theme', t);
                }
            } catch (e) {}
        })();
    </script>
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
        }
        .login-card {
            background: var(--color-surface);
            padding: 32px;
            border-radius: 8px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.35);
            width: 100%;
            max-width: 400px;
        }
        .login-card h1 {
            text-align: center;
            margin-bottom: 24px;
            color: var(--color-accent-strong);
        }
        .login-card .form-group {
            margin-bottom: 20px;
        }
        .login-card button {
            width: 100%;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h1>Staff Login</h1>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= esc($error) ?></div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <?= csrf_input() ?>

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" class="form-input" required autofocus>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-input" required>
            </div>

            <button type="submit" class="btn btn-primary">Log In</button>
        </form>
    </div>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
