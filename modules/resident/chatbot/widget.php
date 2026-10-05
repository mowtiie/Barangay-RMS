<?php
/**
 * =====================================================================
 * FAQ CHATBOT WIDGET  modules/resident/chatbot/widget.php
 * =====================================================================
 * The floating chat bubble + expandable window. Included once by
 * modules/resident/partials/footer.php, so it appears on every
 * resident-facing page. No login required (MODULE_SPEC.md 1.2).
 *
 * Behaviour lives in assets/js/ui.js -> initChatbot(); styling in
 * assets/css/components.css (.chatbot*). This file only renders markup.
 *
 * $portal and BASE_URL are already defined by init.php / header.php by
 * the time footer.php pulls this in; the ?? fallback keeps it safe if
 * something includes it standalone.
 * =====================================================================
 */

$chatbot_portal = $portal ?? (BASE_URL . '/modules/resident');
?>
<div class="chatbot" id="chatbot"
     data-endpoint="<?= esc($chatbot_portal) ?>/chatbot/controller.php"
     data-csrf="<?= esc(generate_csrf_token()) ?>">

    <button type="button" class="chatbot-toggle" aria-label="Open the barangay assistant" aria-expanded="false">
        <span class="chatbot-toggle-icon" aria-hidden="true">&#128172;</span>
    </button>

    <div class="chatbot-window" role="dialog" aria-label="Barangay assistant">
        <div class="chatbot-header">
            <span>Barangay Assistant</span>
            <button type="button" class="chatbot-close" aria-label="Close chat">&times;</button>
        </div>

        <div class="chatbot-messages" id="chatbot-messages" aria-live="polite">
            <div class="chatbot-msg chatbot-msg--bot">
                Hi! I'm the <?= esc(BARANGAY_NAME) ?> assistant. Ask me about requesting a document,
                tracking a request, reserving the court, the survey, or registering your account.
            </div>
            <div class="chatbot-suggestions" id="chatbot-suggestions">
                <button type="button" class="chatbot-suggestion" data-q="I want to request a document">Request a document</button>
                <button type="button" class="chatbot-suggestion" data-q="Track my document request">Track my request</button>
            </div>
        </div>

        <form class="chatbot-form" id="chatbot-form" autocomplete="off">
            <input type="text" id="chatbot-text" name="message"
                   placeholder="Type your question…" maxlength="500" aria-label="Your message">
            <button type="submit" class="chatbot-send" aria-label="Send">&#10148;</button>
        </form>
    </div>
</div>
