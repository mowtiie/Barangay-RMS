<?php
/**
 * =====================================================================
 * FAQ CHATBOT CONTROLLER — modules/resident/chatbot/controller.php
 * =====================================================================
 * AJAX endpoint for the floating chat widget (partials/footer.php ->
 * chatbot/widget.php). Takes the visitor's message, runs it through
 * includes/chatbot-rules.php, returns the matched reply as JSON.
 *
 * MODULE_SPEC.md 1.2 — NO LOGIN REQUIRED: a resident should be able to
 * ask questions before registering. So there's no require_login() here.
 *
 * CSRF is still checked: the widget is server-rendered on every resident
 * page and every visitor (anonymous included) has a session, so the
 * token is always available — this just keeps the endpoint consistent
 * with every other POST in the app. The handler is otherwise a pure
 * lookup: no DB writes, no session changes, nothing reflected back from
 * the message into the reply.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/chatbot-rules.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST only']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Your session expired — please refresh the page and try again.']);
    exit;
}

$message = trim((string) ($_POST['message'] ?? ''));

if ($message === '') {
    echo json_encode(['ok' => true, 'reply' => "Type a question and I'll do my best to help."]);
    exit;
}

// Cap the input — the matcher only needs a keyword, and there's no
// reason to process an essay.
if (mb_strlen($message) > 500) {
    $message = mb_substr($message, 0, 500);
}

echo json_encode(['ok' => true, 'reply' => chatbot_answer($message)]);
