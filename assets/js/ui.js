/**
 * =====================================================================
 * UI INTERACTIVITY — assets/js/ui.js
 * =====================================================================
 * Basic client-side interactions: mobile navigation toggle, form
 * validation feedback, and destructive-action confirmations. This file
 * is pure JavaScript (no framework) so it loads fast and has zero
 * dependencies.
 *
 * Each function is self-contained and can be called or removed
 * independently. Comments explain what each one does and WHY it exists.
 * =====================================================================
 */

/**
 * MOBILE HAMBURGER MENU
 * On small screens (phone/tablet), the sidebar is hidden by default
 * and toggled open/closed by a hamburger menu button. This function
 * wires up that toggle, and auto-closes the sidebar when a link is
 * clicked (so navigating away doesn't leave the nav open).
 */
function initMobileMenu() {
    const hamburger = document.querySelector('.hamburger');
    const sidebar = document.querySelector('.sidebar');

    if (!hamburger || !sidebar) {
        return; // this page doesn't have a mobile menu, that's fine
    }

    // Toggle sidebar visibility when hamburger is clicked
    hamburger.addEventListener('click', function (e) {
        e.preventDefault();
        sidebar.classList.toggle('mobile-open');
    });

    // Auto-close sidebar when any link inside it is clicked
    // (so navigating doesn't leave it open)
    const sidebarLinks = sidebar.querySelectorAll('a');
    sidebarLinks.forEach(link => {
        link.addEventListener('click', function () {
            sidebar.classList.remove('mobile-open');
        });
    });

    // Close sidebar if user clicks outside of it
    document.addEventListener('click', function (e) {
        if (!sidebar.contains(e.target) && !hamburger.contains(e.target)) {
            sidebar.classList.remove('mobile-open');
        }
    });
}

/**
 * FORM VALIDATION FEEDBACK
 * When a user submits a form with errors, the controller bounces them
 * back to the form page. This function marks invalid inputs visually
 * (adds .is-invalid class) so they stand out. It's triggered by a
 * global class on the body after a failed validation.
 *
 * To use this: in your PHP error response, add class="is-invalid" to
 * any <input> that failed validation.
 */
function initFormValidation() {
    const forms = document.querySelectorAll('form');

    forms.forEach(form => {
        form.addEventListener('submit', function (e) {
            // Clear any previous validation marks
            const inputs = form.querySelectorAll('.form-input, input, select, textarea');
            inputs.forEach(input => {
                input.classList.remove('is-invalid');
            });

            // Let the browser's built-in validation run (required, email, etc.)
            // If there are HTML5 validation errors, show them
            if (!form.checkValidity()) {
                e.preventDefault();
                inputs.forEach(input => {
                    if (!input.checkValidity()) {
                        input.classList.add('is-invalid');
                        input.focus(); // focus the first invalid field
                    }
                });
            }
        });
    });
}

/**
 * RESIDENT PORTAL — MOBILE NAV TOGGLE
 * Mirrors initMobileMenu() above, but for the public-facing top navbar
 * (.resident-nav-menu) instead of the admin .sidebar — the two layouts
 * never appear on the same page, but they use different class names so
 * this needs its own small toggle rather than reusing the admin one.
 */
function initResidentNav() {
    const hamburger = document.querySelector('.resident-navbar .hamburger');
    const menu = document.querySelector('.resident-nav-menu');

    if (!hamburger || !menu) {
        return; // not a resident-portal page
    }

    hamburger.addEventListener('click', function (e) {
        e.preventDefault();
        menu.classList.toggle('mobile-open');
    });

    menu.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', function () {
            menu.classList.remove('mobile-open');
        });
    });
}

/**
 * RESIDENT PORTAL — NOTIFICATION BELL DROPDOWN
 * Toggles the unread-announcements panel open/closed. This is UI only —
 * the unread COUNT and the list it shows come from a server-side query
 * (see partials/header.php); no live/real-time updates yet, that's a
 * later pass per the phase notes.
 */
function initNotificationBell() {
    const toggle = document.querySelector('.bell-toggle');
    const dropdown = document.querySelector('.notification-dropdown');

    if (!toggle || !dropdown) {
        return; // not logged in / no bell on this page
    }

    toggle.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        dropdown.classList.toggle('open');
    });

    document.addEventListener('click', function (e) {
        if (!dropdown.contains(e.target) && !toggle.contains(e.target)) {
            dropdown.classList.remove('open');
        }
    });
}

/**
 * DESTRUCTIVE ACTION CONFIRMATION
 * Before letting an archive/delete button send its POST, ask the user
 * "Are you sure? This cannot be undone." This is the ONLY warning they
 * get, so make it clear and specific.
 *
 * Usage: add data-confirm="Custom message" to any button/form, and this
 * function wires up the dialog.
 */
function initDestructiveActions() {
    const buttons = document.querySelectorAll('[data-confirm]');

    buttons.forEach(button => {
        button.addEventListener('click', function (e) {
            const message = this.getAttribute('data-confirm');
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });

    // Also handle archive forms (look for action=archive in the form's action)
    const archiveForms = document.querySelectorAll(
        'form[action*="action=archive"]'
    );
    archiveForms.forEach(form => {
        form.addEventListener('submit', function (e) {
            const message = 'Archive this record? It will no longer appear in the active list.';
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });
}

/**
 * INITIALIZE ALL UI COMPONENTS
 * Call this once on page load to wire up all interactions. This is the
 * only function that gets called directly; all others are just defined.
 */
function initUI() {
    initMobileMenu();
    initResidentNav();
    initNotificationBell();
    initFormValidation();
    initDestructiveActions();
}

/**
 * Run on page load (after DOM is ready)
 */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initUI);
} else {
    // DOM is already ready (happens if this script is loaded at the end of the body)
    initUI();
}
