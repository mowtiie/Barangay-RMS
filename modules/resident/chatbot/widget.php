<?php
/**
 * The floating chat bubble and window, included once by modules/resident/partials/footer.php so it
 * appears on every resident page. No login. Behaviour is initChatbot() in assets/js/ui.js and styling
 * is .chatbot* in components.css; this file only renders markup.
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
