/**
 * =====================================================================
 * UI INTERACTIVITY: assets/js/ui.js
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
 * =====================================================================
 * DARK MODE
 * =====================================================================
 * Storage: localStorage['theme'] holds 'light' or 'dark' when the user
 * has made an explicit choice; when it's absent the app follows the OS
 * (`prefers-color-scheme`), which the CSS handles on its own.
 *
 * The <html data-theme="..."> attribute is only set for an explicit
 * choice, never for "follow system", so all three states stay
 * distinct for the CSS in base.css.
 * =====================================================================
 */

/**
 * THEME BOOTSTRAP: runs immediately (not on DOMContentLoaded) so the
 * stored choice is applied as early as this script is reached. ui.js
 * loads at the end of <body>, so on the admin side there can be a brief
 * flash on a slow load if the stored choice differs from the OS setting;
 * the resident partials/header.php runs the same one-liner in <head> to
 * avoid it there. A dark-OS visitor with no stored choice never flashes
 * (the CSS @media rule covers first paint).
 */
(function bootstrapTheme() {
    try {
        var stored = localStorage.getItem('theme');
        if (stored === 'light' || stored === 'dark') {
            document.documentElement.setAttribute('data-theme', stored);
        }
    } catch (e) { /* storage blocked, fall back to the CSS @media rule */ }
})();

/** 'dark' or 'light', the theme actually showing right now. */
function currentTheme() {
    var explicit = document.documentElement.getAttribute('data-theme');
    if (explicit === 'dark' || explicit === 'light') {
        return explicit;
    }
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
}

var THEME_ICON_LIGHT = '<svg class="theme-toggle__icon theme-toggle__icon--light" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M6.3 17.7l-1.4 1.4M19.1 4.9l-1.4 1.4"/></svg>';
var THEME_ICON_DARK = '<svg class="theme-toggle__icon theme-toggle__icon--dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';

/**
 * DARK-MODE TOGGLE BUTTON
 * Adds one button to the page's navbar (.navbar-menu on admin,
 * .resident-nav-auth on the portal). Pages with neither, login, 404,
 * the document-verify page, get a small fixed pill instead so the
 * control is always reachable. Clicking flips the theme and stores the
 * choice; the icon (sun in dark mode, moon in light mode) shows what the
 * click will do. Styling: .theme-toggle in components.css.
 */
function initThemeToggle() {
    if (document.querySelector('.theme-toggle')) {
        return; // already added (defensive, initUI runs once)
    }

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-toggle';
    btn.innerHTML = THEME_ICON_LIGHT + THEME_ICON_DARK;

    function syncLabel() {
        var goingDark = currentTheme() === 'light';
        var label = goingDark ? 'Switch to dark mode' : 'Switch to light mode';
        btn.setAttribute('aria-label', label);
        btn.setAttribute('title', label);
    }
    syncLabel();

    btn.addEventListener('click', function () {
        var next = currentTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try {
            localStorage.setItem('theme', next);
        } catch (e) { /* choice won't persist, but the page still switches */ }
        syncLabel();
    });

    var navMenu = document.querySelector('.navbar-menu');
    var residentAuth = document.querySelector('.resident-nav-auth');

    if (navMenu) {
        navMenu.insertBefore(btn, navMenu.firstChild);
    } else if (residentAuth) {
        // Last, not first: on desktop it sits at the far right instead of
        // splitting the nav links from Register/Login. On phone the menu
        // stacks it as its own labelled row (components.css).
        residentAuth.appendChild(btn);
    } else {
        btn.classList.add('theme-toggle--floating');
        document.body.appendChild(btn);
    }
}

/**
 * Wraps everything inside .navbar-menu EXCEPT a notification bell into a
 * new .navbar-menu-panel child, built at runtime rather than in PHP
 * markup, so none of the dozens of admin/resident-portal pages sharing
 * this navbar shape needed editing. MUST run after initThemeToggle()
 * (so its JS-inserted button gets swept in too) and before
 * initMobileMenu() (which toggles .mobile-open on the panel now, not on
 * .navbar-menu itself, see that function's own comment).
 *
 * Why this exists: on mobile, .navbar-menu's only PERMANENT child is
 * the notification bell (admin), the resident portal's own bell lives
 * outside .navbar-menu entirely, see modules/resident/portal/partials/
 * header.php. Everything else (theme toggle, profile identity, Log
 * out) only exists to be revealed by the hamburger. Splitting that
 * part into its own wrapper lets the CSS position THAT wrapper as an
 * absolutely-positioned dropdown anchored to .navbar, completely
 * independent of .navbar-menu's own box, opening it no longer resizes
 * or repositions .navbar-menu at all, which is what stops the
 * notification bell from visibly jumping around when the menu opens
 * (it used to: .navbar-menu itself went width:100% on open, dragging
 * the bell inside it down into a second row along with everything
 * else).
 */
function initNavMenuPanel() {
    document.querySelectorAll('.navbar-menu').forEach(function (navMenu) {
        if (navMenu.querySelector('.navbar-menu-panel')) {
            return; // already wrapped (defensive, initUI runs once)
        }
        const bell = navMenu.querySelector(':scope > .notification-bell');
        const panel = document.createElement('div');
        panel.className = 'navbar-menu-panel';

        Array.from(navMenu.children).forEach(function (child) {
            if (child !== bell) {
                panel.appendChild(child);
            }
        });

        navMenu.appendChild(panel);
    });
}

/**
 * MOBILE HAMBURGER MENU
 * On small screens (phone/tablet), the sidebar is hidden by default
 * and toggled open/closed by a hamburger menu button. This function
 * wires up that toggle, and auto-closes the sidebar when a link is
 * clicked (so navigating away doesn't leave the nav open).
 *
 * RESIDENT PORTAL: also toggles the .navbar-menu-panel inside
 * .navbar-menu.resident-portal-menu on the same hamburger (profile +
 * logout, together with the sidebar; that portal's OWN bell lives
 * outside .navbar-menu and is unaffected either way).
 * ADMIN: also toggles the .navbar-menu-panel inside the plain
 * .navbar-menu (theme toggle, profile identity, Log out) the same way
 *  the notification bell is a separate, permanent sibling of that
 * panel (built by initNavMenuPanel(), which MUST run before this
 * function) and is never touched by any of this.
 * Defensive checks so the function works on both admin and resident pages.
 */
function sidebarBackdrop() {
    let el = document.querySelector('.sidebar-backdrop');
    if (!el) {
        el = document.createElement('div');
        el.className = 'sidebar-backdrop';
        document.body.appendChild(el);
    }
    return el;
}

function initMobileMenu() {
    const hamburger = document.querySelector('.hamburger');
    const sidebar = document.querySelector('.sidebar');
    const adminLayout = document.querySelector('.admin-layout');
    // The resident portal bar (.navbar--portal) keeps its account controls in the bar from 600px and in the
    // sidebar (an Account block, built below) under it, so its own panel is never toggled.
    const portalBar = document.querySelector('.navbar--portal');
    const residentPortalMenu = portalBar ? null : document.querySelector('.navbar-menu.resident-portal-menu > .navbar-menu-panel');
    // The staff bar has no dropdown panel on a phone: its drawer (the sidebar) carries an Account block instead.
    const staffBar = document.querySelector('.navbar--staff');
    const adminNavMenu = staffBar ? null : document.querySelector('.navbar-menu:not(.resident-portal-menu) > .navbar-menu-panel');
    // Only one of the two ever exists on a given page (admin vs. resident
    // portal) -- whichever it is, this is "the account panel", if any.
    const panel = residentPortalMenu || adminNavMenu;

    if (!hamburger || !sidebar) {
        return; // this page doesn't have a mobile menu, that's fine
    }

    /**
     * .navbar-menu-panel is position:absolute, anchored to .navbar,
     * deliberately so opening it never resizes .navbar-menu itself (see
     * initNavMenuPanel()'s docblock), but that also means it doesn't
     * push .admin-layout (sidebar + main content) down the way an
     * in-flow element would. Without this, the panel rendered ON TOP OF
     * the sidebar's own nav links instead of above them, since both
     * start at the same y-coordinate right below .navbar (bug reported
     * after the panel/bell rework shipped). Measuring the panel's actual
     * rendered height and pushing .admin-layout down by exactly that
     * much, only while the panel is open, only below the 768px
     * breakpoint where the panel is even position:absolute in the first
     * place, reserves precisely the space it's covering, no more.
     */
    function syncLayoutOffset() {
        if (!adminLayout) {
            return;
        }
        const isOpen = panel && panel.classList.contains('mobile-open') && window.innerWidth < 768;
        adminLayout.style.marginTop = isOpen ? panel.offsetHeight + 'px' : '';
    }

    const drawerBackdrop = staffBar ? sidebarBackdrop() : null;

    function syncOpenState() {
        const open = sidebar.classList.contains('mobile-open');
        hamburger.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (portalBar || staffBar) {
            document.body.classList.toggle('menu-open', open);
        }
        if (drawerBackdrop && window.innerWidth < 768) {
            drawerBackdrop.classList.toggle('is-open', open);
        }
    }

    function closeAll() {
        sidebar.classList.remove('mobile-open');
        if (residentPortalMenu) {
            residentPortalMenu.classList.remove('mobile-open');
        }
        if (adminNavMenu) {
            adminNavMenu.classList.remove('mobile-open');
        }
        syncLayoutOffset();
        syncOpenState();
    }

    // Toggle sidebar visibility when hamburger is clicked.
    // Also toggle the resident portal menu / admin navbar-menu if present
    // (whichever one this page has, together with the sidebar on the same tap).
    hamburger.addEventListener('click', function (e) {
        e.preventDefault();
        sidebar.classList.toggle('mobile-open');
        if (residentPortalMenu) {
            residentPortalMenu.classList.toggle('mobile-open');
        }
        if (adminNavMenu) {
            adminNavMenu.classList.toggle('mobile-open');
        }
        syncLayoutOffset();
        syncOpenState();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar.classList.contains('mobile-open')) {
            closeAll();
            hamburger.focus();
        }
    });

    // Auto-close sidebar when any link inside it is clicked
    // (so navigating doesn't leave it open)
    const sidebarLinks = sidebar.querySelectorAll('a');
    sidebarLinks.forEach(link => {
        link.addEventListener('click', closeAll);
    });

    if (portalBar) {
        buildPortalAccount(sidebar);
    }
    if (staffBar) {
        buildPortalAccount(sidebar, '.navbar--staff');
    }

    // Auto-close resident portal menu when any link inside it is clicked
    if (residentPortalMenu) {
        const menuLinks = residentPortalMenu.querySelectorAll('a');
        menuLinks.forEach(link => {
            link.addEventListener('click', closeAll);
        });
    }

    // Auto-close admin navbar-menu when its profile/logout links are clicked
    if (adminNavMenu) {
        const adminMenuLinks = adminNavMenu.querySelectorAll('a');
        adminMenuLinks.forEach(link => {
            link.addEventListener('click', closeAll);
        });
    }

    // Close sidebar + menu if user clicks outside of both
    document.addEventListener('click', function (e) {
        const isOutsideSidebar = !sidebar.contains(e.target);
        const isOutsideResidentMenu = !residentPortalMenu || !residentPortalMenu.contains(e.target);
        const isOutsideAdminMenu = !adminNavMenu || !adminNavMenu.contains(e.target);
        const isOutsideHamburger = !hamburger.contains(e.target);

        if (isOutsideSidebar && isOutsideResidentMenu && isOutsideAdminMenu && isOutsideHamburger) {
            closeAll();
        }
    });
}

/**
 * The Account block at the bottom of the resident portal's menu (the sidebar), shown below 600px only (CSS): the
 * theme switch, the username and Log out, copied from the bar so there is one source for each. The theme row clicks
 * the bar's own button, so the choice is stored the same way.
 */
function buildPortalAccount(sidebar, bar) {
    bar = bar || '.navbar--portal';
    const toggle = document.querySelector(bar + ' .theme-toggle');
    const identity = document.querySelector(bar + ' .navbar-identity');
    const logout = document.querySelector(bar + ' .navbar-menu-panel > a:last-child');
    if (sidebar.querySelector('.sidebar-account') || !toggle || !identity || !logout) {
        return;
    }

    function icon(paths) {
        return '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
    }
    const SUN = '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M6.3 17.7l-1.4 1.4M19.1 4.9l-1.4 1.4"/>';
    const MOON = '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>';
    const USER = '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>';
    const OUT = '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>';

    function row(href, paths, label) {
        const li = document.createElement('li');
        const a = document.createElement('a');
        a.href = href;
        a.innerHTML = icon(paths);
        const span = document.createElement('span');
        span.textContent = label;
        a.appendChild(span);
        li.appendChild(a);
        return { li: li, link: a, label: span };
    }

    const box = document.createElement('div');
    box.className = 'sidebar-account';
    const title = document.createElement('div');
    title.className = 'sidebar-account-title';
    title.textContent = 'Account';
    const list = document.createElement('ul');
    list.className = 'sidebar-menu';

    const theme = row('#', currentTheme() === 'dark' ? SUN : MOON, toggle.getAttribute('aria-label') || 'Switch theme');
    theme.link.addEventListener('click', function (e) {
        e.preventDefault();
        toggle.click();
        theme.label.textContent = toggle.getAttribute('aria-label') || 'Switch theme';
        theme.link.querySelector('svg').outerHTML = icon(currentTheme() === 'dark' ? SUN : MOON);
    });

    const who = row(identity.getAttribute('href') || '#', USER, identity.textContent.trim());
    const out = row(logout.getAttribute('href') || '#', OUT, logout.textContent.trim() || 'Log out');

    [theme, who, out].forEach(function (r) { list.appendChild(r.li); });
    box.appendChild(title);
    box.appendChild(list);
    sidebar.appendChild(box);
}

/**
 * DESKTOP SIDEBAR COLLAPSE
 * A slim icon-only rail (assets/css/layout.css's .sidebar-collapsed,
 * min-width:768px only), separate from the mobile hamburger above,
 * which fully shows/hides the sidebar and doesn't apply here since the
 * sidebar is always visible at this width anyway. State persists per
 * browser; admin-sidebar.php inlines a tiny synchronous script right
 * after <nav> to apply it before the rest of the sidebar paints, so
 * there's no flash of the full-width sidebar on load.
 */
function initSidebarCollapse() {
    const sidebar = document.querySelector('.sidebar');
    const toggle = document.querySelector('.sidebar-toggle');

    if (!sidebar || !toggle) {
        return;
    }

    // The staff sidebar is a 64px rail on a tablet; opening it there floats it over the page (with a backdrop)
    // instead of pushing the content, and that choice is not saved, so the desktop preference is untouched.
    const staff = sidebar.classList.contains('sidebar--staff');
    const tablet = window.matchMedia('(min-width: 768px) and (max-width: 1023.98px)');
    const isOverlay = function () { return staff && tablet.matches; };
    let backdrop = null;

    if (staff) {
        backdrop = sidebarBackdrop();
        backdrop.addEventListener('click', function () {
            if (isOverlay()) {
                setCollapsed(true);
            }
        });
    }

    function labelFor(collapsed) {
        return collapsed ? 'Expand sidebar' : 'Collapse sidebar';
    }

    function savedCollapsed() {
        try {
            const v = localStorage.getItem('sidebar:collapsed');
            return staff ? v === '1' : v !== '0';
        } catch (e) {
            return !staff;
        }
    }

    function apply(collapsed) {
        sidebar.classList.toggle('sidebar-collapsed', collapsed);
        sidebar.classList.toggle('sidebar-overlay', isOverlay() && !collapsed);
        if (backdrop) {
            backdrop.classList.toggle('is-open', isOverlay() && !collapsed);
        }
        toggle.setAttribute('aria-label', labelFor(collapsed));
        toggle.setAttribute('title', labelFor(collapsed));
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }

    function setCollapsed(collapsed) {
        apply(collapsed);
        if (isOverlay()) {
            return;
        }
        try {
            localStorage.setItem('sidebar:collapsed', collapsed ? '1' : '0');
        } catch (e) { /* storage blocked, state just won't persist */ }
    }

    apply(isOverlay() ? true : sidebar.classList.contains('sidebar-collapsed'));

    if (staff) {
        const onResize = function () { apply(isOverlay() ? true : savedCollapsed()); };
        if (tablet.addEventListener) {
            tablet.addEventListener('change', onResize);
        } else if (tablet.addListener) {
            tablet.addListener(onResize);
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && sidebar.classList.contains('sidebar-overlay')) {
                setCollapsed(true);
                toggle.focus();
            }
        });
    }

    toggle.addEventListener('click', function () {
        setCollapsed(!sidebar.classList.contains('sidebar-collapsed'));
    });

    // A 64px rail has no room for a flyout submenu, clicking a group's
    // icon while collapsed expands the sidebar and opens that group
    // instead of fighting the <details> element's native toggle.
    sidebar.querySelectorAll('.nav-group__summary').forEach(function (summary) {
        summary.addEventListener('click', function (e) {
            if (!sidebar.classList.contains('sidebar-collapsed')) {
                return;
            }
            e.preventDefault();
            setCollapsed(false);
            const details = summary.closest('details');
            if (details) {
                details.open = true;
            }
        });
    });
}

