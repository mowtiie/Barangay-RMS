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
 * with every other POST in the app.
 *
 * REF-CODE STATUS LOOKUP (2026-09): before falling through to the
 * keyword matcher, this checks whether the message contains something
 * shaped like a document_request.ref_code (6 chars from
 * generate_ref_code()'s alphabet, includes/document-requests.php, with
 * at least one digit — real codes are drawn from a mixed letter+digit
 * alphabet, so requiring a digit is what keeps an ordinary 6-letter
 * English word like "STREET" or "GADGET" from being misread as a code;
 * it costs some genuinely all-letter codes, an acceptable trade for
 * never confidently misfiring on plain English). If so, this becomes a
 * real DB lookup + reply — public/no-login/rate-limited, sharing
 * modules/verify-document.php's lockout table and functions (now in
 * includes/document-requests.php since two features need them).
 * UNLIKE that page, status is reported for a request in ANY state
 * (Submitted/Evaluation/Completed), not just Completed, since "where's
 * my request" is the whole point here — verify-document.php exists to
 * prove a *released* document is genuine, a different job. Otherwise
 * this is still the original pure keyword lookup: no DB writes, no
 * session changes, nothing reflected back from the message except a
 * validated, escaped ref_code the visitor typed themselves.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/chatbot-rules.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

/**
 * Pull a standalone 6-character token matching generate_ref_code()'s
 * alphabet (A-Z minus I/O, digits 2-9) out of $message, requiring at
 * least one digit — see this file's header comment for why. Returns
 * the uppercased code, or null if nothing code-shaped is present.
 */
function extract_ref_code_guess(string $message): ?string
{
    if (!preg_match_all('/\b[A-Za-z0-9]{6}\b/', $message, $matches)) {
        return null;
    }

    foreach ($matches[0] as $candidate) {
        $candidate = strtoupper($candidate);
        if (preg_match('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{6}$/', $candidate)
            && preg_match('/[0-9]/', $candidate)
        ) {
            return $candidate;
        }
    }

    return null;
}

/**
 * Look up $ref_code (already validated code-shaped by
 * extract_ref_code_guess()) and build the chat reply — rate-limited and
 * logged the same way modules/verify-document.php protects its own
 * ref_code path, since this is just as guessable.
 */
function chatbot_docreq_status_reply(string $ref_code): string
{
    global $pdo;

    if (document_verify_is_locked_out()) {
        return "You've checked a lot of codes in a short time &mdash; please wait a few minutes, "
            . "or " . chatbot_link('/modules/resident/document-request/index.php#my-requests', 'log in and check My Requests')
            . " instead.";
    }

    $stmt = $pdo->prepare(
        'SELECT dr.ref_code, dt.doctype_name, drs.status_name
         FROM document_request dr
         LEFT JOIN document_type dt ON dr.doc_type = dt.id
         LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
         WHERE dr.ref_code = ? AND dr.archive IS NULL'
    );
    $stmt->execute([$ref_code]);
    $record = $stmt->fetch();

    if (!$record) {
        record_failed_document_verify();
        error_log('Chatbot ref-code lookup: no match, code=' . $ref_code . ', ip=' . login_client_ip());

        return "I couldn't find a request with the code <strong>" . esc($ref_code) . "</strong>. "
            . "Double-check it, or " . chatbot_link('/modules/resident/document-request/index.php#my-requests', 'check My Requests')
            . " if you're logged in.";
    }

    clear_document_verify_attempts();
    error_log('Chatbot ref-code lookup: match, code=' . $ref_code . ', status=' . $record['status_name'] . ', ip=' . login_client_ip());

    $status_note = match ($record['status_name']) {
        DOCREQ_STATUS_SUBMITTED  => 'It has been received and is waiting to be picked up for review.',
        DOCREQ_STATUS_EVALUATION => 'It is currently being reviewed by barangay staff.',
        DOCREQ_STATUS_COMPLETED  => 'It is ready &mdash; you can download it from '
            . chatbot_link('/modules/resident/document-request/index.php#my-requests', 'My Requests') . '.',
        default => '',
    };

    return 'Your <strong>' . esc($record['doctype_name'] ?? 'document') . '</strong> request (ref <strong>'
        . esc($record['ref_code']) . '</strong>) is currently: <strong>' . esc($record['status_name']) . '</strong>. '
        . $status_note;
}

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

$ref_code = extract_ref_code_guess($message);

echo json_encode([
    'ok' => true,
    'reply' => $ref_code !== null ? chatbot_docreq_status_reply($ref_code) : chatbot_answer($message),
]);
