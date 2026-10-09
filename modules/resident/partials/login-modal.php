<?php
/**
 * The resident login dialog, opened by the data-login-modal-trigger button in partials/header.php and
 * included once by partials/footer.php. Login is modal-only: the form submits by fetch() to login.php,
 * which answers JSON ({ok:true, redirect} or {ok:false, error}, shown in #login-modal-error), so the
 * browser never navigates away. initLoginModal() in assets/js/ui.js handles open/close, focus,
 * backdrop clicks and auto-opening on ?login=1 (where require_resident_login() and destroy_session()
 * redirect).
 */

$modal_portal = $portal ?? (BASE_URL . '/modules/resident');
?>
<div class="modal-overlay" id="login-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="login-modal-title">
        <div class="login-modal-header">
            <button type="button" class="login-modal-close" aria-label="Close login" data-login-modal-close>&times;</button>
            <h2 id="login-modal-title" class="modal-title">Login</h2>
        </div>

        <div class="alert alert-error" id="login-modal-error" hidden></div>

        <div data-login-password-step>
        <form method="post" action="<?= esc($modal_portal) ?>/login.php" id="login-modal-form" data-otp-step-id="login-modal-otp">
            <?= csrf_input() ?>

            <div class="form-group">
                <label for="login-modal-username">Username or Email</label>
                <input type="text" id="login-modal-username" name="username" class="form-input" autocomplete="username" required autofocus>
            </div>

            <div class="form-group">
                <label for="login-modal-password">Password</label>
                <input type="password" id="login-modal-password" name="password" class="form-input" autocomplete="current-password" required>
                <a href="<?= esc($modal_portal) ?>/forgot-password.php" class="form-help">Forgot password?</a>
            </div>

            <div style="display: flex; flex-direction: column; gap: var(--spacing-8);">
                <button type="submit" class="btn btn-primary" style="width: 100%;">Log In</button>
            </div>
        </form>

        <p class="text-muted login-page-consent">
            By signing in, you're agreeing to our
            <a href="<?= esc($modal_portal) ?>/terms-of-service.php" target="_blank" rel="noopener">Terms of Service</a>
            and
            <a href="<?= esc($modal_portal) ?>/privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>.
        </p>

        <div style="display: flex; align-items: center; gap: var(--spacing-12); margin: var(--spacing-16) 0; color: var(--color-text-light); font-size: var(--font-size-small);">
            <span style="flex: 1; height: 1px; background-color: var(--color-border);"></span>
            <span>or</span>
            <span style="flex: 1; height: 1px; background-color: var(--color-border);"></span>
        </div>

        <a href="<?= esc($modal_portal) ?>/register.php" class="btn btn-secondary" style="display: block; text-align: center; width: 100%;">Create an Account</a>

        <?php // Cross-link to the separate staff login (2026-10). Only here, not on the home page or footer. ?>
        <p class="text-muted" style="text-align: center; margin: var(--spacing-16) 0 0; font-size: var(--font-size-small);">
            Barangay staff? <a href="<?= esc(BASE_URL) ?>/modules/admin/login.php">Sign in here</a>
        </p>
        </div>

        <?php // One-time code step (docs/plans/OTP_PLAN.md): hidden until login.php answers otp_required.
        render_otp_step('login-modal', $modal_portal . '/otp.php', null); ?>
    </div>
</div>

<style>
    .login-modal-header {
        position: relative;
        text-align: center;
        margin-bottom: var(--spacing-16);
    }

    .login-modal-header .modal-title {
        font-size: 36px;
        font-weight: var(--font-weight-bold);
        margin-bottom: 0;
    }

    .login-modal-close {
        position: absolute;
        top: 0;
        right: 0;
        background: none;
        border: none;
        font-size: 28px;
        cursor: pointer;
        padding: 0;
        color: var(--color-text);
        opacity: 0.7;
        transition: opacity 150ms ease;
        line-height: 1;
    }
    .login-modal-close:hover {
        opacity: 1;
    }
    .login-modal-close:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 2px;
        border-radius: var(--border-radius-sm);
    }
</style>