/**
 * COLLAPSIBLE SIDEBAR GROUPS
 * Each group in the staff sidebar is a <details data-group="reports">, and only one is open at a time.
 * Every page starts with the groups folded; the server opens only the group that holds the current page.
 * Nothing is remembered between pages, so a landing page such as My Profile always starts fully folded.
 */
function initNavGroups() {
    var groups = Array.prototype.slice.call(document.querySelectorAll('.sidebar .nav-group__details[data-group]'));

    try {
        localStorage.removeItem('navgroup:open');   // an earlier version remembered the last opened group
    } catch (e) { /* storage blocked: nothing to clear */ }

    groups.forEach(function (details) {
        details.addEventListener('toggle', function () {
            if (!details.open) {
                return;
            }
            groups.forEach(function (other) {
                if (other !== details && other.open) {
                    other.open = false;
                }
            });
        });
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
 * SUBMIT-BUTTON PROTECTION (prevents double-submit)
 * Once a POST form is really about to submit, every submit button of it is disabled with a spinner
 * (.is-submitting, components.css) and a second submit event is swallowed, so an impatient
 * double-click cannot file two payments, bookings or records. Buttons come back when the page is
 * restored from the back/forward cache (e.g. returning from the payment page) and after 15 s, in case
 * the response was a file download and the page never navigated. Forms that send via fetch() (chatbot,
 * login) handle their own busy state. data-no-submit-lock on a form opts out.
 */
function initSubmitProtection() {
    const SAFETY_MS = 15000;
    const forms = document.querySelectorAll('form[method="post"]:not([data-no-submit-lock])');

    function buttonsOf(form) {
        const own = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
        const linked = form.id
            ? Array.from(document.querySelectorAll('[form="' + form.id + '"]')).filter(function (b) { return b.type === 'submit'; })
            : [];
        return own.concat(linked);
    }

    function unlock(form) {
        form.dataset.submitting = '';
        buttonsOf(form).forEach(function (btn) {
            btn.disabled = false;
            btn.classList.remove('is-submitting');
            btn.removeAttribute('aria-busy');
        });
    }

    forms.forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.submitting === '1') {
                e.preventDefault();
                return;
            }
            // initFormValidation()'s listener cancels the submit when HTML5 validation fails; checkValidity()
            // is a live DOM check, so a form that is not going anywhere keeps its buttons.
            if (!form.checkValidity() || e.defaultPrevented) {
                return;
            }

            form.dataset.submitting = '1';
            // Deferred one tick: disabling synchronously inside a submit handler can, in some
            // browsers, drop the clicked button's name/value from the submission.
            setTimeout(function () {
                buttonsOf(form).forEach(function (btn) {
                    btn.disabled = true;
                    btn.setAttribute('aria-busy', 'true');
                    if (btn === e.submitter || buttonsOf(form).length === 1) {
                        btn.classList.add('is-submitting');
                    }
                });
            }, 0);
            setTimeout(function () { unlock(form); }, SAFETY_MS);
        });
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            forms.forEach(unlock);
        }
    });
}

/**
 * Short success messages become toasts (with an Undo button after an archive); errors stay as banners.
 */
function initAlertAutoDismiss() {
    const undoForm = document.getElementById('undo-offer');
    let region = null;

    function showToast(text, undo) {
        if (!region) {
            region = document.createElement('div');
            region.className = 'toast-region';
            region.setAttribute('role', 'status');
            region.setAttribute('aria-live', 'polite');
            document.body.appendChild(region);
        }
        const toast = document.createElement('div');
        toast.className = 'toast toast-success';
        const msg = document.createElement('span');
        msg.className = 'toast-message';
        msg.textContent = text;
        toast.appendChild(msg);

        if (undo) {
            const undoBtn = document.createElement('button');
            undoBtn.type = 'button';
            undoBtn.className = 'toast-action';
            undoBtn.textContent = 'Undo';
            undoBtn.addEventListener('click', function () { undo.requestSubmit(); });
            toast.appendChild(undoBtn);
        }
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-close';
        close.setAttribute('aria-label', 'Dismiss');
        close.textContent = '×';
        toast.appendChild(close);
        region.appendChild(toast);

        let timer = null;
        function dismiss() {
            clearTimeout(timer);
            toast.classList.add('toast-leaving');
            setTimeout(function () { toast.remove(); }, 300);
        }
        function arm() { timer = setTimeout(dismiss, undo ? 12000 : 5000); }
        close.addEventListener('click', dismiss);
        toast.addEventListener('mouseenter', function () { clearTimeout(timer); });
        toast.addEventListener('mouseleave', arm);
        toast.addEventListener('focusin', function () { clearTimeout(timer); });
        toast.addEventListener('focusout', arm);
        arm();
    }

    let shown = false;
    document.querySelectorAll('.alert-success').forEach(alert => {
        // Short plain confirmations become toasts. A long message, or one with a link or figures to read,
        // stays as a banner. Alerts inside a form or dialog are part of that page and stay too.
        // Hidden or empty ones are placeholders that other scripts fill later (the login-code step's info box).
        const text = alert.textContent.trim();
        if (alert.hidden || text === '' || alert.closest('form, .modal') || alert.children.length || text.length > 110) {
            return;
        }
        shown = true;
        showToast(text, undoForm);
        alert.remove();
    });
    if (undoForm && !shown) {
        showToast(undoForm.dataset.message || 'Done.', undoForm);
    }

    document.querySelectorAll('.alert-error').forEach(alert => {
        if (!alert.hasAttribute('role')) { alert.setAttribute('role', 'alert'); }
    });
}
/**
 * RESIDENT PORTAL: MOBILE NAV TOGGLE
 * Mirrors initMobileMenu() above, but for the public-facing top navbar
 * (.resident-nav-menu) instead of the admin .sidebar, the two layouts
 * never appear on the same page, but they use different class names so
 * this needs its own small toggle rather than reusing the admin one.
 */
function initResidentNav() {
    const hamburger = document.querySelector('.resident-navbar .hamburger');
    const menu = document.querySelector('.resident-nav-menu');

    if (!hamburger || !menu) {
        return; // not a resident-portal page
    }

    // aria-expanded drives both screen readers and the bars-to-X icon
    // (.hamburger[aria-expanded="true"] in components.css).
    function setOpen(open) {
        menu.classList.toggle('mobile-open', open);
        hamburger.setAttribute('aria-expanded', open ? 'true' : 'false');
        hamburger.setAttribute('aria-label', open ? 'Close menu' : 'Menu');
    }

    hamburger.addEventListener('click', function (e) {
        e.preventDefault();
        setOpen(!menu.classList.contains('mobile-open'));
    });

    menu.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', function () {
            setOpen(false);
        });
    });

    // Escape closes and hands focus back to the button that opened it.
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && menu.classList.contains('mobile-open')) {
            setOpen(false);
            hamburger.focus();
        }
    });

    // Tap anywhere outside the bar closes it.
    document.addEventListener('click', function (e) {
        if (menu.classList.contains('mobile-open') && !e.target.closest('.resident-header')) {
            setOpen(false);
        }
    });

    // Sticky header: tighter + stronger shadow once the page has moved
    // (.resident-header.is-scrolled in layout.css). Shrinking changes the
    // page height, which shifts scrollY; a single threshold made the bar
    // flip back and forth near it, so entering and leaving use different
    // offsets (hysteresis) wider than the height change.
    const header = document.querySelector('.resident-header');
    if (header) {
        const syncScrolled = function () {
            const y = window.scrollY;
            const scrolled = header.classList.contains('is-scrolled');
            if (!scrolled && y > 60) {
                header.classList.add('is-scrolled');
            } else if (scrolled && y < 8) {
                header.classList.remove('is-scrolled');
            }
        };
        syncScrolled();
        window.addEventListener('scroll', syncScrolled, { passive: true });
    }
}

/**
 * PUBLIC HEADER: PROFILE DROPDOWN (Profile / Log out)
 * modules/resident/partials/header.php's logged-in nav item: a small
 * menu instead of a link straight into the portal, so a resident can log
 * out from any public page (Home, Announcements, ...) without having to
 * go into the portal first. Same click-to-toggle / click-outside-closes
 * pattern as initNotificationBell() below, just simpler, two static
 * links, no unread state to track.
 */
function initProfileMenu() {
    const toggle = document.querySelector('.profile-menu-toggle');
    const dropdown = document.querySelector('.profile-dropdown');

    if (!toggle || !dropdown) {
        return; // guest, or a page without the public header
    }

    toggle.addEventListener('click', function (e) {
        // Below the mobile breakpoint the toggle is a real link straight
        // to Profile (see modules/resident/partials/header.php's own
        // comment on this), let it navigate normally instead of opening
        // the dropdown, which only shows "Log out" there anyway (its own
        // "Profile" link is CSS-hidden at that width, same destination).
        if (window.innerWidth < MOBILE_NAV_BREAKPOINT) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        const opening = !dropdown.classList.contains('open');
        dropdown.classList.toggle('open');
        toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
        if (!dropdown.contains(e.target) && !toggle.contains(e.target)) {
            dropdown.classList.remove('open');
            toggle.setAttribute('aria-expanded', 'false');
        }
    });
}

/**
 * Keeps a list or status panel current without a manual refresh (defense panel G11). Put data-autorefresh="<seconds>"
 * on the element to watch. The same page is fetched in the background (marked X-Auto-Refresh, so it neither extends
 * the idle timeout nor uses up a message); when that element's text or links changed, the page reloads once the person
 * is idle, or a note offers a reload while they are busy (typing, a dialog open, a row selected). The staff bell is
 * refreshed from the same fetch. Checking pauses while the tab is hidden and stops after repeated failures.
 * Staff lists also carry data-autorefresh-stream and data-autorefresh-sig: the page then listens to a Server-Sent
 * Events stream (modules/shared/events.php) and checks the moment the server says "changed"; the timed check stays
 * as the fallback and as a slow safety net while the stream is live.
 */
function initAutoRefresh() {
    var region = document.querySelector('[data-autorefresh]');
    if (!region) { return; }
    var seconds = Math.max(10, parseInt(region.getAttribute('data-autorefresh'), 10) || 45);
    var changed = false;
    var failures = 0;
    var timer = null;
    var note = null;
    var streamUrl = region.getAttribute('data-autorefresh-stream');
    var streamSig = region.getAttribute('data-autorefresh-sig') || '';
    var stream = null;
    var streamLive = false;
    var streamRetry = null;

    function sig(el) {
        var links = Array.prototype.map.call(el.querySelectorAll('a[href]'), function (a) { return a.getAttribute('href'); });
        return el.textContent.replace(/\s+/g, ' ').trim() + '|' + links.join(',');
    }
    var current = sig(region);

    function busy() {
        var a = document.activeElement;
        if (a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && a.type !== 'button' && a.type !== 'submit') { return true; }
        if (document.querySelector('.modal-overlay:not([hidden])')) { return true; }
        return !!region.querySelector('input[type="checkbox"]:checked');
    }

    function showNote() {
        if (note) { return; }
        note = document.createElement('div');
        note.className = 'alert alert-info';
        note.setAttribute('role', 'status');
        note.innerHTML = 'This page has new information. <a href="#">Refresh now</a>';
        note.querySelector('a').addEventListener('click', function (e) { e.preventDefault(); window.location.reload(); });
        region.parentNode.insertBefore(note, region);
    }

    function updateBell(doc) {
        var fresh = doc.querySelector('.notification-bell');
        var bell = document.querySelector('.notification-bell');
        if (!fresh || !bell || !fresh.querySelector('.staff-notif-header')) { return; }
        var toggle = bell.querySelector('.bell-toggle');
        var oldBadge = toggle.querySelector('.badge-count');
        var newBadge = fresh.querySelector('.bell-toggle .badge-count');
        if (oldBadge) { oldBadge.remove(); }
        if (newBadge) { toggle.appendChild(document.importNode(newBadge, true)); }
        bell.querySelector('.notification-dropdown').innerHTML = fresh.querySelector('.notification-dropdown').innerHTML;
    }

    function check() {
        if (document.hidden) { return Promise.resolve(); }
        return fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Auto-Refresh': '1' } })
            .then(function (res) {
                if (res.redirected && new URL(res.url).pathname !== window.location.pathname) {
                    window.location.reload(); // signed out: show the login page
                    return null;
                }
                if (!res.ok) { throw new Error('status ' + res.status); }
                return res.text();
            })
            .then(function (html) {
                if (typeof html !== 'string') { return; }
                failures = 0;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                updateBell(doc);
                var fresh = doc.querySelector('[data-autorefresh]');
                if (!fresh || sig(fresh) !== current) { changed = true; }
                if (fresh && fresh.getAttribute('data-autorefresh-sig')) {
                    streamSig = fresh.getAttribute('data-autorefresh-sig');
                }
            })
            .catch(function () { failures += 1; });
    }

    function stopStream() {
        if (stream) { stream.close(); }
        stream = null;
        streamLive = false;
    }

    function startStream() {
        if (!streamUrl || !window.EventSource || stream || changed || document.hidden || failures >= 5) { return; }
        clearTimeout(streamRetry);
        stream = new EventSource(streamUrl + '&sig=' + encodeURIComponent(streamSig));
        stream.addEventListener('ready', function () { streamLive = true; });
        stream.addEventListener('changed', function () {
            stopStream();
            clearTimeout(timer);
            tick();
        });
        stream.addEventListener('end', function () { stopStream(); startStream(); });
        stream.addEventListener('busy', function () {
            stopStream();
            streamRetry = setTimeout(startStream, 120000);
        });
        stream.onerror = function () {
            stopStream();
            streamRetry = setTimeout(startStream, 60000);
        };
    }

    function tick() {
        (changed ? Promise.resolve() : check()).then(function () {
            if (changed) {
                if (!busy()) { window.location.reload(); return; }
                showNote();
            }
            if (!changed) { startStream(); }
            if (failures < 5) {
                var wait = changed ? 5 : (streamLive ? 300 : seconds);
                timer = setTimeout(tick, wait * 1000);
            }
        });
    }

    timer = setTimeout(tick, seconds * 1000);
    startStream();
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stopStream();
        } else {
            clearTimeout(timer);
            tick();
        }
    });
}

/**
 * NOTIFICATION BELL DROPDOWN
 * Toggles the panel open/closed. The count and the list come from the server (the portal header, or the staff bell).
 * The staff bell drops its badge when opened; the resident bell (data-keep-badge) keeps it until the announcements page
 * or the item it names has been opened.
 */
function initNotificationBell() {
    const bell = document.querySelector('.notification-bell');
    const toggle = document.querySelector('.bell-toggle');
    const dropdown = document.querySelector('.notification-dropdown');

    if (!bell || !toggle || !dropdown) {
        return; // not logged in / no bell on this page
    }

    function dropBadge() {
        const badge = bell.querySelector('.badge-count');
        if (badge) badge.remove();
    }

    // Below 768px (components.css switches the dropdown to position:fixed
    // at that breakpoint) the bell can end up anywhere near the left edge
    // of the stacked mobile nav, so a CSS-only `right: 0` anchor would run
    // the panel off the edge of the screen. Anchor it under the bell's
    // actual position instead, clamped so it never runs off either side.
    function positionDropdownForMobile() {
        if (window.innerWidth >= 768) {
            dropdown.style.left = '';
            dropdown.style.top = '';
            return;
        }
        const r = toggle.getBoundingClientRect();
        const maxLeft = window.innerWidth - dropdown.offsetWidth - 16;
        dropdown.style.left = Math.max(16, Math.min(r.left, maxLeft)) + 'px';
        dropdown.style.top = (r.bottom + 8) + 'px';
    }

    toggle.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        const opening = !dropdown.classList.contains('open');
        dropdown.classList.toggle('open');
        if (opening) {
            if (!bell.hasAttribute('data-keep-badge')) { dropBadge(); }
            positionDropdownForMobile();
        }
    });

    document.addEventListener('click', function (e) {
        if (!dropdown.contains(e.target) && !toggle.contains(e.target)) {
            dropdown.classList.remove('open');
        }
    });
}

/**
 * FAQ CHATBOT WIDGET (MODULE_SPEC.md 1.2)
 * Floating bubble on every resident page (rendered by
 * modules/resident/chatbot/widget.php via partials/footer.php). Toggles
 * the chat window, POSTs the typed message to chatbot/controller.php,
 * and appends the JSON reply. No-ops on pages without the widget.
 *
 * Bot replies are inserted as innerHTML, safe because the controller
 * only ever returns canned strings from includes/chatbot-rules.php, or
 * (for a document-request ref-code lookup, added 2026-09) PHP-escaped
 * DB values plus a validated/escaped copy of the code the visitor typed
 *  never raw, unescaped user input either way. The user's own message
 * is inserted as textContent.
 */
