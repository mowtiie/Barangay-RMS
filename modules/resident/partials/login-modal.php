<?php
/**
 * =====================================================================
 * LOGIN MODAL — modules/resident/partials/login-modal.php
 * =====================================================================
 * Floating login dialog for the resident portal, triggered by the
 * data-login-modal-trigger button in the navbar (partials/header.php).
 * Included once by partials/footer.php so it appears on every resident-
 * facing page. The form posts directly to login.php (the actual auth
 * endpoint, which continues to exist as a full working page). On wrong
 * credentials, login.php doesn't redirect — it re-renders itself with
 * an $error, which means the browser navigates away from wherever the
 * modal was opened to the standalone login.php page. That's the accepted,
 * intentional trade-off (no AJAX, no backend changes) — the happy path
 * (correct password) navigates straight to the portal home instead.
 *
 * Behaviour (open/close/Escape) wired by assets/js/ui.js -> initLoginModal()
 * which also handles focus management and backdrop clicks.
 *
 * $portal and BASE_URL are already defined by init.php / header.php by
 * the time footer.php pulls this in; the ?? fallback keeps it safe if
 * something includes it standalone.
 * =====================================================================
 */

$modal_portal = $portal ?? (BASE_URL . '/modules/resident');
?>
<div class="modal-overlay" id="login-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="login-modal-title">
        <div class="login-modal-header">
            <button type="button" class="login-modal-close" aria-label="Close login" data-login-modal-close>&times;</button>
            <div class="login-modal-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4"></circle>
                    <path d="M4 20c0-4.4 3.6-8 8-8s8 3.6 8 8"></path>
                </svg>
            </div>
            <h2 id="login-modal-title" class="modal-title">Login</h2>
        </div>

        <form method="post" action="<?= esc($modal_portal) ?>/login.php">
            <?= csrf_input() ?>

            <div class="form-group">
                <label for="login-modal-username">Username or Email</label>
                <input type="text" id="login-modal-username" name="username" class="form-input" autocomplete="username" required autofocus>
            </div>

            <div class="form-group">
                <label for="login-modal-password">Password</label>
                <input type="password" id="login-modal-password" name="password" class="form-input" autocomplete="current-password" required>
            </div>

            <div style="display: flex; flex-direction: column; gap: var(--spacing-8);">
                <button type="submit" class="btn btn-primary" style="width: 100%;">Log In</button>
            </div>
        </form>

        <div style="display: flex; align-items: center; gap: var(--spacing-12); margin: var(--spacing-16) 0; color: var(--color-text-light); font-size: var(--font-size-small);">
            <span style="flex: 1; height: 1px; background-color: var(--color-border);"></span>
            <span>or</span>
            <span style="flex: 1; height: 1px; background-color: var(--color-border);"></span>
        </div>

        <a href="<?= esc($modal_portal) ?>/register.php" class="btn btn-secondary" style="display: block; text-align: center; width: 100%;">Create an Account</a>
    </div>
</div>

<style>
    .login-modal-header {
        position: relative;
        text-align: center;
        margin-bottom: var(--spacing-16);
    }

    .login-modal-icon {
        width: 64px;
        height: 64px;
        margin: 0 auto var(--spacing-12) auto;
        border-radius: 50%;
        background-color: var(--color-primary);
        color: var(--color-white);
        display: flex;
        align-items: center;
        justify-content: center;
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
