<?php
/**
 * AJAX endpoint for the floating chat widget: runs the visitor's message through
 * includes/chatbot-rules.php and returns the reply as JSON. No login (MODULE_SPEC 1.2: a resident can
 * ask before registering). CSRF is still checked, since every visitor has a session and the widget is
 * server-rendered.
 * The chatbot never reads a request or a reservation: it cannot report the status of a document or a
 * court reservation (adviser, 2026-10), so it reads no resident data. The only thing it reads is the public contact block from Barangay Settings.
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
    echo json_encode(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.']);
    exit;
}

$message = trim((string) ($_POST['message'] ?? ''));

if ($message === '') {
    echo json_encode(['ok' => true, 'reply' => "Type a question and I'll do my best to help."]);
    exit;
}

// Cap the input, the matcher only needs a keyword, and there's no
// reason to process an essay.
if (mb_strlen($message) > 500) {
    $message = mb_substr($message, 0, 500);
}

$reply = chatbot_answer($message);

echo json_encode(['ok' => true, 'reply' => $reply]);
