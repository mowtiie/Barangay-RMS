<?php
/**
 * =====================================================================
 * FAQ CHATBOT CONTROLLER  modules/resident/chatbot/controller.php
 * =====================================================================
 * AJAX endpoint for the floating chat widget (partials/footer.php ->
 * chatbot/widget.php). Takes the visitor's message, runs it through
 * includes/chatbot-rules.php, returns the matched reply as JSON.
 *
 * MODULE_SPEC.md 1.2  NO LOGIN REQUIRED: a resident should be able to
 * ask questions before registering. So there's no require_login() here.
 *
 * CSRF is still checked: the widget is server-rendered on every resident
 * page and every visitor (anonymous included) has a session, so the
 * token is always available  this just keeps the endpoint consistent
 * with every other POST in the app.
 *
 * REF-CODE STATUS LOOKUP (2026-09, revised 2026-10): before falling
 * through to the keyword matcher, this checks whether the message
 * contains something shaped like a document_request.ref_code (6 chars
 * from generate_ref_code()'s alphabet, includes/document-requests.php).
 *
 *   - With a digit: certainly meant as a code. Looked up; a miss gets
 *     "couldn't find that code" and counts toward the lockout below.
 *   - Letters only: could be an ordinary word ("STREET"), but codes
 *     issued before 2026-10 can be letters only (new codes always have a
 *     digit). Looked up quietly: answered as a code only if it exists,
 *     otherwise the message goes to the keyword matcher as usual, and the
 *     miss doesn't count toward the lockout.
 *
 * Public/no-login/rate-limited, sharing modules/verify-document.php's
 * lockout table and functions (in includes/document-requests.php).
 * UNLIKE that page, status is reported for a request in ANY state
 * (Submitted/Evaluation/Completed), plus archived ones (a rejected request
 * is archived): those get "closed, no longer being processed" instead of
 * "not found". Only the document type and status are revealed, never a
 * name. Otherwise this is still the original pure keyword lookup: no DB
 * writes besides the lockout counter, no session changes, nothing
 * reflected back from the message except a validated, escaped ref_code.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/chatbot-rules.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

/**
 * Code-shaped tokens in $message (6 characters from generate_ref_code()'s
 * alphabet: A-Z minus I/O, digits 2-9), uppercased, split into those with
 * a digit (certainly codes) and letters-only ones (maybe a word).
 *
 * @return array{with_digit: string[], letters_only: string[]}
 */
function extract_ref_code_candidates(string $message): array
{
    $out = ['with_digit' => [], 'letters_only' => []];
    if (!preg_match_all('/\b[A-Za-z0-9]{6}\b/', $message, $matches)) {
        return $out;
    }
    foreach ($matches[0] as $candidate) {
        $candidate = strtoupper($candidate);
        if (!preg_match('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{6}$/', $candidate)) {
            continue;
        }
        $out[preg_match('/[0-9]/', $candidate) ? 'with_digit' : 'letters_only'][] = $candidate;
    }
    return $out;
}

/** The request for $ref_code, archived ones included, or null. */
function chatbot_find_docreq(string $ref_code): ?array
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT dr.ref_code, dr.archive, dt.doctype_name, drs.status_name
         FROM document_request dr
         LEFT JOIN document_type dt ON dr.doc_type = dt.id
         LEFT JOIN document_request_status drs ON dr.docreq_status = drs.id
         WHERE dr.ref_code = ?'
    );
    $stmt->execute([$ref_code]);
    return $stmt->fetch() ?: null;
}

/** The chat reply for a request that was found. */
function chatbot_docreq_found_reply(array $record): string
{
    $doc = '<strong>' . esc($record['doctype_name'] ?? 'document') . '</strong>';
    $ref = '<strong>' . esc($record['ref_code']) . '</strong>';
    $my_requests = chatbot_link('/modules/resident/document-request/index.php?tab=documents', 'My Requests');

    // Rejected requests are archived (modules/admin/document-requests/controller.php).
    if ($record['archive'] !== null && $record['status_name'] !== DOCREQ_STATUS_COMPLETED) {
        return "Your {$doc} request (ref {$ref}) is <strong>closed</strong> and is no longer being processed. "
            . 'If you were not told why, please contact the Barangay Hall, or check ' . $my_requests . ' if you are logged in.';
    }

    $status_note = match ($record['status_name']) {
        DOCREQ_STATUS_SUBMITTED  => 'It has been received and is waiting to be picked up for review.',
        DOCREQ_STATUS_EVALUATION => 'It is currently being reviewed by barangay staff.',
        DOCREQ_STATUS_COMPLETED  => 'It is ready &mdash; you can download it from ' . $my_requests . '.',
        DOCREQ_STATUS_AWAITING_PAYMENT => 'It is waiting for your online payment. Once paid it is issued automatically; pay or cancel it from ' . $my_requests . '.',
        DOCREQ_STATUS_REVOKED    => 'The barangay revoked it, so it is no longer valid. See ' . $my_requests . ' for the reason, or contact the Barangay Hall.',
        default => '',
    };

    return "Your {$doc} request (ref {$ref}) is currently: <strong>" . esc(docreq_status_label($record['status_name'])) . '</strong>. ' . $status_note;
}
/**
 * The reply for a message with code-shaped tokens, or null to fall
 * through to the keyword matcher. Rate-limited and logged the same way
 * modules/verify-document.php protects its own ref_code path, since a
 * code is just as guessable here.
 */
function chatbot_docreq_status_reply(array $candidates): ?string
{
    if (!$candidates['with_digit'] && !$candidates['letters_only']) {
        return null;
    }

    if (document_verify_is_locked_out()) {
        // A letters-only word is probably not a code: just answer the question.
        return $candidates['with_digit']
            ? "You've checked a lot of codes in a short time &mdash; please wait a few minutes, "
                . 'or ' . chatbot_link('/modules/resident/document-request/index.php?tab=documents', 'log in and check My Requests')
                . ' instead.'
            : null;
    }

    foreach (array_merge($candidates['with_digit'], $candidates['letters_only']) as $code) {
        $record = chatbot_find_docreq($code);
        if ($record) {
            clear_document_verify_attempts();
            error_log('Chatbot ref-code lookup: match, code=' . $code . ', status=' . $record['status_name']
                . ($record['archive'] !== null ? ' (archived)' : '') . ', ip=' . login_client_ip());
            return chatbot_docreq_found_reply($record);
        }
    }

    if (!$candidates['with_digit']) {
        return null; // only word-like tokens, none a real code
    }

    $code = $candidates['with_digit'][0];
    record_failed_document_verify();
    error_log('Chatbot ref-code lookup: no match, code=' . $code . ', ip=' . login_client_ip());

    return "I couldn't find a request with the code <strong>" . esc($code) . '</strong>. '
        . 'Double-check it, or ' . chatbot_link('/modules/resident/document-request/index.php?tab=documents', 'check My Requests')
        . " if you're logged in.";
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST only']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Your session expired  please refresh the page and try again.']);
    exit;
}

$message = trim((string) ($_POST['message'] ?? ''));

if ($message === '') {
    echo json_encode(['ok' => true, 'reply' => "Type a question and I'll do my best to help."]);
    exit;
}

// Cap the input  the matcher only needs a keyword, and there's no
// reason to process an essay.
if (mb_strlen($message) > 500) {
    $message = mb_substr($message, 0, 500);
}

$reply = chatbot_docreq_status_reply(extract_ref_code_candidates($message)) ?? chatbot_answer($message);

echo json_encode(['ok' => true, 'reply' => $reply]);
