<?php
/**
 * Server-Sent Events stream for the staff lists (docs/plans/AUTOREFRESH_SSE_PLAN.md). Sends only event names, never data.
 * ready: stream open. changed: the topic differs from ?sig=. end: time is up, reconnect. busy: no free slot, use polling.
 */

define('SSE_REQUEST', true);
require_once __DIR__ . '/../../includes/init.php';

$topics = sse_topics();
$topic = (string) ($_GET['topic'] ?? '');

if (!IS_LOGGED_IN) {
    http_response_code(401);
    exit;
}
if (!isset($topics[$topic]) || !has_permission($topics[$topic]['permission'])) {
    http_response_code(403);
    exit;
}
$since = (string) ($_GET['sig'] ?? '');

session_write_close();

@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
@ini_set('implicit_flush', '1');
ignore_user_abort(false);
@set_time_limit(SSE_STREAM_SECONDS + 15);
while (ob_get_level() > 0) {
    @ob_end_clean();
}
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
header('X-LiteSpeed-Cache-Control: no-cache');

function sse_send(string $event): void
{
    echo "event: {$event}\ndata: {}\n\n";
    flush();
}

echo ':' . str_repeat(' ', 2048) . "\n\n";
echo "retry: 600000\n\n";
flush();

$slot = sse_slot_acquire();
if ($slot === null) {
    sse_send('busy');
    exit;
}

sse_send('ready');
$start = time();
while (time() - $start < SSE_STREAM_SECONDS) {
    if (sse_signature($pdo, $topic) !== $since) {
        sse_send('changed');
        exit;
    }
    sleep(SSE_CHECK_SECONDS);
    echo ": \n\n";
    flush();
    if (connection_aborted()) {
        exit;
    }
}
sse_send('end');
