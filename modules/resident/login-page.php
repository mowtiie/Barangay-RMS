<?php
/**
 * Full-page resident login for narrow screens. On a narrow viewport initLoginModal() in
 * assets/js/ui.js sends the Login button (and the require_resident_login() ?login=1 bounce) here
 * instead of opening the modal (no address bar for a modal, and Back does not close it predictably).
 * It renders the form only; submitting reuses bindLoginForm() through initLoginPage(), so both
 * surfaces behave identically. Desktop keeps the modal. No already-logged-in redirect, like
 * register.php.
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/document-signatory.php';

$page_title = 'Resident Login | Barangay Balibago, Lian, Batangas';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header login-page-header">
    <img class="login-brand-seal" src="<?= esc(barangay_seal_src()) ?>" alt="<?= esc(BARANGAY_NAME) ?> seal">
    <h1>Welcome back</h1>
    <p class="text-muted">Login to your barangay account</p>
</div>

<div class="login-page-card">
    <div class="card">
        <div class="card-body">
            <div class="alert alert-error" id="login-page-error" hidden></div>

            <div data-login-password-step>
            <form method="post" action="<?= esc($portal) ?>/login.php" id="login-page-form" data-otp-step-id="login-page-otp">
                <?= csrf_input() ?>

                <div class="form-group">
                    <label for="login-page-username">Username or Email</label>
                    <input type="text" id="login-page-username" name="username" class="form-input" autocomplete="username" required autofocus>
                </div>

                <div class="form-group">
                    <label for="login-page-password">Password</label>
                    <input type="password" id="login-page-password" name="password" class="form-input" autocomplete="current-password" required>
                    <a href="<?= esc($portal) ?>/forgot-password.php" class="form-help">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%;">Log In</button>
            </form>

            <p class="text-muted login-page-consent">
                By signing in, you're agreeing to our
                <a href="<?= esc($portal) ?>/terms-of-service.php" target="_blank" rel="noopener">Terms of Service</a>
                and
                <a href="<?= esc($portal) ?>/privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.
            </p>

            <div style="display: flex; align-items: center; gap: var(--spacing-12); margin: var(--spacing-16) 0; color: var(--color-text-light); font-size: var(--font-size-small);">
                <span style="flex: 1; height: 1px; background-color: var(--color-border);"></span>
                <span>or</span>
                <span style="flex: 1; height: 1px; background-color: var(--color-border);"></span>
            </div>

            <a href="<?= esc($portal) ?>/register.php" class="btn btn-secondary" style="display: block; text-align: center; width: 100%;">Create an Account</a>

            </div>

            <?php // One-time code step (docs/plans/OTP_PLAN.md): hidden until login.php answers otp_required.
            render_otp_step('login-page', $portal . '/otp.php', null); ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