function initChatbot() {
    const root = document.getElementById('chatbot');
    if (!root) {
        return; // not a resident-portal page
    }

    const toggle = root.querySelector('.chatbot-toggle');
    const closeBtn = root.querySelector('.chatbot-close');
    const messages = root.querySelector('.chatbot-messages');
    const form = root.querySelector('.chatbot-form');
    const input = root.querySelector('#chatbot-text');
    const suggestions = root.querySelector('.chatbot-suggestions');
    const endpoint = root.dataset.endpoint;
    const csrf = root.dataset.csrf;

    function openChat() {
        root.classList.add('chatbot--open');
        toggle.setAttribute('aria-expanded', 'true');
        input.focus();
    }
    function closeChat() {
        root.classList.remove('chatbot--open');
        toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function () {
        if (root.classList.contains('chatbot--open')) {
            closeChat();
        } else {
            openChat();
        }
    });
    closeBtn.addEventListener('click', closeChat);

    function addMessage(content, who, asHtml) {
        const el = document.createElement('div');
        el.className = 'chatbot-msg chatbot-msg--' + who;
        if (asHtml) {
            el.innerHTML = content;
        } else {
            el.textContent = content;
        }
        messages.appendChild(el);
        messages.scrollTop = messages.scrollHeight;
        return el;
    }

    let busy = false;

    function sendMessage(text) {
        if (!text || busy) {
            return;
        }

        // The suggestion chips are a first-message affordance only, once
        // the visitor has asked anything (chip or typed), they'd just be
        // clutter sitting above the rest of the conversation.
        if (suggestions) {
            suggestions.remove();
        }

        addMessage(text, 'user', false);
        input.value = '';
        busy = true;

        const typing = addMessage('…', 'bot', false);
        typing.classList.add('chatbot-msg--typing');

        const body = new URLSearchParams();
        body.append('csrf_token', csrf);
        body.append('message', text);

        fetch(endpoint, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                typing.remove();
                addMessage(
                    data && data.reply ? data.reply : 'Sorry, something went wrong. Please try again.',
                    'bot',
                    true
                );
            })
            .catch(function () {
                typing.remove();
                addMessage("I couldn't reach the server. Please check your connection and try again.", 'bot', false);
            })
            .finally(function () {
                busy = false;
                input.focus();
            });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage(input.value.trim());
    });

    if (suggestions) {
        suggestions.querySelectorAll('.chatbot-suggestion').forEach(function (btn) {
            btn.addEventListener('click', function () {
                sendMessage(btn.dataset.q);
            });
        });
    }
}

/**
 * PASSWORD SHOW/HIDE TOGGLE
 * Wraps every password field on the page with an eye-icon button that
 * toggles the input between type="password" and type="text", so users
 * can check what they typed before submitting (login, registration,
 * "add staff user" forms, etc.). Applied automatically to every
 * input[type="password"] found, no per-page markup needed, see the
 * .password-field / .password-toggle rules in components.css.
 */
const PASSWORD_EYE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
const PASSWORD_EYE_OFF_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a21.62 21.62 0 0 1 5.06-6.06M9.9 4.24A10.4 10.4 0 0 1 12 4c7 0 11 8 11 8a21.6 21.6 0 0 1-2.61 3.94M14.12 14.12a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';

function initPasswordToggle() {
    const passwordInputs = document.querySelectorAll('input[type="password"]');

    passwordInputs.forEach(input => {
        // Skip inputs already wrapped (defensive, shouldn't normally re-run)
        if (input.parentElement.classList.contains('password-field')) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'password-field';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'password-toggle';
        toggle.setAttribute('aria-label', 'Show password');
        toggle.innerHTML = PASSWORD_EYE_ICON;
        wrapper.appendChild(toggle);

        toggle.addEventListener('click', function () {
            const nowShowing = input.type === 'password';
            input.type = nowShowing ? 'text' : 'password';
            toggle.innerHTML = nowShowing ? PASSWORD_EYE_OFF_ICON : PASSWORD_EYE_ICON;
            toggle.setAttribute('aria-label', nowShowing ? 'Hide password' : 'Show password');
        });
    });
}

/**
 * IMAGE LIGHTBOX
 * Click any [data-lightbox] image (announcement infographics, mainly) to
 * see it full-screen at its real size. Click the overlay or press Escape
 * to close. One overlay element is reused for every image on the page.
 */
function initLightbox() {
    const triggers = document.querySelectorAll('img[data-lightbox]');
    if (!triggers.length) {
        return;
    }

    let overlay = null;

    function close() {
        if (overlay) {
            overlay.remove();
            overlay = null;
        }
    }

    function open(src, alt) {
        close();
        overlay = document.createElement('div');
        overlay.className = 'lightbox';

        const full = document.createElement('img');
        full.src = src;
        full.alt = alt || '';
        overlay.appendChild(full);

        overlay.addEventListener('click', close);
        document.body.appendChild(overlay);
    }

    triggers.forEach(img => {
        img.addEventListener('click', function () {
            open(img.currentSrc || img.src, img.alt);
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            close();
        }
    });
}

/**
 * IMAGE UPLOAD PREVIEW
 * Show a thumbnail of the chosen file next to a file input marked
 * [data-image-preview] before the form is submitted, used on the admin
 * announcement form so staff can confirm the infographic they picked.
 */
function initImagePreview() {
    const inputs = document.querySelectorAll('input[type="file"][data-image-preview]');

    inputs.forEach(input => {
        const preview = document.createElement('img');
        preview.className = 'image-preview';
        preview.hidden = true;
        preview.alt = 'Selected image preview';
        // No `display` here, an inline display value beats the [hidden]
        // attribute's UA display:none no matter which comes first, so
        // preview.hidden = true would otherwise still show a broken-image
        // icon before any file is picked. Set display:block only once we
        // actually unhide it, below.
        preview.style.cssText = 'max-width:280px;margin-top:8px;border-radius:6px;';
        input.parentNode.insertBefore(preview, input.nextSibling);

        input.addEventListener('change', function () {
            const file = input.files && input.files[0];
            if (!file || !file.type.startsWith('image/')) {
                preview.hidden = true;
                preview.style.display = '';
                preview.removeAttribute('src');
                return;
            }
            const reader = new FileReader();
            reader.onload = function (e) {
                preview.src = e.target.result;
                preview.hidden = false;
                preview.style.display = 'block';
            };
            reader.readAsDataURL(file);
        });
    });
}

/**
 * GENERIC SEARCHABLE COMBOBOX
 * A text input that filters a dropdown list of options and writes the
 * chosen one's value into a hidden field, same submitted-value shape
 * as a plain <select>, but usable when the option list is long enough
 * that scrolling a flat dropdown becomes the bottleneck (first need:
 * Resident Records' Household field, modules/admin/residents/_form.php).
 * No-op on a page with no [data-combobox] element.
 *
 * Markup contract:
 *   <div data-combobox data-options="<id of a JSON script tag>">
 *     <input type="text" ...>                    the visible search box
 *     <input type="hidden" data-combobox-value>   what actually submits
 *     <ul data-combobox-list role="listbox" hidden></ul>
 *   </div>
 *   <script type="application/json" id="...">
 *     [{"id": 1, "label": "shown in the list + filled into the input on pick", "search": "lowercased text matched against"}]
 *   </script>
 *
 * The hidden input is the only source of truth for what's submitted:
 * choosing an option is the only thing that ever sets it, and every
 * keystroke in the search box clears it first, so it's never possible
 * to submit a typed string that doesn't correspond to an actual option
 * (matches what a native <select> already guarantees).
 */
function initCombobox() {
    document.querySelectorAll('[data-combobox]').forEach(wrapper => {
        const dataEl = document.getElementById(wrapper.dataset.options || '');
        const input = wrapper.querySelector('input[type="text"]');
        const hidden = wrapper.querySelector('[data-combobox-value]');
        const list = wrapper.querySelector('[data-combobox-list]');
        if (!dataEl || !input || !hidden || !list) {
            return;
        }

        let options;
        try {
            options = JSON.parse(dataEl.textContent);
        } catch (e) {
            return;
        }

        let visible = [];
        let activeIndex = -1;

        function updateActive(items) {
            items.forEach((li, i) => li.classList.toggle('is-active', i === activeIndex));
            if (activeIndex >= 0 && items[activeIndex]) {
                items[activeIndex].scrollIntoView({ block: 'nearest' });
            }
        }

        function choose(option) {
            hidden.value = String(option.id);
            input.value = option.label;
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
        }

        function render(query) {
            const q = query.trim().toLowerCase();
            visible = q === '' ? options : options.filter(o => o.search.indexOf(q) !== -1);
            activeIndex = -1;
            list.innerHTML = '';

            if (visible.length === 0) {
                const empty = document.createElement('li');
                empty.className = 'combobox-empty';
                empty.textContent = 'No matches.';
                list.appendChild(empty);
            } else {
                // Cap the DOM work for a very large option list, the search
                // box has already narrowed it, 50 rows is plenty to scroll.
                visible.slice(0, 50).forEach((o, i) => {
                    const li = document.createElement('li');
                    li.textContent = o.label;
                    li.setAttribute('role', 'option');
                    if (String(o.id) === hidden.value) {
                        li.setAttribute('aria-selected', 'true');
                    }
                    // mousedown, not click: fires before the input's blur
                    // handler below hides the list, so the pick isn't lost.
                    li.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        choose(o);
                    });
                    list.appendChild(li);
                });
            }

            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        input.addEventListener('input', function () {
            hidden.value = '';
            render(input.value);
        });

        input.addEventListener('focus', function () {
            // Query on the CURRENT value, not '', would filter a pre-filled
            // field (editing an existing pick) against its own formatted
            // label, which the search index was never built to match
            // verbatim, and show "No matches" the instant someone tabs
            // in. Show every option instead, and select the text so the
            // first keystroke naturally replaces the old pick.
            input.select();
            render('');
        });

        input.addEventListener('blur', function () {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
        });

        input.addEventListener('keydown', function (e) {
            if (list.hidden && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                render(input.value);
                return;
            }
            const items = list.querySelectorAll('li[role="option"]');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (items.length === 0) {
                    return;
                }
                activeIndex = Math.min(activeIndex + 1, items.length - 1);
                updateActive(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (items.length === 0) {
                    return;
                }
                activeIndex = Math.max(activeIndex - 1, 0);
                updateActive(items);
            } else if (e.key === 'Enter') {
                if (activeIndex >= 0 && visible[activeIndex]) {
                    e.preventDefault();
                    choose(visible[activeIndex]);
                }
            } else if (e.key === 'Escape') {
                list.hidden = true;
                input.setAttribute('aria-expanded', 'false');
            }
        });
    });
}

/**
 * ANNOUNCEMENT RICH-TEXT EDITOR
 * Wraps the Quill editor (assets/js/vendor/quill.min.js, loaded before
 * this file on modules/admin/announcements/form.php only) over the
 * hidden #announcement_desc field that actually gets posted. The
 * toolbar is deliberately configured to produce EXACTLY the tags
 * includes/html-sanitizer.php's ANNOUNCEMENT_HTML_ALLOWED_TAGS allows 
 * no color/font/image/table buttons, so there's no gap between what a
 * staff member can format and what survives the server-side sanitizer.
 *
 * That sanitizer, not this editor, is the actual security boundary: the
 * starting content passed to quill.clipboard.dangerouslyPasteHTML()
 * below always comes from PHP's sanitize_announcement_html() (see the
 * comment in _form.php next to $desc_html), never from an unsanitized
 * source, its name is Quill's own warning that this is exactly the
 * kind of call that must only ever receive already-sanitized HTML.
 */
function initAnnouncementEditor() {
    const root = document.querySelector('[data-rich-editor-canvas]');
    if (!root || typeof Quill === 'undefined') {
        return;
    }

    const hidden = document.getElementById('announcement_desc');
    const errorEl = document.getElementById('announcement-editor-error');
    const wrapper = root.closest('[data-rich-editor]'); // the bordered outer box, Quill re-purposes `root` itself into .ql-container
    const form = root.closest('form');
    const initialTemplate = document.getElementById('announcement-editor-initial');

    const quill = new Quill(root, {
        theme: 'snow',
        placeholder: 'Write the announcement…',
        modules: {
            toolbar: [
                ['bold', 'italic', 'underline'],
                [{ header: 3 }, 'blockquote'],
                [{ list: 'ordered' }, { list: 'bullet' }],
                ['link'],
            ],
        },
        formats: ['bold', 'italic', 'underline', 'header', 'blockquote', 'list', 'link'],
    });

    if (initialTemplate && initialTemplate.innerHTML.trim() !== '') {
        // dangerouslyPasteHTML(), not root.innerHTML = ..., because only
        // this routes the HTML through Quill's own HTML-to-Delta
        // conversion, assigning innerHTML directly leaves Quill unaware
        // the content is a real list/heading/etc. (no numbering shown,
        // wrong toolbar active-state), and re-saving without ever
        // touching that content would then serialize it back out
        // WITHOUT the list markup that was actually stored.
        quill.clipboard.dangerouslyPasteHTML(initialTemplate.innerHTML);
    }

    const MAX_LENGTH = 5000; // mirrors validate_announcement_input() in controller.php

    function clearError() {
        if (errorEl) {
            errorEl.hidden = true;
        }
        if (wrapper) {
            wrapper.classList.remove('is-invalid');
        }
    }

    function showError(message) {
        if (errorEl) {
            errorEl.querySelector('small').textContent = message;
            errorEl.hidden = false;
        }
        if (wrapper) {
            wrapper.classList.add('is-invalid');
        }
    }

    quill.on('text-change', clearError);

    if (form) {
        form.addEventListener('submit', function (e) {
            hidden.value = quill.root.innerHTML;

            const plainText = quill.getText().trim(); // getText() always ends in "\n", trim() drops it
            if (plainText === '') {
                e.preventDefault();
                showError('Details are required.');
                quill.focus();
            } else if (plainText.length > MAX_LENGTH) {
                e.preventDefault();
                showError(`Details must be ${MAX_LENGTH} characters or fewer (currently ${plainText.length}).`);
                quill.focus();
            }
        });
    }
}

/**
 * DESTRUCTIVE ACTION CONFIRMATION
 * Before letting an archive/delete button send its POST, ask the user
 * "Are you sure? This cannot be undone." This is the ONLY warning they
 * get, so make it clear and specific.
 *
 * Usage: add data-confirm="Custom message" to any button/form, and this
 * function wires up the dialog. Uses the same .modal-overlay/.modal
 * markup as the list-page bulk-action confirm (includes/list-controls.php)
 * for a consistent look, but builds its own copy on demand, most pages
 * with a data-confirm button (permissions, backup/restore, court
 * reservation approval) never call render_list_toolbar() and so never
 * get that markup from PHP.
 */
function initDestructiveActions() {
    const buttons = document.querySelectorAll('[data-confirm]');
    const archiveForms = document.querySelectorAll('form[action*="action=archive"]');
    if (!buttons.length && !archiveForms.length) {
        return;
    }

    let modal = null;
    let pendingConfirm = null;

    function buildModal() {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.hidden = true;
        overlay.innerHTML =
            '<div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirm-modal-title">' +
                '<h2 class="modal-title" id="confirm-modal-title">Confirm</h2>' +
                '<p class="modal-body"></p>' +
                '<div class="modal-actions">' +
                    '<button type="button" class="btn btn-secondary" data-confirm-modal-cancel>Cancel</button>' +
                    '<button type="button" class="btn btn-primary" data-confirm-modal-confirm>Confirm</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(overlay);

        overlay.querySelector('[data-confirm-modal-cancel]').addEventListener('click', closeModal);
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) { closeModal(); }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !overlay.hidden) { closeModal(); }
        });
        overlay.querySelector('[data-confirm-modal-confirm]').addEventListener('click', function () {
            const fn = pendingConfirm;
            closeModal();
            if (fn) { fn(); }
        });
        return overlay;
    }

    function closeModal() {
        if (modal) { modal.hidden = true; }
        pendingConfirm = null;
    }

    // Echo the triggering button's own weight (danger/secondary/primary)
    // onto the modal's Confirm button instead of a one-size-fits-all color.
    function openModal(message, confirmClass, onConfirm, title, label) {
        if (!modal) { modal = buildModal(); }
        modal.querySelector('#confirm-modal-title').textContent = title || 'Please confirm';
        modal.querySelector('.modal-body').textContent = message;
        const ok = modal.querySelector('[data-confirm-modal-confirm]');
        ok.className = 'btn ' + confirmClass;
        ok.textContent = label || 'Confirm';
        pendingConfirm = onConfirm;
        modal.hidden = false;
        modal.querySelector('[data-confirm-modal-cancel]').focus();
    }

    buttons.forEach(button => {
        button.addEventListener('click', function (e) {
            const when = this.getAttribute('data-confirm-when');
            if (when && this.form && !(this.form.matches(when) || this.form.querySelector(when))) {
                return;
            }
            e.preventDefault();
            if (this.form && !this.form.reportValidity()) {
                return;
            }
            const message = this.getAttribute('data-confirm');
            const confirmClass = this.classList.contains('btn-danger') ? 'btn-danger'
                : this.classList.contains('btn-secondary') ? 'btn-secondary'
                : 'btn-primary';
            openModal(message, confirmClass, () => {
                if (this.form) {
                    this.form.requestSubmit(this);
                } else if (this.tagName === 'A' && this.href) {
                    window.location.href = this.href;
                }
            }, this.getAttribute('data-confirm-title'), this.getAttribute('data-confirm-label'));
        });
    });

    // Also handle archive forms (look for action=archive in the form's action)
    archiveForms.forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            openModal('Archive this record? It will no longer appear in the active list.', 'btn-danger', () => form.submit());
        });
    });
}

