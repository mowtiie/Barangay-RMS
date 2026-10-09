<?php
/**
 * Closes what partials/header.php opened. No login modal (the portal is login-gated); the FAQ chatbot
 * still renders.
 */
?>
            </div>
        </div>
    </div>

    <?php require __DIR__ . '/../../chatbot/widget.php'; ?>

    <script src="<?= esc(BASE_URL) ?>/assets/js/ui.js"></script>
</body>
</html>
