<?php
/**
 * =====================================================================
 * RESIDENT PORTAL FOOTER — modules/resident/portal/partials/footer.php
 * =====================================================================
 * Closes out what partials/header.php opened (.main-content,
 * .admin-layout, .admin-container). No login modal here (the portal is
 * login-gated by definition) — the floating FAQ chatbot still renders,
 * same as every other resident-facing page (MODULE_SPEC.md 1.2).
 * =====================================================================
 */
?>
            </div>
        </div>
    </div>

    <?php require __DIR__ . '/../../chatbot/widget.php'; ?>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
