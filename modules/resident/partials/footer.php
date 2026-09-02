<?php
/**
 * =====================================================================
 * RESIDENT PORTAL FOOTER — modules/resident/partials/footer.php
 * =====================================================================
 * Closes out whatever partials/header.php opened (.resident-content-
 * inner, .resident-content, .resident-container), then renders the
 * footer and shared scripts. Include this as the last thing on every
 * public-facing page.
 * =====================================================================
 */

// Normally set by partials/header.php (always included before this
// file); the ?? keeps the footer standalone-safe just in case.
$portal = $portal ?? (BASE_URL . '/modules/resident');
?>
            </div>
        </main>

        <footer class="resident-footer">
            <div class="resident-footer-inner">
                <div>
                    <h3>Barangay Balibago</h3>
                    <p>Lian, Batangas, Philippines</p>
                    <p>Serving our community with transparency and care.</p>
                </div>
                <div>
                    <h3>Contact</h3>
                    <p>Barangay Hall, Barangay Balibago, Lian, Batangas</p>
                    <p>Phone: (043) 000-0000</p>
                    <p>Email: barangaybalibago.lian@gmail.com</p>
                </div>
                <div>
                    <h3>Quick Links</h3>
                    <p><a href="<?= esc($portal) ?>/services.php">Services</a></p>
                    <p><a href="<?= esc($portal) ?>/announcements.php">Announcements</a></p>
                    <p><a href="<?= esc($portal) ?>/about.php">About</a></p>
                </div>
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
