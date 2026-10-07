<?php
/**
 * =====================================================================
 * RESIDENT PORTAL FOOTER  modules/resident/partials/footer.php
 * =====================================================================
 * Closes out whatever partials/header.php opened (.resident-content-
 * inner, .resident-content, .resident-container), then renders the
 * footer and shared scripts. Include this as the last thing on every
 * public-facing page.
 *
 * Address/hours/phone/email, each with an inline SVG icon in a soft
 * round chip, then a copyright + Terms/Privacy row. No wordmark or
 * tagline: the navbar brand sits right above on every page. The icons
 * are aria-hidden, so each item carries an .sr-only label instead. All
 * contact data comes from Barangay Settings (2.8.5), never hardcoded.
 * The staff login is deliberately NOT linked here; it is linked only from
 * the resident login modal (see /staff, partials/login-modal.php).
 * =====================================================================
 */
require_once __DIR__ . '/../../../includes/barangay-settings.php';

$footer_portal  = BASE_URL . '/modules/resident';
$footer_phone   = barangay_setting('contact_phone');
$footer_email   = barangay_setting('contact_email');
$footer_address = barangay_setting('contact_address');
$footer_hours   = barangay_setting('office_hours');
// tel: wants digits only (plus a leading +); the display text keeps its formatting.
$footer_tel = preg_replace('/(?!^\+)[^0-9]/', '', $footer_phone);
?>
            </div>
        </main>

        <footer class="resident-footer" aria-label="Barangay contact information">
            <div class="resident-footer-contacts">
                <?php if ($footer_address !== ''): ?>
                    <div class="resident-footer-item">
                        <svg class="resident-footer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                        <p class="resident-footer-text"><span class="sr-only">Address: </span><?= esc($footer_address) ?></p>
                    </div>
                <?php endif; ?>

                <?php if ($footer_hours !== ''): ?>
                    <div class="resident-footer-item">
                        <svg class="resident-footer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                        <p class="resident-footer-text"><span class="sr-only">Office hours: </span><?= esc($footer_hours) ?></p>
                    </div>
                <?php endif; ?>

                <?php if ($footer_phone !== ''): ?>
                    <div class="resident-footer-item">
                        <svg class="resident-footer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                        </svg>
                        <span class="sr-only">Phone: </span><a class="resident-footer-link" href="tel:<?= esc($footer_tel) ?>"><?= esc($footer_phone) ?></a>
                    </div>
                <?php endif; ?>

                <?php if ($footer_email !== ''): ?>
                    <div class="resident-footer-item">
                        <svg class="resident-footer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                            <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                        </svg>
                        <span class="sr-only">Email: </span><a class="resident-footer-link" href="mailto:<?= esc($footer_email) ?>"><?= esc($footer_email) ?></a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="resident-footer-bottom">
                <span>&copy; <?= date('Y') ?> Barangay Balibago, Lian, Batangas</span>
                <nav class="resident-footer-links" aria-label="Legal">
                    <a href="<?= esc($footer_portal) ?>/terms-of-service.php">Terms of Service</a>
                    <a href="<?= esc($footer_portal) ?>/privacy-policy.php">Privacy Policy</a>
                </nav>
            </div>
        </footer>
    </div>

    <?php
    // Floating FAQ chatbot (MODULE_SPEC.md 1.2)  every resident-facing
    // page, no login required. Behaviour: assets/js/ui.js initChatbot().
    require __DIR__ . '/../chatbot/widget.php';

    // Login modal (Phase 15)  non-logged-in guests only, triggered by
    // the data-login-modal-trigger button in header.php. Opens a form
    // overlay on top of the current page rather than navigating to
    // login.php. Behaviour: assets/js/ui.js initLoginModal().
    require __DIR__ . '/login-modal.php';
    ?>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