/**
 * ADMIN LIST SELECTION + ABOVE-TABLE ACTION TOOLBAR
 * List pages (Residents, Households, the e-service queues, …) no longer
 * put Edit/Archive/View buttons in every row. Instead each row has a
 * checkbox and the actions live in a toolbar above the table (rendered
 * by includes/list-controls.php). This wires the two together:
 *   - the header "select all" checkbox ticks/unticks every row on the page
 *   - clicking anywhere on a row (not a link) toggles its checkbox
 *   - a selected row gets .is-selected (highlight)
 *   - single-row buttons (data-sel-mode="single") enable ONLY at exactly
 *     one selected, then navigate to data-sel-href with {id} filled in
 *   - bulk buttons (data-sel-mode="bulk") enable at one or more selected
 *     and open the confirm modal; on confirm they post the matching
 *     hidden <form> with one <input name="ids[]"> per selected row
 * No-ops on any page without a <table data-selectable>.
 */
function initRowLinks() {
    document.querySelectorAll('table[data-row-links] tbody tr[data-href]').forEach(tr => {
        tr.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, label, select, textarea')) {
                return;
            }
            if (window.getSelection && String(window.getSelection())) {
                return;
            }
            window.location.href = tr.dataset.href;
        });
    });
}

function initTableSelection() {
    const table = document.querySelector('table[data-selectable]');
    const toolbar = document.querySelector('[data-selection-toolbar]');
    if (!table || !toolbar) {
        return;
    }

    const selectAll = table.querySelector('.row-select-all');
    const modal = document.querySelector('[data-selection-modal]');
    const countEl = toolbar.querySelector('[data-selection-count]');
    const actionButtons = Array.from(toolbar.querySelectorAll('[data-sel-action]'));

    const rowBoxes = () => Array.from(table.querySelectorAll('tbody .row-select'));
    const selectedBoxes = () => rowBoxes().filter(cb => cb.checked);

    function refresh() {
        const selected = selectedBoxes();
        const count = selected.length;

        rowBoxes().forEach(cb => {
            const tr = cb.closest('tr');
            if (tr) {
                tr.classList.toggle('is-selected', cb.checked);
            }
        });

        if (countEl) {
            countEl.textContent = count === 0 ? 'No rows selected' : count + ' selected';
        }

        if (selectAll) {
            const all = rowBoxes();
            selectAll.checked = all.length > 0 && count === all.length;
            selectAll.indeterminate = count > 0 && count < all.length;
        }

        actionButtons.forEach(btn => {
            const mode = btn.dataset.selMode;
            let enabled = false;
            if (mode === 'single') {
                enabled = count === 1;
            } else if (mode === 'bulk') {
                enabled = count >= 1;
            }
            btn.disabled = !enabled;
        });
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            rowBoxes().forEach(cb => { cb.checked = selectAll.checked; });
            refresh();
        });
    }

    table.addEventListener('change', function (e) {
        if (e.target.classList && e.target.classList.contains('row-select')) {
            refresh();
        }
    });

    // Click a row (but not a link/button/input inside it) to toggle it.
    table.querySelectorAll('tbody tr').forEach(tr => {
        const cb = tr.querySelector('.row-select');
        if (!cb) {
            return;
        }
        tr.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, label')) {
                return;
            }
            cb.checked = !cb.checked;
            refresh();
        });
    });

    actionButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            const selected = selectedBoxes();
            if (!selected.length) {
                return;
            }

            if (btn.dataset.selMode === 'single') {
                if (selected.length !== 1) {
                    return;
                }
                const id = selected[0].value;
                window.location.href = btn.dataset.selHref.replace('{id}', encodeURIComponent(id));
                return;
            }

            // bulk → confirm modal, then submit the hidden form
            const ids = selected.map(cb => cb.value);
            if (btn.hasAttribute('data-sel-no-confirm')) {
                submitBulk(btn.dataset.selForm, ids);
                return;
            }
            const verb = btn.dataset.selVerb || 'Archive';
            const noun = ids.length === 1
                ? btn.dataset.selNoun
                : (btn.dataset.selNounPlural || btn.dataset.selNoun + 's');

            openModal(
                verb + ' ' + ids.length + ' ' + noun + '?',
                bulkBodyText(verb, ids.length, noun),
                () => submitBulk(btn.dataset.selForm, ids)
            );
        });
    });

    function bulkBodyText(verb, n, noun) {
        if (/^(remove|delete|unblock)/i.test(verb)) {
            return 'This permanently removes ' + n + ' ' + noun + ' and cannot be undone.';
        }
        if (/^verify/i.test(verb)) {
            return 'Clean ones (no possible duplicate, no ID photo) will be verified as new residents and added to Resident Records. '
                + 'Any others in your selection stay in the queue for a normal review.';
        }
        return 'The ' + n + ' selected ' + noun + ' will be archived and will no longer '
            + 'appear in the active list. This can be undone later.';
    }

    function submitBulk(formId, ids) {
        const form = document.getElementById(formId);
        if (!form) {
            return;
        }
        form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
        ids.forEach(id => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            form.appendChild(input);
        });
        form.submit();
    }

    // ---- confirm modal ----
    let pendingConfirm = null;

    function openModal(title, body, onConfirm) {
        if (!modal) {
            // No modal on the page (shouldn't happen when a bulk action
            // exists), fall back to the native confirm so the action
            // still can't fire silently.
            if (window.confirm(body)) { onConfirm(); }
            return;
        }
        modal.querySelector('[data-selection-modal-title]').textContent = title;
        modal.querySelector('[data-selection-modal-body]').textContent = body;
        pendingConfirm = onConfirm;
        modal.hidden = false;
    }

    function closeModal() {
        if (modal) {
            modal.hidden = true;
        }
        pendingConfirm = null;
    }

    if (modal) {
        modal.querySelector('[data-selection-modal-cancel]').addEventListener('click', closeModal);
        modal.querySelector('[data-selection-modal-confirm]').addEventListener('click', function () {
            const fn = pendingConfirm;
            closeModal();
            if (fn) { fn(); }
        });
        modal.addEventListener('click', function (e) {
            if (e.target === modal) { closeModal(); }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) { closeModal(); }
        });
    }

    refresh();
}

/**
 * LIST-PAGE FILTER AUTO-SUBMIT
 * On the admin list pages the toolbar is one GET <form>: a text search
 * (applied with the Search button or Enter) and one or more filter
 * <select>s. A filter dropdown should apply the moment it changes 
 * without making the user also click Search. Any <select data-autosubmit>
 * submits its form on change.
 *
 * Progressive enhancement only: with JS off, the select's value still
 * rides along the next time the form is submitted by the button/Enter,
 * so nothing breaks. No-ops on pages without such a select.
 */
function initListFilters() {
    const selects = document.querySelectorAll('select[data-autosubmit]');

    selects.forEach(select => {
        select.addEventListener('change', function () {
            const form = select.form;
            if (!form) {
                return;
            }
            // Drop back to page 1 whenever the filter changes, staying on
            // (say) page 4 of the old result set is rarely what's wanted.
            form.querySelectorAll('input[name="page"]').forEach(el => el.remove());
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    });
}

/**
 * RESIDENT PORTAL: LOGIN MODAL (Phase 15, modal-only Phase 20)
 * Floating login dialog overlay on every resident-facing page (rendered by
 * partials/login-modal.php via partials/footer.php). Triggered by the
 * data-login-modal-trigger button in the navbar, or auto-opened when the
 * page loads with ?login=1 in the URL, that's what login.php redirects
 * to (a GET hit, or require_resident_login()/destroy_session() sending a
 * resident here) now that login has no standalone page of its own.
 *
 * The form submits via fetch(), not a normal POST navigation: login.php
 * always answers with JSON ({ok:true, redirect:<url>} or {ok:false,
 * error:<message>}), so a wrong password shows inline right here in the
 * modal instead of taking the browser to a full page. Only a SUCCESSFUL
 * login ever navigates away (to `redirect`).
 *
 * Also closes on close button / backdrop click / Escape key, and manages
 * focus (username field on open, trigger on close). No-ops on pages
 * without the modal (already logged in, or pages where the partial isn't
 * rendered).
 */
/**
 * Wires a login form (either the modal's or the full mobile login page's)
 * to POST to login.php via fetch and handle its {ok,redirect}/{ok,error}
 * JSON response, shared so both forms get identical behavior (including
 * the lockout message login.php returns) instead of two copies of this
 * fetch/error-handling logic drifting apart.
 */
function bindLoginForm(form, errorBox) {
    if (!form) {
        return;
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();

        if (errorBox) {
            errorBox.hidden = true;
        }

        const submitBtn = form.querySelector('button[type="submit"]');
        // initSubmitProtection() (assets/js/ui.js) also listens for this
        // form's submit and disables the button, normally fine, since a
        // real POST navigates away right after. This form never does
        // (success and failure both stay on the page), so this handler
        // owns re-enabling it itself in every path below.
        const resetButton = function () {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('is-submitting');
            }
        };

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (data.ok && data.otp_required) {
                    // Password was right; now the one-time code step
                    // Swap the password step for the
                    // code step rendered next to this form.
                    resetButton();
                    const step = document.getElementById(form.dataset.otpStepId || '');
                    const passwordStep = form.closest('[data-login-password-step]') || form;
                    if (step) {
                        passwordStep.hidden = true;
                        if (errorBox) {
                            errorBox.hidden = true;
                        }
                        showOtpStep(step, data.otp, function () {
                            step.hidden = true;
                            passwordStep.hidden = false;
                            const pw = form.querySelector('input[type="password"]');
                            if (pw) {
                                pw.value = '';
                                pw.focus();
                            }
                        });
                    }
                    return;
                }
                if (data.ok) {
                    window.location.href = data.redirect;
                    return; // leaving the page, no need to reset the button
                }
                resetButton();
                if (errorBox) {
                    errorBox.textContent = data.error || 'Invalid username or password.';
                    errorBox.hidden = false;
                } else {
                    alert(data.error || 'Invalid username or password.');
                }
            })
            .catch(function () {
                resetButton();
                if (errorBox) {
                    errorBox.textContent = 'Something went wrong. Please check your connection and try again.';
                    errorBox.hidden = false;
                }
            });
    });
}

/**
 * ONE-TIME LOGIN CODE STEP (2026-10)
 * Drives the code screen rendered by render_otp_step() (includes/otp.php):
 * the resident login modal / mobile login page (shown by bindLoginForm()
 * once login.php answers otp_required) and the staff verify-otp.php page
 * (shown straight away from its data-state). Every request POSTs to the
 * step's data-endpoint and gets JSON back:
 *   action=verify (code, remember) -> {ok, redirect} | {ok:false, error, restart?, expired?}
 *   action=resend (channel=email|sms) -> {ok, message, resend_in} | {ok:false, error, resend_in?}
 * One input with inputmode=numeric + autocomplete=one-time-code (phones
 * offer the code from the message), auto-submits at 6 digits.
 *
 * @param step   the [data-otp-step] element
 * @param state  {destination, can_sms, sms_to, resend_in, error}
 * @param onBack called by the step's "Back to login" button (resident side)
 */
function showOtpStep(step, state, onBack) {
    state = state || {};
    const q = function (sel) { return step.querySelector(sel); };
    const form = q('[data-otp-form]');
    const codeInput = form.querySelector('input[name="code"]');
    const errorBox = q('[data-otp-error]');
    const infoBox = q('[data-otp-info]');
    const resendBtn = q('[data-otp-resend]');
    const countdown = q('[data-otp-countdown]');
    const resendRow = q('[data-otp-resend-row]');
    const switchRow = q('[data-otp-switch]');
    const switchLabel = q('[data-otp-switch-label]');
    const switchBtn = q('[data-otp-switch-btn]');
    const switchCountdown = q('[data-otp-switch-countdown]');
    const help = q('[data-otp-help]');
    const backBtn = q('[data-otp-back]');
    const backLink = step.querySelector('.otp-links a');

    step._otpOnBack = onBack;
    // Email and SMS each have their own resend wait; switching channel is immediate.
    // Read through step._otp everywhere: the handlers below are bound only once.
    const channel0 = state.channel === 'sms' ? 'sms' : 'email';
    step._otp = {
        canSms: !!state.can_sms,
        dest: { email: state.destination || '', sms: state.sms_to || '' },
        wait: { email: 0, sms: 0 },
        current: channel0,
        hasCode: !!state.destination || channel0 === 'sms'
    };

    function render() {
        const s = step._otp;
        const other = s.current === 'email' ? 'sms' : 'email';
        q('[data-otp-sent]').hidden = !s.hasCode;
        q('[data-otp-verb]').textContent = s.current === 'sms' ? 'texted' : 'emailed';
        q('[data-otp-dest]').textContent = s.dest[s.current];
        const canOther = other === 'sms' ? s.canSms : !!s.dest.email;
        resendRow.hidden = !s.hasCode;
        resendBtn.textContent = s.current === 'sms' ? 'Resend text' : 'Resend code';
        resendBtn.disabled = s.wait[s.current] > 0;
        countdown.textContent = s.wait[s.current] > 0 ? '(available in ' + s.wait[s.current] + 's)' : '';
        switchRow.hidden = !canOther;
        help.hidden = s.canSms || !!s.dest.email;
        if (canOther) {
            switchLabel.textContent = other === 'sms' ? 'Can\'t get the email?' : 'Can\'t get the text?';
            switchBtn.textContent = other === 'sms' ? 'Text the code to ' + s.dest.sms + ' instead' : 'Email the code to ' + s.dest.email + ' instead';
            switchBtn.disabled = s.wait[other] > 0;
            switchCountdown.textContent = s.wait[other] > 0 ? '(available in ' + s.wait[other] + 's)' : '';
        }
    }

    function showMessage(box, text) {
        errorBox.hidden = true;
        infoBox.hidden = true;
        if (text) {
            box.textContent = text;
            box.hidden = false;
        }
    }

    // Sets one channel's wait and (re)starts the shared one-second ticker.
    function startCountdown(channel, seconds) {
        const s = step._otp;
        s.wait[channel] = Math.max(0, parseInt(seconds, 10) || 0);
        clearInterval(step._otpTimer);
        const tick = function () {
            const running = s.wait.email > 0 || s.wait.sms > 0;
            render();
            if (!running) {
                clearInterval(step._otpTimer);
                return;
            }
            ['email', 'sms'].forEach(function (c) { s.wait[c] = Math.max(0, s.wait[c] - 1); });
        };
        tick();
        step._otpTimer = setInterval(tick, 1000);
    }

    function post(fields) {
        const body = new FormData();
        body.append('csrf_token', form.querySelector('input[name="csrf_token"]').value);
        Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
        return fetch(step.dataset.endpoint, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
    }

    function restart(message) {
        showMessage(errorBox, message);
        setTimeout(function () {
            if (backLink) {
                window.location.href = backLink.href;
            } else if (step._otpOnBack) {
                step._otpOnBack();
            }
        }, 2500);
    }

    function resend(channel) {
        resendBtn.disabled = true;
        switchBtn.disabled = true;
        post({ action: 'resend', channel: channel })
            .then(function (data) {
                const s = step._otp;
                if (data.ok) {
                    s.current = channel;
                    s.hasCode = true;
                    if (data.destination) {
                        s.dest[channel] = data.destination;
                    }
                    showMessage(infoBox, data.message);
                    codeInput.value = '';
                    codeInput.focus();
                } else if (data.restart) {
                    restart(data.error);
                    return;
                } else {
                    showMessage(errorBox, data.error);
                }
                startCountdown(channel, data.resend_in || 0);
            })
            .catch(function () {
                showMessage(errorBox, 'Something went wrong. Please check your connection and try again.');
                startCountdown(channel, 0);
            });
    }

    // Bind once per element; later calls just re-apply the state.
    if (!step._otpBound) {
        step._otpBound = true;

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const code = codeInput.value.replace(/\D/g, '');
            if (code.length !== 6) {
                showMessage(errorBox, 'Enter the 6-digit code.');
                codeInput.focus();
                return;
            }
            if (form.dataset.busy) {
                return;
            }
            form.dataset.busy = '1';
            codeInput.readOnly = true;
            const remember = form.querySelector('input[name="remember"]');
            post({ action: 'verify', code: code, remember: remember && remember.checked ? '1' : '' })
                .then(function (data) {
                    if (data.ok) {
                        window.location.href = data.redirect;
                        return;
                    }
                    delete form.dataset.busy;
                    codeInput.readOnly = false;
                    if (data.restart) {
                        restart(data.error);
                        return;
                    }
                    showMessage(errorBox, data.error);
                    codeInput.select();
                    if (data.expired) {
                        startCountdown(step._otp.current, 0); // let them request a new one now
                    }
                })
                .catch(function () {
                    delete form.dataset.busy;
                    codeInput.readOnly = false;
                    showMessage(errorBox, 'Something went wrong. Please check your connection and try again.');
                });
        });

        // Digits only; submit as soon as all six are in (typed or pasted).
        codeInput.addEventListener('input', function () {
            const digits = codeInput.value.replace(/\D/g, '').slice(0, 6);
            if (codeInput.value !== digits) {
                codeInput.value = digits;
            }
            if (digits.length === 6) {
                form.requestSubmit();
            }
        });

        resendBtn.addEventListener('click', function () { resend(step._otp.current); });
        switchBtn.addEventListener('click', function () { resend(step._otp.current === 'email' ? 'sms' : 'email'); });
        if (backBtn) {
            backBtn.addEventListener('click', function () {
                clearInterval(step._otpTimer);
                if (step._otpOnBack) {
                    step._otpOnBack();
                }
            });
        }
    }

    step.hidden = false;
    showMessage(errorBox, state.error || '');
    codeInput.value = '';
    step._otp.wait.sms = Math.max(0, parseInt(state.sms_in, 10) || 0);
    startCountdown('email', state.resend_in === undefined ? 60 : state.resend_in);
    codeInput.focus();
}

