<?php
/**
 * =====================================================================
 * RESIDENT PORTAL FOOTER — modules/resident/partials/footer.php
 * =====================================================================
 * Closes out whatever partials/header.php opened (.resident-content-
 * inner, .resident-content, .resident-container), then renders the
 * footer and shared scripts. Include this as the last thing on every
 * public-facing page.
 *
 * Deliberately just a copyright line plus the Terms/Privacy links —
 * the barangay description, contact details, and quick links this
 * footer used to carry now live on about.php instead (they read as
 * reference content, not something every single page needs to repeat).
 * Terms/Privacy are the exception: they need to be reachable from
 * every page, not just linked once from the registration form.
 * =====================================================================
 */
$footer_portal = BASE_URL . '/modules/resident';
?>
            </div>
        </main>

        <footer class="resident-footer">
            <div class="resident-footer-links">
                <a href="<?= esc($footer_portal) ?>/terms-of-service.php">Terms of Service</a>
                <a href="<?= esc($footer_portal) ?>/privacy-policy.php">Privacy Policy</a>
            </div>
            <div class="resident-footer-bottom">
                &copy; <?= date('Y') ?> Barangay Balibago, Lian, Batangas. All rights reserved.
            </div>
        </footer>
    </div>

    <?php
    // Floating FAQ chatbot (MODULE_SPEC.md 1.2) — every resident-facing
    // page, no login required. Behaviour: assets/js/ui.js initChatbot().
    require __DIR__ . '/../chatbot/widget.php';
    ?>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