/** The staff verify-otp.php page: its code step is visible from the start. */
function initOtpSteps() {
    document.querySelectorAll('[data-otp-step]:not([hidden])').forEach(function (step) {
        let state = null;
        try {
            state = JSON.parse(step.dataset.state || 'null');
        } catch (e) {
            state = null;
        }
        if (state) {
            showOtpStep(step, state, null);
        }
    });
}

/**
 * Forgot-password page (modules/resident/forgot-password.php): six code boxes over the plain code input
 * (kept as the no-JS fallback and the value that is submitted), the expiry and resend countdowns, and the
 * live new-password checklist.
 */
function initResetFlow() {
    function clock(seconds) {
        return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
    }

    const codeForm = document.querySelector('[data-code-form]');
    if (codeForm) {
        const real = codeForm.querySelector('input[name="code"]');
        const row = document.createElement('div');
        row.className = 'code-boxes';
        const boxes = [];
        for (let i = 0; i < 6; i++) {
            const box = document.createElement('input');
            box.type = 'text';
            box.inputMode = 'numeric';
            box.maxLength = 1;
            box.className = 'form-input code-box';
            box.setAttribute('aria-label', 'Digit ' + (i + 1) + ' of 6');
            if (i === 0) {
                box.autocomplete = 'one-time-code';
            }
            boxes.push(box);
            row.appendChild(box);
        }
        real.hidden = true;
        real.removeAttribute('required');
        real.parentNode.insertBefore(row, real);

        function sync() {
            real.value = boxes.map(function (b) { return b.value; }).join('');
            if (real.value.length === 6) {
                codeForm.requestSubmit();
            }
        }
        function fill(digits, from) {
            digits.split('').forEach(function (d, k) {
                if (boxes[from + k]) {
                    boxes[from + k].value = d;
                }
            });
            boxes[Math.min(from + digits.length, 5)].focus();
            sync();
        }

        boxes.forEach(function (box, i) {
            box.addEventListener('input', function () {
                const digits = box.value.replace(/\D/g, '');
                box.value = '';
                if (digits) {
                    fill(digits, i);
                } else {
                    sync();
                }
            });
            box.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !box.value && i > 0) {
                    boxes[i - 1].value = '';
                    boxes[i - 1].focus();
                    sync();
                } else if (e.key === 'ArrowLeft' && i > 0) {
                    boxes[i - 1].focus();
                } else if (e.key === 'ArrowRight' && i < 5) {
                    boxes[i + 1].focus();
                }
            });
            box.addEventListener('paste', function (e) {
                e.preventDefault();
                const digits = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
                if (digits) {
                    fill(digits, digits.length === 6 ? 0 : i);
                }
            });
            box.addEventListener('focus', function () { box.select(); });
        });
        if (codeForm.querySelector('.field-error')) {
            boxes.forEach(function (b) {
                b.classList.add('is-error');
                b.addEventListener('input', function () { boxes.forEach(function (x) { x.classList.remove('is-error'); }); });
            });
        }
        boxes[0].focus();
    }

    const expiry = document.querySelector('[data-expires-in]');
    if (expiry) {
        let left = parseInt(expiry.dataset.expiresIn, 10) || 0;
        const tick = function () {
            expiry.textContent = left > 0
                ? 'The code expires in ' + clock(left) + '.'
                : 'The code has expired. Send a new one below.';
            expiry.classList.toggle('is-expired', left <= 0);
            if (left > 0) {
                left--;
                setTimeout(tick, 1000);
            }
        };
        tick();
    }

    const resend = document.querySelector('[data-resend-in]');
    if (resend) {
        let wait = parseInt(resend.dataset.resendIn, 10) || 0;
        const tick = function () {
            resend.disabled = wait > 0;
            resend.textContent = wait > 0 ? 'Send a new code (in ' + clock(wait) + ')' : 'Send a new code';
            if (wait > 0) {
                wait--;
                setTimeout(tick, 1000);
            }
        };
        tick();
    }
}

/**
 * MOBILE_NAV_BREAKPOINT: below this width, Login goes to a real page
 * (modules/resident/login-page.php) instead of opening the modal: no
 * address bar for a dialog, and the back button doesn't close it
 * predictably. Matches the 767.98px breakpoint assets/css/*.css already
 * standardizes on everywhere else.
 */
const MOBILE_NAV_BREAKPOINT = 768;

function initLoginModal() {
    const modal = document.getElementById('login-modal');
    // Every [data-login-modal-trigger] opens the same modal on desktop;
    // on mobile they're left alone to navigate as plain links instead
    // (see the click handler below).
    const triggers = document.querySelectorAll('[data-login-modal-trigger]');
    const closeBtn = document.querySelector('[data-login-modal-close]');
    const usernameField = document.getElementById('login-modal-username');
    const form = document.getElementById('login-modal-form');
    const errorBox = document.getElementById('login-modal-error');

    if (!modal || !triggers.length) {
        return; // modal not on this page (already logged in, etc.)
    }

    function openModal() {
        modal.hidden = false;
        if (usernameField) {
            usernameField.focus();
        }
    }

    function closeModal() {
        modal.hidden = true;
        triggers[0].focus();
    }

    // Open on trigger click, desktop only. The trigger is a real <a
    // href="login-page.php">, so on mobile this just returns and lets it
    // navigate normally (also the no-JS fallback on desktop).
    triggers.forEach(function (trigger) {
        trigger.addEventListener('click', function (e) {
            if (window.innerWidth < MOBILE_NAV_BREAKPOINT) {
                return;
            }
            e.preventDefault();
            openModal();
        });
    });

    // Close on close button click
    if (closeBtn) {
        closeBtn.addEventListener('click', closeModal);
    }

    // Close on backdrop click (clicking the overlay itself, not the modal)
    modal.addEventListener('click', function (e) {
        if (e.target === modal) {
            closeModal();
        }
    });

    // Close on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });

    // A resident-only page (or a just-expired session) sent us here
    // open the modal straight away so "you need to log in" is obvious
    // (desktop), or go straight to the full login page (mobile), then
    // drop the param so refreshing the page doesn't repeat it.
    if (/[?&]login=1(&|$)/.test(window.location.search)) {
        if (window.innerWidth < MOBILE_NAV_BREAKPOINT) {
            window.location.replace(triggers[0].getAttribute('href'));
        } else {
            openModal();
            const url = new URL(window.location.href);
            url.searchParams.delete('login');
            window.history.replaceState({}, '', url);
        }
    }

    bindLoginForm(form, errorBox);
}

/**
 * The full mobile login page (modules/resident/login-page.php), same
 * form submit behavior as the modal, via the shared bindLoginForm()
 * above. No-op everywhere else (that page's ids don't exist elsewhere).
 */
function initLoginPage() {
    bindLoginForm(document.getElementById('login-page-form'), document.getElementById('login-page-error'));
}

/**
 * SCROLL FADE-IN UTILITY (Phase 15.1, generalized Phase 19.1)
 * Fades/slides any .reveal-on-scroll element (assets/css/base.css) in the
 * first time it scrolls into view. Used across the resident portal for
 * progressive disclosure of major content sections, index.php's
 * #services/#about, and one grid/section on a few other portal pages
 * (see base.css's comment on the class for the current list). One-time
 * per element (unobserves after revealing). No-ops if there are no
 * matching elements on the page.
 */
function initScrollFadeIn() {
    const sections = document.querySelectorAll('.reveal-on-scroll');

    if (!sections.length || typeof IntersectionObserver === 'undefined') {
        sections.forEach(function (section) {
            section.classList.add('is-visible');
        });
        return;
    }

    const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15 });

    sections.forEach(function (section) {
        observer.observe(section);
    });
}

/**
 * PWA service worker registration, resident portal only (modules/
 * admin/ pages never match the path check below, so this is a no-op
 * there even though ui.js is shared by both sides of the app).
 *
 * The registration URL is derived from the current path instead of a
 * hardcoded '/modules/resident/sw.js', BASE_URL is whatever precedes
 * that segment (see includes/init.php's doc comment: '' in production,
 * '/Barangay-RMS' under local XAMPP), and slicing location.pathname
 * gets that prefix right in both without a server-injected value.
 */
function initServiceWorker() {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    const marker = '/modules/resident/';
    const idx = location.pathname.indexOf(marker);
    if (idx === -1) {
        return;
    }

    navigator.serviceWorker.register(location.pathname.slice(0, idx) + marker + 'sw.js');
}

/**
 * <details data-dropdown> menus (the reports' Export CSV and Columns boxes):
 * close on a click outside, on Escape, and when another one opens, so a menu
 * never stays open over the table.
 */
function initDropdownDetails() {
    var menus = document.querySelectorAll('details[data-dropdown]');
    if (!menus.length) {
        return;
    }
    function closeAll(except) {
        menus.forEach(function (m) { if (m !== except) { m.removeAttribute('open'); } });
    }
    menus.forEach(function (m) {
        m.addEventListener('toggle', function () { if (m.open) { closeAll(m); } });
    });
    document.addEventListener('click', function (e) {
        menus.forEach(function (m) { if (m.open && !m.contains(e.target)) { m.removeAttribute('open'); } });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            menus.forEach(function (m) { if (m.open) { m.removeAttribute('open'); m.querySelector('summary').focus(); } });
        }
    });
}
/**
 * Filter bars and search boxes (form[data-autosubmit], on the reports and the record lists): apply a filter as
 * soon as it changes. Dropdowns, tick boxes and dates apply at once; typing in
 * a name box or an age box waits for a short pause, or Enter applies it at
 * once. There is no Apply button. The box you were typing in gets its focus
 * back after the page reloads.
 */
function initReportFilters() {
    var forms = document.querySelectorAll('form[data-autosubmit]');
    if (!forms.length) {
        return;
    }
    var textual = 'input[type="text"], input[type="search"], input[type="number"]';

    // Give focus back to the box that was being typed in before the reload.
    try {
        var saved = JSON.parse(sessionStorage.getItem('reportFilterFocus') || 'null');
        sessionStorage.removeItem('reportFilterFocus');
        if (saved && saved.path === location.pathname) {
            var box = document.querySelector('form[data-autosubmit] [name="' + saved.name + '"]');
            if (box) {
                box.focus();
                if (typeof box.setSelectionRange === 'function' && box.type !== 'number') {
                    box.setSelectionRange(box.value.length, box.value.length);
                }
            }
        }
    } catch (e) { /* storage blocked: no focus restore, everything else still works */ }

    forms.forEach(function (form) {
        var timer = null;
        function go(from) {
            clearTimeout(timer);
            try {
                if (from && from.name && from.matches(textual)) {
                    sessionStorage.setItem('reportFilterFocus', JSON.stringify({ path: location.pathname, name: from.name }));
                }
            } catch (e) { /* ignore */ }
            form.submit();
        }
        form.addEventListener('change', function (e) {
            var t = e.target;
            if (t.matches('select, input[type="checkbox"], input[type="date"]')) {
                go(null);
            } else if (t.matches(textual)) {
                go(t);
            }
        });
        form.addEventListener('input', function (e) {
            var t = e.target;
            if (t.matches(textual)) {
                clearTimeout(timer);
                timer = setTimeout(function () { go(t); }, 800);
            }
        });
        form.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.matches(textual)) {
                e.preventDefault();
                go(e.target);
            }
        });
    });
}
/**
 * Period list on the report filters ([data-period]): a ready-made period fills the hidden From and To
 * dates and applies at once; "Custom range" shows the two dates and waits for them to be picked.
 */
function initPeriodSelects() {
    document.querySelectorAll('[data-period]').forEach(function (box) {
        var select = box.querySelector('[data-period-select]');
        var range = box.querySelector('[data-period-range]');
        var dates = range.querySelectorAll('input[type="date"]');
        select.addEventListener('change', function (e) {
            if (select.value === 'custom') {
                e.stopPropagation();
                range.hidden = false;
                dates[0].focus();
                return;
            }
            var option = select.options[select.selectedIndex];
            range.hidden = true;
            dates[0].value = option.dataset.from || '';
            dates[1].value = option.dataset.to || '';
            if (!select.form.hasAttribute('data-autosubmit')) {
                e.stopPropagation();
                select.form.submit();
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
    initDropdownDetails();
    initReportFilters();
    initPeriodSelects();
    initThemeToggle();
    initNavMenuPanel();
    initMobileMenu();
    initSidebarCollapse();
    initNavGroups();
    initResidentNav();
    initProfileMenu();
    initNotificationBell();
    initAutoRefresh();
    initLoginModal();
    initLoginPage();
    initOtpSteps();
    initResetFlow();
    initScrollFadeIn();
    initChatbot();
    initFormValidation();
    initSubmitProtection();
    initFaqFilter();
    initDestructiveActions();
    initTableSelection();
    initRowLinks();
    initListFilters();
    initPasswordToggle();
    initFieldRules();
    initRequiredOnBlur();
    initRequiredMarks();
    initVoterRules();
    initConditionalRequired();
    initOtherChoices();
    initAlertAutoDismiss();
    initLightbox();
    initImagePreview();
    initCombobox();
    initAnnouncementEditor();
    initPlaceOfBirth();
    initPurposeSelect();
    initWalkinForm();
    initPartySearch();
    initDocreqForm();
    initFeeSettings();
    initSettingsForm();
    initUnsavedWarning();
    initServiceWorker();
}

/**
 * Warn before leaving a form with changes that were not saved. Add data-warn-unsaved to the form;
 * submitting it (any button) is never blocked.
 */
function initUnsavedWarning() {
    var forms = document.querySelectorAll('form[data-warn-unsaved]');
    if (!forms.length) { return; }

    function snapshot(form) {
        var parts = [];
        new FormData(form).forEach(function (value, key) {
            if (key !== 'csrf_token') { parts.push(key + '=' + value); }
        });
        return parts.join('&');
    }

    forms.forEach(function (form) {
        var initial = snapshot(form);
        var submitting = false;
        var edited = false;
        form.addEventListener('submit', function () { submitting = true; });
        ['input', 'change'].forEach(function (type) {
            form.addEventListener(type, function (e) { if (e.isTrusted) { edited = true; } });
        });
        window.addEventListener('beforeunload', function (e) {
            if (submitting || !edited || snapshot(form) === initial) { return; }
            e.preventDefault();
            e.returnValue = '';
        });
    });
}

/**
 * Resident online document request form (2026-10, modules/resident/
 * document-request/index.php). Fills the fee / validity summary for the
 * chosen document, labels the button "Continue to payment · ₱X" (with a
 * PayMongo note under it) or "Get it now · Free",
 * and applies the duplicate rule early: if the resident already has this
 * document + purpose valid with copies left (or awaiting payment), it
 * explains why and disables submit. controller.php enforces the same rule.
 */
function initDocreqForm() {
    var form = document.querySelector('form[data-docreq-form]');
    if (!form) {
        return;
    }
    var docSel = form.querySelector('#doc_type');
    var purposeSel = form.querySelector('#purpose_choice');
    var other = form.querySelector('#purpose_other');
    var summary = form.querySelector('[data-summary]');
    var summaryName = form.querySelector('[data-summary-name]');
    var summaryEmpty = form.querySelector('[data-summary-empty]');
    var summaryFee = form.querySelector('[data-summary-fee]');
    var summaryValidity = form.querySelector('[data-summary-validity]');
    var emergency = form.querySelector('[data-emergency]'); // Barangay ID only (2026-10)
    var button = form.querySelector('[data-submit-label]');
    var warning = form.querySelector('[data-dup-warning]');
    var blocking = [];
    try {
        blocking = JSON.parse(document.getElementById('docreq-blocking').textContent) || [];
    } catch (e) { /* no warning, the server still checks */ }

    function norm(s) { return String(s || '').trim().replace(/\s+/g, ' ').toLowerCase(); }
    function peso(n) { return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    function update() {
        var opt = docSel.options[docSel.selectedIndex];
        var chosen = opt && opt.value;
        var fee = chosen ? parseFloat(opt.dataset.fee) || 0 : 0;
        var months = chosen ? parseInt(opt.dataset.validity, 10) || 0 : 0;

        summary.hidden = !chosen;
        if (summaryEmpty) { summaryEmpty.hidden = !!chosen; }
        button.hidden = !chosen;
        if (chosen) {
            summaryName.textContent = opt.dataset.name || '';
            summaryFee.textContent = fee > 0 ? peso(fee) : 'Free';
            summaryValidity.textContent = months > 0 ? months + ' month' + (months === 1 ? '' : 's') : 'Does not expire';
        }
        if (emergency) {
            var isId = !!(chosen && opt.dataset.name === 'Barangay ID');
            emergency.hidden = !isId;
            emergency.querySelectorAll('input').forEach(function (el) { el.required = isId; });
        }
        button.textContent = fee > 0 ? 'Continue to payment · ' + peso(fee) : 'Get it now · Free';

        var choice = purposeSel ? purposeSel.value : '';
        var match = null;
        if (chosen && choice) {
            match = blocking.find(function (b) {
                if (String(b.doc_type) !== docSel.value) { return false; }
                return choice === 'other'
                    ? b.purpose_id === null && b.purpose !== '' && b.purpose === norm(other.value)
                    : String(b.purpose_id) === choice;
            }) || null;
        }
        warning.hidden = !match;
        button.disabled = !!match;
        if (match) {
            warning.innerHTML = '';
            warning.append(match.kind === 'awaiting'
                ? 'You already have this request waiting for payment (ref ' + match.ref + '). '
                : 'You already have a valid ' + (opt.dataset.name || 'document') + ' for this purpose (ref ' + match.ref + '). ');
            var a = document.createElement('a');
            a.href = 'view.php?id=' + match.id;
            a.textContent = match.kind === 'awaiting' ? 'Complete or cancel it' : 'Open it to print again';
            warning.append(a, '.');
        }
    }

    [docSel, purposeSel, other].forEach(function (el) {
        if (el) {
            el.addEventListener('change', update);
            el.addEventListener('input', update);
        }
    });
    update();
}

/**
 * Fees & Validity (2026-10 UX pass, modules/admin/document-settings/).
 *   - Each fee row's status tag, live: free online / paid via PayMongo /
 *     walk-in only (under PayMongo's minimum, or PayMongo not set up);
 *     the court row says whether online booking stays open. Same rules
 *     as docreq_online_availability() and the court booking check.
 *   - The validity dropdown's "Custom…" option shows a months box.
 *   - Changed fields get .is-changed; the sticky save bar counts them and
 *     enables Save / Discard; leaving with unsaved changes warns.
 *   - Save opens an old → new summary to confirm before posting.
 * The controller re-validates everything.
 */
function initFeeSettings() {
    var form = document.querySelector('form[data-fee-settings]');
    if (!form) {
        return;
    }
    var min = parseFloat(form.dataset.paymongoMin) || 0;
    var ready = form.dataset.paymongoReady === '1';

    function peso(n) { return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function fee(v) { var n = parseFloat(v); return isNaN(n) ? null : Math.round(n * 100) / 100; }
    function monthsLabel(n) {
        if (n === 0) { return 'Never expires'; }
        if (n % 12 === 0) { var y = n / 12; return y + (y === 1 ? ' year' : ' years'); }
        return n + (n === 1 ? ' month' : ' months');
    }

    function status(value, court) {
        if (value === null) { return null; }
        if (!court && value <= 0) { return { ok: true, text: 'Free · online' }; }
        if (!ready) { return { ok: false, text: court ? 'Booking off' : 'Walk-in only', why: "Online payment (PayMongo) isn't set up." }; }
        if (value < min) {
            return { ok: false, text: court ? 'Booking off' : 'Walk-in only', why: 'Under the ' + peso(min) + ' online-payment minimum.' };
        }
        return { ok: true, text: court ? 'Open · PayMongo' : 'Online · PayMongo' };
    }

    function renderStatus(row, court) {
        var el = row.querySelector('[data-fee-status]');
        var s = status(fee(row.querySelector('[data-fee]').value), court);
        el.innerHTML = '';
        if (!s) { return s; }
        var tag = document.createElement('span');
        tag.className = 'fee-status ' + (s.ok ? 'fee-status--ok' : 'fee-status--warn');
        tag.textContent = s.text;
        el.append(tag);
        if (s.why) {
            var why = document.createElement('span');
            why.className = 'fee-status__why';
            why.textContent = s.why;
            el.append(why);
        }
        return s;
    }

    /** The row's validity in months as currently entered, or null if the custom box is invalid. */
    function validityOf(row, initial) {
        var sel = row.querySelector('[data-validity-preset]');
        var custom = row.querySelector('[data-validity-custom]');
        var choice = initial ? sel.dataset.initial : sel.value;
        if (choice !== 'custom') { return parseInt(choice, 10); }
        var raw = initial ? custom.dataset.initial : custom.value;
        return /^\d+$/.test(raw) ? parseInt(raw, 10) : null;
    }

    function mark(el, changed) { el.classList.toggle('is-changed', changed); }

    function collect() {
        var changes = [];

        form.querySelectorAll('tr[data-doc-row], tr[data-court-row], tr[data-blotter-row], tr[data-walkin-row]').forEach(function (row) {
            var plain = row.hasAttribute('data-blotter-row') || row.hasAttribute('data-walkin-row');
            var court = row.hasAttribute('data-court-row');
            var name = row.dataset.name;
            var feeInput = row.querySelector('[data-fee]');
            var s = plain ? null : renderStatus(row, court);
            var oldFee = fee(feeInput.dataset.initial);
            var newFee = fee(feeInput.value);
            var feeChanged = newFee !== null && newFee !== oldFee;
            mark(feeInput, feeChanged);
            if (feeChanged) {
                changes.push(name + ' fee: ' + peso(oldFee) + ' → ' + peso(newFee)
                    + (s && !s.ok ? ' (' + (court ? 'turns off online booking' : 'walk-in only') + ')' : ''));
            }

            if (court || plain) { return; }
            var sel = row.querySelector('[data-validity-preset]');
            var wrap = row.querySelector('[data-validity-custom-wrap]');
            var custom = row.querySelector('[data-validity-custom]');
            wrap.hidden = sel.value !== 'custom';
            custom.required = sel.value === 'custom';
            var oldM = validityOf(row, true);
            var newM = validityOf(row, false);
            var vChanged = newM !== null && newM !== oldM;
            mark(sel, vChanged && sel.value !== 'custom');
            mark(custom, vChanged && sel.value === 'custom');
            if (vChanged) {
                changes.push(name + ' validity: ' + monthsLabel(oldM) + ' → ' + monthsLabel(newM) + ' (documents issued from now on)');
            }
        });

        return changes;
    }

    wireSettingsSaveBar(form, collect);
    form.addEventListener('change', function (e) {
        if (e.target.matches('[data-validity-preset]') && e.target.value === 'custom') {
            e.target.closest('tr').querySelector('[data-validity-custom]').focus();
        }
    });
}

/**
 * The save behaviour both settings pages share (Fees & Validity,
 * Barangay Settings; 2026-10): on every input/change it calls collect(),
 * which marks changed fields itself and returns one "old → new" line per
 * change. Those lines drive the sticky bar's count ([data-change-count]
 * inside [data-savebar]), enable [data-save] / [data-reset], warn before
 * leaving with unsaved edits, and fill the confirm dialog Save opens.
 * [data-reset] is form.reset() + a fresh collect().
 */
function wireSettingsSaveBar(form, collect) {
    var countEl = form.querySelector('[data-change-count]');
    var bar = form.querySelector('[data-savebar]');
    var saveBtn = form.querySelector('[data-save]');
    var resetBtn = form.querySelector('[data-reset]');
    var submitting = false;
    var changes = [];

    function run() {
        changes = collect();
        var n = changes.length;
        countEl.textContent = n === 0 ? 'No unsaved changes' : n + ' unsaved change' + (n === 1 ? '' : 's');
        bar.classList.toggle('has-changes', n > 0);
        saveBtn.disabled = n === 0;
        resetBtn.disabled = n === 0;
        saveBtn.textContent = n === 0 ? 'Save changes' : 'Save ' + n + ' change' + (n === 1 ? '' : 's');
    }

    form.addEventListener('input', run);
    form.addEventListener('change', run);
    resetBtn.addEventListener('click', function () {
        form.reset();
        run();
    });

    window.addEventListener('beforeunload', function (e) {
        if (changes.length && !submitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    var modal = null;
    function openConfirm() {
        if (!modal) {
            modal = document.createElement('div');
            modal.className = 'modal-overlay';
            modal.innerHTML =
                '<div class="modal" role="dialog" aria-modal="true" aria-labelledby="settings-confirm-title">' +
                    '<h2 class="modal-title" id="settings-confirm-title">Save these changes?</h2>' +
                    '<ul class="modal-body settings-confirm-list"></ul>' +
                    '<div class="modal-actions">' +
                        '<button type="button" class="btn btn-secondary" data-cancel>Cancel</button>' +
                        '<button type="button" class="btn btn-primary" data-ok>Save</button>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(modal);
            var close = function () { modal.hidden = true; };
            modal.querySelector('[data-cancel]').addEventListener('click', close);
            modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { close(); } });
            modal.querySelector('[data-ok]').addEventListener('click', function () {
                submitting = true;
                modal.hidden = true;
                form.submit();
            });
        }
        var list = modal.querySelector('ul');
        list.innerHTML = '';
        changes.forEach(function (c) {
            var li = document.createElement('li');
            li.textContent = c;
            list.append(li);
        });
        modal.hidden = false;
        modal.querySelector('[data-ok]').focus();
    }

    form.addEventListener('submit', function (e) {
        if (submitting) { return; }
        e.preventDefault();
        if (changes.length && form.reportValidity()) {
            openConfirm();
        }
    });

    run();
}

/**
 * Barangay Settings (2026-10 revamp, modules/admin/barangay-settings/).
 * Live previews (footer contact block, signature block, letterhead
 * seals, court hours), the "Custom…" boxes of the two preset dropdowns,
 * image previews for chosen files, and the shared save bar
 * (wireSettingsSaveBar()). The controller re-validates everything.
 */
function initSettingsForm() {
    var form = document.querySelector('form[data-settings-form]');
    if (!form) {
        return;
    }
    var objectUrls = new Map();

    function mark(el, changed) { el.classList.toggle('is-changed', changed); }
    function shown(v) { return v === '' ? '(blank)' : '"' + v + '"'; }
    function clock(hm) {
        var p = hm.split(':'), h = parseInt(p[0], 10), m = p[1];
        return ((h % 12) || 12) + ':' + m + (h < 12 ? ' AM' : ' PM');
    }
    function fileUrl(input) {
        var file = input.files && input.files[0];
        if (!file) { return null; }
        if (!objectUrls.has(input) || objectUrls.get(input).file !== file) {
            objectUrls.set(input, { file: file, url: URL.createObjectURL(file) });
        }
        return objectUrls.get(input).url;
    }
    function showImg(img, src) {
        img.hidden = !src;
        img.src = src || '';
    }

    function collect() {
        var changes = [];

        // Plain text / email / time fields.
        form.querySelectorAll('input[data-track][data-initial]').forEach(function (input) {
            var changed = input.value.trim() !== input.dataset.initial;
            mark(input, changed);
            if (changed) {
                changes.push(input.dataset.track + ': ' + shown(input.dataset.initial) + ' → ' + shown(input.value.trim()));
            }
            var target = input.dataset.previewTarget;
            if (target) {
                var el = form.querySelector('[data-preview="' + target + '"]');
                if (el) { el.textContent = input.value.trim() || '—'; }
            }
        });

        // Preset dropdowns with a "Custom…" box.
        form.querySelectorAll('select[data-preset-select]').forEach(function (sel) {
            var group = sel.closest('.form-group');
            var wrap = group.querySelector('[data-preset-custom-wrap]');
            var custom = group.querySelector('[data-preset-custom]');
            var unit = sel.dataset.unit;
            wrap.hidden = sel.value !== 'custom';
            custom.required = sel.value === 'custom';
            var label = function (choice, customValue) {
                if (choice !== 'custom') {
                    var opt = sel.querySelector('option[value="' + choice + '"]');
                    return opt ? opt.textContent : choice;
                }
                return customValue + ' ' + unit;
            };
            var oldV = sel.dataset.initial === 'custom' ? sel.dataset.initialCustom : sel.dataset.initial;
            var newV = sel.value === 'custom' ? custom.value.trim() : sel.value;
            var changed = newV !== '' && newV !== oldV;
            mark(sel, changed && sel.value !== 'custom');
            mark(custom, changed && sel.value === 'custom');
            if (changed) {
                changes.push(sel.dataset.track + ': ' + label(sel.dataset.initial, sel.dataset.initialCustom) + ' → ' + label(sel.value, newV));
            }
        });

        // Court hours line.
        var open = form.querySelector('[data-hours="open"]');
        var close = form.querySelector('[data-hours="close"]');
        var summary = form.querySelector('[data-hours-summary]');
        if (open && close && summary) {
            if (open.value && close.value) {
                var mins = function (v) { var p = v.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); };
                var span = mins(close.value) - mins(open.value);
                summary.classList.toggle('is-bad', span <= 0);
                if (span <= 0) {
                    summary.textContent = 'The closing time must be later than the opening time.';
                } else {
                    var h = Math.floor(span / 60), m = span % 60;
                    summary.textContent = 'Open ' + clock(open.value) + ' to ' + clock(close.value) + ': '
                        + h + ' hour' + (h === 1 ? '' : 's') + (m ? ' ' + m + ' min' : '') + ' a day.';
                }
            } else {
                summary.textContent = '';
            }
        }

        // Letterhead seals: preview, then mirror into the letterhead preview.
        form.querySelectorAll('[data-image-slot]').forEach(function (slot) {
            var key = slot.dataset.imageSlot;
            var input = slot.querySelector('[data-image-input]');
            var remove = slot.querySelector('[data-image-remove]');
            var img = slot.querySelector('[data-image-preview]');
            var url = fileUrl(input);
            var src = url || (remove && remove.checked ? '' : img.dataset.original);
            showImg(img, src);
            slot.querySelector('.image-slot__empty').hidden = !!src;
            var lh = form.querySelector('[data-letterhead-seal="' + key + '"]');
            if (lh) { showImg(lh, src); }
            mark(input, !!url);
            if (url) {
                changes.push(input.dataset.track + ': new image chosen');
            } else if (remove && remove.checked) {
                changes.push(remove.dataset.track + ': removed');
            }
        });

        // Signature block.
        var nameInput = form.querySelector('[data-sign-name]');
        var namePreview = form.querySelector('[data-sign-name-preview]');
        if (nameInput && namePreview) {
            var n = nameInput.value.trim();
            namePreview.textContent = n ? 'HON. ' + n.toUpperCase() : '';
        }
        var signInput = form.querySelector('[data-sign-input]');
        var signPreview = form.querySelector('[data-sign-preview]');
        if (signInput && signPreview) {
            var signRemove = form.querySelector('[data-sign-remove]');
            var signUrl = fileUrl(signInput);
            showImg(signPreview, signUrl || (signRemove && signRemove.checked ? '' : signPreview.dataset.original));
            mark(signInput, !!signUrl);
            if (signUrl) {
                changes.push('Signature image: new image chosen (documents issued from now on)');
            } else if (signRemove && signRemove.checked) {
                changes.push('Signature image: removed (documents issued from now on)');
            }
        }

        return changes;
    }

    wireSettingsSaveBar(form, collect);
    form.addEventListener('change', function (e) {
        if (e.target.matches('[data-preset-select]') && e.target.value === 'custom') {
            e.target.closest('.form-group').querySelector('[data-preset-custom]').focus();
        }
    });
}

/**
 * Blotter form: a [data-party-search] box looks up resident names (form's data-search-url) and fills the
 * first / middle / last name inputs named data-prefix + _firstname / _midname / _lastname. The fields stay
 * editable: a blotter can name someone who is not a resident.
 */
function initPartySearch() {
    document.querySelectorAll('[data-party-search]').forEach(function (box) {
        var form = box.closest('form');
        var url = form && form.dataset.searchUrl;
        var input = box.querySelector('input');
        var list = box.querySelector('ul');
        if (!url || !input || !list) { return; }
        var prefix = box.dataset.prefix;
        var results = [];
        var active = -1;
        var timer = null;
        var seq = 0;

        function close() {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            active = -1;
        }

        function highlight() {
            Array.prototype.forEach.call(list.querySelectorAll('li[role="option"]'), function (li, i) {
                li.classList.toggle('is-active', i === active);
                if (i === active) { li.scrollIntoView({ block: 'nearest' }); }
            });
        }

        function pick(r) {
            close();
            input.value = '';
            ['firstname', 'midname', 'lastname'].forEach(function (part) {
                var el = form.querySelector('#' + prefix + '_' + part);
                if (el) {
                    el.value = r[part] || '';
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        }

        function render(items) {
            results = items;
            active = -1;
            list.innerHTML = '';
            if (!items.length) {
                var empty = document.createElement('li');
                empty.className = 'combobox-empty';
                empty.textContent = 'No matching residents. Type the name below instead.';
                list.appendChild(empty);
            }
            items.forEach(function (r, i) {
                var li = document.createElement('li');
                li.setAttribute('role', 'option');
                li.textContent = r.name;
                var meta = [];
                if (r.age !== null) { meta.push(r.age + ' yrs'); }
                if (r.sitio) { meta.push(r.sitio); }
                if (meta.length) {
                    var small = document.createElement('small');
                    small.textContent = meta.join(' · ');
                    li.appendChild(small);
                }
                li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(r); });
                li.addEventListener('mousemove', function () { active = i; highlight(); });
                list.appendChild(li);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        input.addEventListener('input', function () {
            var q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 2) { close(); return; }
            timer = setTimeout(function () {
                var mine = ++seq;
                fetch(url + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : []; })
                    .then(function (items) { if (mine === seq) { render(items); } })
                    .catch(function () {});
            }, 250);
        });

        input.addEventListener('keydown', function (e) {
            if (list.hidden || !results.length) {
                if (e.key === 'Enter') { e.preventDefault(); }
                return;
            }
            if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(active + 1, results.length - 1); highlight(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(active - 1, 0); highlight(); }
            else if (e.key === 'Enter') { e.preventDefault(); pick(results[Math.max(active, 0)]); }
            else if (e.key === 'Escape') { close(); }
        });
        input.addEventListener('blur', function () { setTimeout(close, 100); });
    });
}

/**
 * Walk-in Issuance form (2026-10, modules/admin/document-requests/
 * walkin.php). Three jobs:
 *   1. Resident search: types into [data-resident-search], asks
 *      data-search-url?q= (min 2 chars, debounced), and on a pick fetches
 *      ?id= and fills + locks the applicant fields and resident_id.
 *      "Not this person / clear" unlocks them for manual entry. The
 *      server re-reads a picked resident's details itself.
 *   2. Amount: the walk-in fee per copy x copies, shown and not editable (the server computes it again);
 *      E-Wallet or Bank Transfer turns the button into "Show payment QR".
 *   3. A soft warning when the picked resident already holds a valid
 *      document for the same document + purpose (walk-ins aren't
 *      blocked by the duplicate rule; staff decide).
 */
function initWalkinForm() {
    var form = document.querySelector('form[data-walkin-form]');
    if (!form) {
        return;
    }
    var searchUrl = form.dataset.searchUrl;
    var box = form.querySelector('[data-resident-search]');
    var search = box.querySelector('input');
    var list = box.querySelector('ul');
    var residentId = form.querySelector('#resident_id');
    var picked = form.querySelector('[data-picked]');
    var pickedName = form.querySelector('[data-picked-name]');
    var manualHint = form.querySelector('[data-manual-hint]');
    var applicant = form.querySelector('[data-applicant]');
    var docSel = form.querySelector('#doc_type');
    var purposeSel = form.querySelector('#purpose_choice');
    var purposeOther = form.querySelector('#purpose_other');
    var copies = form.querySelector('#copies');
    var amount = form.querySelector('#amount');
    var copyFee = parseFloat(form.dataset.copyFee) || 0;
    var expectedEl = form.querySelector('[data-expected]');
    var paySel = form.querySelector('#payment_type');
    var submitBtn = form.querySelector('[data-walkin-submit]');
    var dupWarning = form.querySelector('[data-dup-warning]');
    var fieldIds = ['firstname', 'midname', 'lastname', 'dob', 'house_no', 'sitio', 'sex', 'civil_status'];
    var validDocs = [];

    function peso(n) {
        return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /* ---- 1. resident search ------------------------------------- */
    var results = [];
    var active = -1;
    var timer = null;
    var seq = 0;

    function closeList() {
        list.hidden = true;
        search.setAttribute('aria-expanded', 'false');
        active = -1;
    }

    function renderList(items, emptyText) {
        results = items;
        active = -1;
        list.innerHTML = '';
        if (!items.length) {
            var li = document.createElement('li');
            li.className = 'combobox-empty';
            li.textContent = emptyText;
            list.appendChild(li);
        }
        items.forEach(function (r, i) {
            var li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.textContent = r.name;
            var meta = [];
            if (r.age !== null) { meta.push(r.age + ' yrs'); }
            if (r.sitio) { meta.push(r.sitio); } // stored as e.g. "Sitio Halimbawa" already
            if (meta.length) {
                var small = document.createElement('small');
                small.textContent = meta.join(' · ');
                li.appendChild(small);
            }
            li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(r.id); });
            li.addEventListener('mousemove', function () { active = i; highlight(); });
            list.appendChild(li);
        });
        list.hidden = false;
        search.setAttribute('aria-expanded', 'true');
    }

    function highlight() {
        Array.prototype.forEach.call(list.querySelectorAll('li[role="option"]'), function (li, i) {
            li.classList.toggle('is-active', i === active);
            if (i === active) { li.scrollIntoView({ block: 'nearest' }); }
        });
    }

    function lock(on) {
        fieldIds.forEach(function (id) {
            var el = form.querySelector('#' + id);
            if (!el) { return; }
            el.classList.toggle('is-locked', on);
            // The server ignores these fields when resident_id is set, so a
            // disabled select (not submitted) is fine.
            if (el.tagName === 'SELECT') { el.disabled = on; } else { el.readOnly = on; }
        });
        picked.hidden = !on;
        manualHint.hidden = on;
    }

    function fill(d) {
        var map = { firstname: d.firstname, midname: d.midname, lastname: d.lastname, dob: d.dob,
                    house_no: d.house_no, sitio: d.sitio, sex: d.sex, civil_status: d.civil_status };
        Object.keys(map).forEach(function (id) {
            var el = form.querySelector('#' + id);
            if (!el) { return; }
            var v = map[id] || '';
            if (el.tagName === 'SELECT' && v !== '' && !Array.prototype.some.call(el.options, function (o) { return o.value === v; })) {
                el.appendChild(new Option(v, v));
            }
            el.value = v;
        });
    }

    function loadResident(id, focusNext) {
        return fetch(searchUrl + '?id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) {
                residentId.value = d.id;
                fill(d);
                lock(true);
                pickedName.textContent = [d.firstname, d.lastname].join(' ');
                validDocs = d.valid_docs || [];
                updateDupWarning();
                if (focusNext) { docSel.focus(); }
            })
            .catch(function () {
                residentId.value = '';
                lock(false);
                validDocs = [];
                updateDupWarning();
            });
    }

    function pick(id) {
        closeList();
        search.value = '';
        loadResident(id, true);
    }

    search.addEventListener('input', function () {
        var q = search.value.trim();
        clearTimeout(timer);
        if (q.length < 2) { closeList(); return; }
        timer = setTimeout(function () {
            var mine = ++seq;
            fetch(searchUrl + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (items) { if (mine === seq) { renderList(items, 'No matching residents. Type their details below instead.'); } })
                .catch(function () {});
        }, 250);
    });

    search.addEventListener('keydown', function (e) {
        if (list.hidden || !results.length) {
            if (e.key === 'Enter') { e.preventDefault(); } // never submit the form from the search box
            return;
        }
        if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(active + 1, results.length - 1); highlight(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(active - 1, 0); highlight(); }
        else if (e.key === 'Enter') { e.preventDefault(); pick(results[Math.max(active, 0)].id); }
        else if (e.key === 'Escape') { closeList(); }
    });
    search.addEventListener('blur', function () { setTimeout(closeList, 100); });

    form.querySelector('[data-picked-clear]').addEventListener('click', function () {
        residentId.value = '';
        lock(false);
        fieldIds.forEach(function (id) {
            var el = form.querySelector('#' + id);
            if (el) { el.value = ''; }
        });
        validDocs = [];
        updateDupWarning();
        search.focus();
    });

    if (residentId.value) {
        lock(true);                       // a failed submit came back with someone picked
        loadResident(residentId.value, false);
    }

    /* ---- 2. amount: the walk-in fee per copy x copies, not editable ---- */
    function updateAmount() {
        var n = parseInt(copies.value, 10);
        n = n > 0 ? n : 0;
        var total = Math.round(copyFee * n * 100) / 100;
        amount.value = peso(total);
        expectedEl.textContent = peso(copyFee) + ' per copy × ' + n + (n === 1 ? ' copy' : ' copies') + ' = ' + peso(total);
    }
    copies.addEventListener('input', updateAmount);
    copies.addEventListener('change', updateAmount);
    updateAmount();

    // E-Wallet or Bank Transfer goes through PayMongo: the button makes a QR code for the resident instead of issuing now.
    function updateSubmit() {
        var opt = paySel.options[paySel.selectedIndex];
        var online = !!(opt && opt.dataset.online === '1');
        submitBtn.textContent = online ? 'Show payment QR' : 'Issue & Print';
        submitBtn.dataset.confirmTitle = online ? 'Show payment QR' : 'Issue & Print';
        submitBtn.dataset.confirmLabel = online ? 'Show the QR code' : 'Issue the document';
        submitBtn.dataset.confirm = online
            ? 'Make a PayMongo payment for this document? The resident scans the QR code and pays by ' + opt.text + '; the document is issued and numbered once the payment goes through.'
            : 'Issue this document now? It is numbered, the amount collected is recorded in Revenue Records, and it cannot be undone (it can only be revoked).';
    }
    paySel.addEventListener('change', updateSubmit);
    updateSubmit();

    /* ---- 3. "already holds this" warning ---------------------- */
    function norm(s) { return String(s || '').trim().replace(/\s+/g, ' ').toLowerCase(); }

    function updateDupWarning() {
        var doc = docSel.value;
        var choice = purposeSel ? purposeSel.value : '';
        var match = null;
        if (doc && choice) {
            match = validDocs.find(function (d) {
                if (String(d.doc_type) !== doc) { return false; }
                return choice === 'other'
                    ? d.purpose_id === null && norm(d.purpose) === norm(purposeOther.value)
                    : String(d.purpose_id) === choice;
            }) || null;
        }
        dupWarning.hidden = !match;
        if (match) {
            var docName = docSel.options[docSel.selectedIndex].dataset.name || 'this document';
            dupWarning.textContent = 'Heads-up: ' + pickedName.textContent + ' already holds a valid ' + docName
                + ' for this purpose (ref ' + match.ref + (match.valid_until ? ', valid until ' + match.valid_until.slice(0, 10) : '')
                + '). You can still issue another.';
        }
    }

    [docSel, purposeSel, purposeOther].forEach(function (el) {
        if (el) {
            el.addEventListener('change', updateDupWarning);
            el.addEventListener('input', updateDupWarning);
        }
    });

    /* ---- 4. emergency contact: Barangay ID only (2026-10) ------- */
    var emergency = form.querySelector('[data-emergency]');
    function updateEmergency() {
        if (!emergency) { return; }
        var opt = docSel.options[docSel.selectedIndex];
        var isId = !!(opt && opt.dataset.name === 'Barangay ID');
        emergency.hidden = !isId;
        emergency.querySelectorAll('input').forEach(function (el) { el.required = isId; });
    }
    docSel.addEventListener('change', updateEmergency);
    updateEmergency();

    /* ---- 5. fields only some documents print (data-docs="A|B") -- */
    var docFields = form.querySelectorAll('[data-docs]');
    function updateDocFields() {
        var opt = docSel.options[docSel.selectedIndex];
        var name = opt ? (opt.dataset.name || '') : '';
        docFields.forEach(function (group) {
            group.hidden = group.dataset.docs.split('|').indexOf(name) === -1;
            group.querySelectorAll('select').forEach(function (el) { el.required = !group.hidden; });
        });
    }
    docSel.addEventListener('change', updateDocFields);
    updateDocFields();
}

/**
 * Document purpose dropdown (2026-10, includes/document-purposes.php's
 * render_purpose_fields()). The server lists every document's purposes in
 * <optgroup data-doc="id"> groups so the form still works without JS;
 * this rebuilds the list to just the document chosen in the linked
 * select, keeps "Other" last, and shows/requires the text box only when
 * "Other" is picked. The server re-validates the pairing either way.
 */
function initPurposeSelect() {
    document.querySelectorAll('select[data-purpose-select]').forEach(function (select) {
        var docSelect = document.getElementById(select.dataset.docSelect);
        var otherGroup = select.form ? select.form.querySelector('[data-purpose-other]') : null;
        var otherInput = otherGroup ? otherGroup.querySelector('input') : null;
        if (!docSelect || !otherGroup || !otherInput) {
            return;
        }

        // Snapshot the server-rendered options once.
        var byDoc = {};
        select.querySelectorAll('optgroup[data-doc]').forEach(function (group) {
            byDoc[group.dataset.doc] = Array.prototype.map.call(group.querySelectorAll('option'), function (o) {
                return { value: o.value, label: o.textContent };
            });
        });
        var otherOption = select.querySelector('option[value="other"]');
        var otherLabel = otherOption ? otherOption.textContent : 'Other';

        function addOption(value, label) {
            var o = document.createElement('option');
            o.value = value;
            o.textContent = label;
            select.appendChild(o);
        }

        function rebuild() {
            var current = select.value;
            var list = byDoc[docSelect.value] || [];
            select.innerHTML = '';
            addOption('', docSelect.value ? '-- Select a purpose --' : '-- Choose a document first --');
            list.forEach(function (p) { addOption(p.value, p.label); });
            addOption('other', otherLabel);
            var stillThere = current === 'other' || list.some(function (p) { return p.value === current; });
            select.value = stillThere ? current : '';
        }

        function toggleOther() {
            var isOther = select.value === 'other';
            otherGroup.hidden = !isOther;
            otherInput.required = isOther;
            otherGroup.querySelector('label').textContent = isOther ? 'Type the purpose *' : 'If Other, type the purpose';
        }

        rebuild();
        toggleOther();
        docSelect.addEventListener('change', function () { rebuild(); toggleOther(); });
        select.addEventListener('change', toggleOther);
    });
}

/**
 * Place of birth: choosing a province suggests its cities/municipalities
 * in the City field (includes/place-of-birth.php renders the fields; the
 * data is assets/data/ph-cities.json). City stays free text, so a place
 * that is not in the list can still be typed. If the list cannot load,
 * the field just behaves as plain text.
 */
function initPlaceOfBirth() {
    var province = document.getElementById('pob_province');
    var city = document.getElementById('pob_city');
    var list = document.getElementById('pob_city_list');
    if (!province || !city || !list || !city.dataset.citiesUrl) {
        return;
    }

    var data = null;
    var shown = province.value;

    function fill(clearOldPick) {
        if (!data) {
            return;
        }
        var previous = data[shown] || [];
        if (clearOldPick && previous.indexOf(city.value.trim()) !== -1) {
            city.value = '';
        }
        shown = province.value;
        var cities = (data[shown] || []).slice();
        // This barangay's own town first, so most residents just pick it.
        var home = city.dataset.homeCity;
        if (home && shown === city.dataset.homeProvince && cities.indexOf(home) > 0) {
            cities.splice(cities.indexOf(home), 1);
            cities.unshift(home);
        }
        list.innerHTML = '';
        cities.forEach(function (name) {
            var option = document.createElement('option');
            option.value = name;
            list.appendChild(option);
        });
        city.placeholder = cities.length ? 'Pick a city/municipality or type one' : 'e.g. Lian';
    }

    province.addEventListener('change', function () { fill(true); });

    fetch(city.dataset.citiesUrl, { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (json) {
            data = json;
            fill(false);
        })
        .catch(function () { /* plain text field is fine */ });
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


/**
 * FAQ page: live filter over the <details> questions (modules/resident/faq.php). Matches question and
 * answer text; groups with no match are hidden, and the count is announced politely for screen readers.
 */
function initFaqFilter() {
    const root = document.querySelector('[data-faq]');
    if (!root) {
        return;
    }
    const input = root.querySelector('#faq-filter');
    const count = root.querySelector('#faq-count');
    const empty = root.querySelector('[data-faq-empty]');
    const items = Array.from(root.querySelectorAll('[data-faq-item]'));
    const groups = Array.from(root.querySelectorAll('[data-faq-group]'));

    input.addEventListener('input', function () {
        const q = input.value.trim().toLowerCase();
        let shown = 0;
        items.forEach(function (item) {
            const hit = q === '' || item.textContent.toLowerCase().indexOf(q) !== -1;
            item.hidden = !hit;
            item.open = q !== '' && hit;
            if (hit) { shown++; }
        });
        groups.forEach(function (g) {
            g.hidden = !g.querySelector('[data-faq-item]:not([hidden])');
        });
        empty.hidden = shown > 0;
        count.textContent = q === '' ? '' : shown + (shown === 1 ? ' question matches.' : ' questions match.');
    });
}

/**
 * Field rules, applied to every form from the field's name/type (or data-validate="name|mobile|email|username|new-password"):
 * disallowed characters are dropped as you type, the length is capped, and a message shows under the field after it
 * is left. A failing field also blocks submit (setCustomValidity). Mirrors includes/input-validation.php, which is
 * the real check. data-phone-input="mobile" is the strict 11-digit 09 form (registration).
 */
const NAME_FIELDS = ['firstname', 'midname', 'lastname', 'emergency_name'];
const PHONE_FIELDS = ['contact_no', 'emergency_contact'];
const PASSWORD_MIN = 8; // keep equal to INPUT_PASSWORD_MIN in includes/input-validation.php
const PASSWORD_RULES = [
    ['length', 'At least ' + PASSWORD_MIN + ' characters', function (v) { return v.length >= PASSWORD_MIN; }],
    ['lower', 'A lowercase letter', function (v) { return /[a-z]/.test(v); }],
    ['upper', 'An uppercase letter', function (v) { return /[A-Z]/.test(v); }],
    ['digit', 'A number', function (v) { return /\d/.test(v); }],
    ['symbol', 'A symbol (for example ! @ # $ %)', function (v) { return /[^A-Za-z0-9\s]/.test(v); }]
];

function fieldKind(input, form) {
    if (input.dataset.validate) {
        return input.dataset.validate;
    }
    const last = (input.name || '').replace(/\]$/, '').split('[').pop();
    if (input.type === 'password') {
        if (input.autocomplete !== 'new-password') {
            return '';
        }
        return /_confirm$/.test(last) ? 'confirm-password' : 'new-password';
    }
    if (input.type === 'email' || last === 'email') {
        return 'email';
    }
    if (input.type === 'tel' || 'phoneInput' in input.dataset || PHONE_FIELDS.indexOf(last) !== -1) {
        return 'mobile';
    }
    if (NAME_FIELDS.indexOf(last) !== -1 && input.type === 'text') {
        return 'name';
    }
    if (last === 'username' && form.querySelector('input[autocomplete="new-password"]')) {
        return 'username';
    }
    return '';
}

const REQUIRED_MSG = 'This field is required.';

function requiredBlurForm(input) {
    return input.required && input.form !== null && input.form.hasAttribute('data-required-blur');
}

/**
 * Forms marked data-required-blur tell the person as soon as they leave a required field empty (text, select,
 * file). Fields that already have a rule (bindFieldRule) report this themselves. Forms that also carry
 * data-required-submit show every missing or invalid required field at once when submitted and focus the first,
 * instead of the browser's own pop-up. A field can set its own wording with data-req-msg (empty) and
 * data-invalid-msg (wrong format).
 */
function initRequiredOnBlur() {
    function isEmpty(el) {
        if (el.type === 'file') {
            return el.files.length === 0;
        }
        if (el.type === 'checkbox' || el.type === 'radio') {
            return !el.checked;
        }
        return el.value.trim() === '';
    }
    function message(el) {
        return el.dataset.reqMsg || REQUIRED_MSG;
    }
    function show(el, text) {
        let msg = el._reqMsg;
        if (!msg && text === '') {
            return;
        }
        if (!msg) {
            msg = document.createElement('p');
            msg.className = 'field-msg';
            msg.id = (el.id || el.name) + '-req-msg';
            msg.setAttribute('role', 'alert');
            const anchor = el.type === 'checkbox' && el.closest('label') ? el.closest('label') : el;
            anchor.insertAdjacentElement('afterend', msg);
            el.setAttribute('aria-describedby', ((el.getAttribute('aria-describedby') || '') + ' ' + msg.id).trim());
            el._reqMsg = msg;
        }
        msg.textContent = text;
        msg.hidden = text === '';
        el.classList.toggle('is-invalid', text !== '');
        el.setAttribute('aria-invalid', text !== '' ? 'true' : 'false');
    }
    function problem(el) {
        if (isEmpty(el)) {
            return message(el);
        }
        if (el.type !== 'checkbox' && el.type !== 'radio' && !el.checkValidity()) {
            return el.dataset.invalidMsg || el.validationMessage;
        }
        return '';
    }
    function target(e) {
        const el = e.target;
        if (!(el instanceof HTMLElement) || !el.matches('input, select, textarea') || el._fieldRule) {
            return null;
        }
        if (el.type === 'hidden' || el.type === 'checkbox' || el.type === 'radio' || el.hidden || !requiredBlurForm(el)) {
            return null;
        }
        return el;
    }
    document.querySelectorAll('form[data-required-submit]').forEach(function (form) {
        form.noValidate = true;
    });
    document.addEventListener('focusout', function (e) {
        const el = target(e);
        if (el) {
            show(el, isEmpty(el) ? message(el) : '');
        }
    });
    ['input', 'change'].forEach(function (type) {
        document.addEventListener(type, function (e) {
            const el = target(e);
            if (el && el._reqMsg && !isEmpty(el)) {
                show(el, '');
            }
            const box = e.target;
            if (box instanceof HTMLInputElement && box.type === 'checkbox' && box._reqMsg && box.checked) {
                show(box, '');
            }
        });
    });
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-required-submit')) {
            return;
        }
        let first = null;
        Array.from(form.elements).forEach(function (el) {
            if (!el.matches('input, select, textarea') || !el.required || el.disabled || el.type === 'hidden'
                || el.closest('[hidden]') || el.getClientRects().length === 0) {
                return;
            }
            const text = problem(el);
            show(el, text);
            if (text !== '' && first === null) {
                first = el;
            }
        });
        if (first !== null) {
            e.preventDefault();
            e.stopImmediatePropagation();
            first.scrollIntoView({ block: 'center' });
            first.focus();
        }
    }, true);
}

/** A trailing "*" in a label becomes a red required mark. */
function initRequiredMarks() {
    function mark() {
        document.querySelectorAll('label').forEach(function (label) {
            const last = label.lastChild;
            if (!last || last.nodeType !== Node.TEXT_NODE || label.querySelector('.req')) {
                return;
            }
            const m = last.nodeValue.match(/^([\s\S]*?)\s*\*\s*$/);
            if (!m) {
                return;
            }
            last.nodeValue = m[1];
            const span = document.createElement('span');
            span.className = 'req';
            span.setAttribute('aria-hidden', 'true');
            span.textContent = ' *';
            label.appendChild(span);
        });
    }
    mark();
    new MutationObserver(mark).observe(document.body, { childList: true, subtree: true });
}

/**
 * Voter details (feedback G1): on a form with #dob, #voter_status and #precinct_no, Voter status becomes required
 * from age 18 and Precinct number when the person is Registered. includes/input-validation.php is the real check.
 */
/** A drop-down with data-other-for shows its text box for "Other" (and for "Dual citizen"), and requires it then. */
function initOtherChoices() {
    document.querySelectorAll('select[data-other-for]').forEach(function (s) {
        var box = document.getElementById(s.dataset.otherFor);
        if (!box) { return; }
        function sync() {
            var dual = s.value === 'Dual citizen';
            var show = dual || s.value === '__other';
            box.style.display = show ? '' : 'none';
            box.required = show;
            box.placeholder = dual ? box.dataset.dualHint : s.dataset.otherHint;
            box.dataset.reqMsg = dual ? 'Enter your other citizenship.' : s.dataset.otherMsg;
            box.maxLength = dual ? parseInt(box.dataset.dualMax, 10) : 50;
            if (!show) { box.value = ''; }
        }
        s.addEventListener('change', function () { sync(); if (box.style.display === '') { box.focus(); } });
        sync();
    });
}

/** data-required-from-age="N" (needs #dob): required from that age. data-required-with="id": required while that field has a value. */
function initConditionalRequired() {
    function setRequired(input, on) {
        input.required = on;
        var label = document.querySelector('label[for="' + input.id + '"]');
        if (!label) { return; }
        var star = label.querySelector('.req');
        if (on && !star) {
            star = document.createElement('span');
            star.className = 'req';
            star.setAttribute('aria-hidden', 'true');
            star.textContent = ' *';
            label.appendChild(star);
        } else if (!on && star) {
            star.remove();
        }
    }
    var dob = document.getElementById('dob');
    document.querySelectorAll('[data-required-from-age]').forEach(function (input) {
        if (!dob) { return; }
        var min = parseInt(input.dataset.requiredFromAge, 10);
        function update() {
            var d = new Date(dob.value);
            var age = null;
            if (!isNaN(d.getTime())) {
                var t = new Date();
                age = t.getFullYear() - d.getFullYear();
                if (t.getMonth() < d.getMonth() || (t.getMonth() === d.getMonth() && t.getDate() < d.getDate())) { age -= 1; }
            }
            setRequired(input, age !== null && age >= min);
        }
        dob.addEventListener('input', update);
        dob.addEventListener('change', update);
        update();
    });
    document.querySelectorAll('[data-required-with]').forEach(function (input) {
        var other = document.getElementById(input.dataset.requiredWith);
        if (!other) { return; }
        function update() { setRequired(input, other.value !== ''); }
        other.addEventListener('change', update);
        update();
    });
}

function initVoterRules() {
    var status = document.getElementById('voter_status');
    var precinct = document.getElementById('precinct_no');
    var dob = document.getElementById('dob');
    if (!status || !precinct || !dob) { return; }

    function mark(input, on) {
        input.required = on;
        var label = document.querySelector('label[for="' + input.id + '"]');
        if (!label) { return; }
        var star = label.querySelector('.req');
        if (on && !star) {
            star = document.createElement('span');
            star.className = 'req';
            star.setAttribute('aria-hidden', 'true');
            star.textContent = ' *';
            label.appendChild(star);
        } else if (!on && star) {
            star.remove();
        }
    }
    function adult() {
        var d = new Date(dob.value);
        if (isNaN(d.getTime())) { return false; }
        var t = new Date();
        var age = t.getFullYear() - d.getFullYear();
        if (t.getMonth() < d.getMonth() || (t.getMonth() === d.getMonth() && t.getDate() < d.getDate())) { age -= 1; }
        return age >= 18;
    }
    function update() {
        mark(status, adult());
        mark(precinct, status.value === 'Registered');
    }
    ['input', 'change'].forEach(function (type) {
        dob.addEventListener(type, update);
        status.addEventListener(type, update);
    });
    update();
}

function initFieldRules() {
    function bindAll() {
        document.querySelectorAll('form').forEach(function (form) {
            form.querySelectorAll('input').forEach(function (input) {
                if (input._fieldRule) {
                    return;
                }
                const kind = fieldKind(input, form);
                if (kind) {
                    input._fieldRule = true;
                    bindFieldRule(form, input, kind);
                }
            });
        });
    }
    bindAll();
    // Rows added later (household members, repeaters) get the same rules.
    new MutationObserver(bindAll).observe(document.body, { childList: true, subtree: true });
}

function bindFieldRule(form, input, kind) {
    const strict = input.dataset.phoneInput === 'mobile';
    let touched = false;
    let msg = null;
    let rules = null;
    let meter = null;

    function showMessage(text) {
        if (kind === 'new-password' && text !== REQUIRED_MSG) {
            return;
        }
        if (!msg) {
            msg = document.createElement('p');
            msg.className = 'field-msg';
            msg.id = (input.id || input.name) + '-msg';
            msg.setAttribute('role', 'alert');
            const anchor = input.closest('.password-field') || input;
            anchor.insertAdjacentElement('afterend', msg);
            input.setAttribute('aria-describedby', ((input.getAttribute('aria-describedby') || '') + ' ' + msg.id).trim());
        }
        msg.textContent = text;
        msg.hidden = text === '';
        input.classList.toggle('is-invalid', text !== '');
        input.setAttribute('aria-invalid', text !== '' ? 'true' : 'false');
    }

    function problem() {
        const v = input.value;
        if (v === '') {
            return requiredBlurForm(input) ? REQUIRED_MSG : '';
        }
        switch (kind) {
            case 'name':
                return /^\p{L}/u.test(v.trim()) ? '' : 'Start with a letter. Names can have letters, spaces, periods, hyphens and apostrophes only.';
            case 'mobile':
                if (strict) {
                    return /^09\d{9}$/.test(v) ? '' : 'Enter an 11-digit mobile number starting with 09, for example 09171234567.';
                }
                return /^(\+?63|0)9\d{9}$/.test(v) || /^0[1-8]\d{7,9}$/.test(v) ? '' : 'Enter a Philippine mobile number like 09171234567 (or a landline with its area code).';
            case 'email':
                return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? '' : 'Enter a valid email address, for example name@example.com.';
            case 'username':
                return /^[A-Za-z0-9](?:[A-Za-z0-9._-]{2,28}[A-Za-z0-9])$/.test(v) ? '' : 'Use 4 to 30 letters, numbers, dots, hyphens or underscores. Start and end with a letter or number.';
            case 'new-password': {
                const user = form.querySelector('input[name="username"]');
                if (user && user.value.length >= 3 && v.toLowerCase().indexOf(user.value.toLowerCase()) !== -1) {
                    return 'Your password must not contain your username.';
                }
                return PASSWORD_RULES.every(function (r) { return r[2](v); }) ? '' : 'Your password must meet every requirement listed below.';
            }
            case 'confirm-password': {
                const main = form.querySelector('input[name="' + input.name.replace(/_confirm$/, '') + '"]');
                return !main || main.value === v ? '' : 'The two passwords do not match.';
            }
        }
        return '';
    }

    function sanitize() {
        let v = input.value;
        switch (kind) {
            case 'name':
                v = v.replace(/[^\p{L}\p{M} .'’-]/gu, '');
                break;
            case 'mobile':
                if (strict) {
                    v = v.replace(/\D/g, '');
                    if (v.length > 11 && /^63/.test(v)) {
                        v = '0' + v.slice(2);
                    }
                    v = v.slice(0, 11);
                } else {
                    v = v.replace(/(?!^\+)[^0-9]/g, '').slice(0, 13);
                }
                break;
            case 'email':
                v = v.replace(/\s/g, '');
                break;
            case 'username':
                v = v.replace(/[^A-Za-z0-9._-]/g, '');
                break;
        }
        if (v !== input.value) {
            input.value = v;
        }
    }

    function refresh(show) {
        const text = problem();
        input.setCustomValidity(text);
        if (rules) {
            const v = input.value;
            rules.forEach(function (li) {
                const r = PASSWORD_RULES.filter(function (x) { return x[0] === li.dataset.rule; })[0];
                li.classList.toggle('is-met', r[2](v));
            });
            meter.hidden = v === '';
            const met = PASSWORD_RULES.filter(function (r) { return r[2](v); }).length;
            const level = met < 5 ? ['Weak', 'weak'] : (v.length >= 12 ? ['Strong', 'strong'] : ['Okay', 'okay']);
            meter.querySelector('.pw-meter-bar').className = 'pw-meter-bar is-' + level[1];
            meter.querySelector('.pw-meter-label').textContent = level[0];
        }
        if (show || touched) {
            showMessage(text);
        }
        if (kind === 'new-password') {
            const confirm = form.querySelector('input[name="' + input.name + '_confirm"]');
            if (confirm) {
                confirm.dispatchEvent(new Event('rulecheck'));
            }
        }
    }

    if (kind === 'name') {
        input.maxLength = 50;
    } else if (kind === 'mobile') {
        input.maxLength = strict ? 11 : 13;
        input.inputMode = 'tel';
        if (strict) {
            input.pattern = '09[0-9]{9}';
            input.title = 'An 11-digit mobile number starting with 09, for example 09171234567';
        } else {
            input.removeAttribute('pattern');
        }
    } else if (kind === 'email') {
        input.maxLength = 50;
    } else if (kind === 'username') {
        input.maxLength = 30;
    } else if (kind === 'new-password') {
        input.maxLength = 64;
        input.removeAttribute('minlength');
        const ul = document.createElement('ul');
        ul.className = 'pw-rules';
        ul.setAttribute('aria-live', 'polite');
        PASSWORD_RULES.forEach(function (r) {
            const li = document.createElement('li');
            li.dataset.rule = r[0];
            li.textContent = r[1];
            ul.appendChild(li);
        });
        meter = document.createElement('div');
        meter.className = 'pw-meter';
        meter.hidden = true;
        meter.innerHTML = '<span class="pw-meter-bar"></span><span class="pw-meter-label"></span>';
        const anchor = input.closest('.password-field') || input;
        anchor.insertAdjacentElement('afterend', ul);
        ul.insertAdjacentElement('afterend', meter);
        rules = Array.from(ul.children);

        const caps = document.createElement('p');
        caps.className = 'field-msg';
        caps.hidden = true;
        caps.textContent = 'Caps Lock is on.';
        anchor.insertAdjacentElement('afterend', caps);
        input.addEventListener('keyup', function (e) {
            caps.hidden = !(e.getModifierState && e.getModifierState('CapsLock'));
        });
        input.addEventListener('blur', function () { caps.hidden = true; });
    } else if (kind === 'confirm-password') {
        input.maxLength = 64;
        input.removeAttribute('minlength');
        input.addEventListener('rulecheck', function () { refresh(false); });
    }

    input.addEventListener('input', function () {
        sanitize();
        refresh(false);
    });
    input.addEventListener('blur', function () {
        if (kind === 'name' || kind === 'email') {
            const t = kind === 'email' ? input.value.trim().toLowerCase() : input.value.trim().replace(/\s{2,}/g, ' ');
            if (t !== input.value) {
                input.value = t;
            }
        }
        touched = true;
        refresh(true);
    });
    sanitize();
    refresh(false);
}
