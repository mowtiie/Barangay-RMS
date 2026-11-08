<?php
/**
 * Temporary host check for Server-Sent Events (defense item G11, docs/plans/AUTOREFRESH_SSE_PLAN.md).
 * Standalone: copy this one file to the web root of the host, set $KEY below, open sse-check.php?k=YOUR_KEY,
 * run the two tests, then DELETE the file. It refuses to run until a key is set, so it is safe in the repo.
 */

$KEY = 'bb3264b33a67ae39';

header('X-Robots-Tag: noindex');
if ($KEY === '' || !hash_equals($KEY, (string) ($_GET['k'] ?? ''))) {
    http_response_code(403);
    exit('Set $KEY at the top of this file, then open ?k=YOUR_KEY.');
}
$k = rawurlencode($KEY);

if (isset($_GET['ping'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true, 'time' => microtime(true)]);
    exit;
}

if (isset($_GET['stream']) || isset($_GET['hold'])) {
    $hold = isset($_GET['hold']);
    $secs = $hold ? max(5, min(60, (int) ($_GET['secs'] ?? 20))) : 10;
    $every = $hold ? 2 : 1;

    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    ignore_user_abort(false);
    @set_time_limit($secs + 15);
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache, no-transform');
    header('X-Accel-Buffering: no');
    header('X-LiteSpeed-Cache-Control: no-cache');

    echo ':' . str_repeat(' ', 2048) . "\n\n";
    echo "retry: 600000\n\n";
    flush();

    $start = microtime(true);
    for ($i = 1; microtime(true) - $start < $secs; $i++) {
        echo 'data: ' . json_encode(['n' => $i, 'server_time' => microtime(true), 'elapsed' => round(microtime(true) - $start, 1)]) . "\n\n";
        flush();
        if (connection_aborted()) {
            exit;
        }
        sleep($every);
    }
    echo "event: done\ndata: {}\n\n";
    flush();
    exit;
}

$info = [
    'PHP version' => PHP_VERSION,
    'PHP SAPI' => PHP_SAPI,
    'Server software' => $_SERVER['SERVER_SOFTWARE'] ?? '(unknown)',
    'HTTP protocol' => $_SERVER['SERVER_PROTOCOL'] ?? '',
    'max_execution_time' => ini_get('max_execution_time') . ' s',
    'output_buffering' => var_export(ini_get('output_buffering'), true),
    'zlib.output_compression' => var_export(ini_get('zlib.output_compression'), true),
    'implicit_flush' => var_export(ini_get('implicit_flush'), true),
    'set_time_limit allowed' => (function_exists('set_time_limit') && !in_array('set_time_limit', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) ? 'yes' : 'no',
    'memory_limit' => ini_get('memory_limit'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>SSE host check</title>
<style>
    body { font-family: system-ui, sans-serif; max-width: 760px; margin: 24px auto; padding: 0 16px; line-height: 1.5; }
    table { border-collapse: collapse; width: 100%; margin-bottom: 24px; }
    td, th { border: 1px solid #ccc; padding: 6px 10px; text-align: left; }
    button { padding: 8px 14px; margin-right: 8px; cursor: pointer; }
    pre { background: #f4f4f4; padding: 12px; max-height: 260px; overflow: auto; }
    .ok { color: #0a7a3d; font-weight: bold; } .bad { color: #b00020; font-weight: bold; }
    input[type=number] { width: 70px; padding: 6px; }
</style>
</head>
<body>
<h1>SSE host check</h1>
<p>Delete this file from the host when you are done.</p>

<table>
<?php foreach ($info as $name => $value): ?>
    <tr><th><?= htmlspecialchars($name) ?></th><td><?= htmlspecialchars((string) $value) ?></td></tr>
<?php endforeach; ?>
</table>

<h2>Test 1: does it stream live?</h2>
<p>Ten messages, one per second. Live streaming shows them about a second apart. If they all arrive at the end, the host buffers the output.</p>
<button id="t1">Run test 1</button>
<p id="t1-verdict"></p>
<pre id="t1-log"></pre>

<h2>Test 2: how many open connections can the site take?</h2>
<p>Opens several connections that each stay open for the chosen time, then checks whether a normal page request still answers. Start with 3 and raise it slowly. If the number is too high the site may answer 508 or 503 for a moment; the connections close by themselves.</p>
<p>
    Connections <input type="number" id="n" value="3" min="1" max="40">
    Hold for <input type="number" id="secs" value="20" min="5" max="60"> s
    <button id="t2">Run test 2</button>
    <button id="stop">Close all</button>
</p>
<p id="t2-verdict"></p>
<pre id="t2-log"></pre>

<script>
(function () {
    var K = <?= json_encode($KEY) ?>;
    var base = location.pathname + '?k=' + encodeURIComponent(K);
    var open = [];
    function el(id) { return document.getElementById(id); }
    function say(id, text) { el(id).textContent += text + '\n'; }
    function verdict(id, good, text) {
        var v = el(id);
        v.className = good ? 'ok' : 'bad';
        v.textContent = text;
    }
    function secondsSince(t0) { return ((performance.now() - t0) / 1000).toFixed(2); }

    el('t1').addEventListener('click', function () {
        el('t1-log').textContent = '';
        el('t1-verdict').textContent = '';
        var t0 = performance.now();
        var seen = [];
        var finished = false;
        var es = new EventSource(base + '&stream=1');
        say('t1-log', 'Connecting...');
        es.onopen = function () {
            say('t1-log', 'Connection opened after ' + secondsSince(t0) + ' s');
        };
        setTimeout(function () {
            if (finished) { return; }
            es.close();
            verdict('t1-verdict', false,
                'FAIL: no finish after 20 s (' + seen.length + ' messages). '
                + 'The host is holding the output or blocking the stream.');
        }, 20000);
        es.onmessage = function (e) {
            var t = (performance.now() - t0) / 1000;
            seen.push(t);
            say('t1-log', 'message ' + JSON.parse(e.data).n
                + ' arrived at ' + t.toFixed(2) + ' s');
        };
        es.addEventListener('done', function () {
            es.close();
            finished = true;
            var spread = seen.length > 1 ? seen[seen.length - 1] - seen[0] : 0;
            if (seen.length >= 9 && spread >= 7) {
                verdict('t1-verdict', true,
                    'PASS: messages arrived live, spread over ' + spread.toFixed(1) + ' s.');
            } else {
                verdict('t1-verdict', false,
                    'FAIL: ' + seen.length + ' messages over ' + spread.toFixed(1)
                    + ' s. The output is being buffered.');
            }
        });
        es.onerror = function () { say('t1-log', 'connection error or closed'); };
    });

    el('stop').addEventListener('click', function () {
        open.forEach(function (e) { e.close(); });
        open = [];
        say('t2-log', 'closed all');
    });

    el('t2').addEventListener('click', function () {
        open.forEach(function (e) { e.close(); });
        open = [];
        el('t2-log').textContent = '';
        el('t2-verdict').textContent = '';
        var n = parseInt(el('n').value, 10) || 1;
        var secs = parseInt(el('secs').value, 10) || 20;
        var ok = 0;
        var bad = 0;
        for (var i = 0; i < n; i++) {
            var es = new EventSource(base + '&hold=1&secs=' + secs);
            es.onopen = function () { ok++; };
            es.onerror = function () { bad++; this.close(); };
            es.addEventListener('done', function () { this.close(); });
            open.push(es);
        }
        setTimeout(function () {
            var t0 = performance.now();
            fetch(base + '&ping=1', { cache: 'no-store' }).then(function (r) {
                var ms = Math.round(performance.now() - t0);
                say('t2-log', 'Opened ' + ok + ' of ' + n + ' (errors: ' + bad + '). '
                    + 'A normal request answered HTTP ' + r.status + ' in ' + ms
                    + ' ms while they were open.');
                if (ok === n && r.status === 200 && ms < 2000) {
                    verdict('t2-verdict', true, 'PASS at ' + n + ' connections.');
                } else {
                    verdict('t2-verdict', false, 'Trouble at ' + n + ' connections (opened '
                        + ok + ', normal request HTTP ' + r.status + ', ' + ms
                        + ' ms). Use a smaller number as the limit.');
                }
            }).catch(function (err) {
                say('t2-log', 'A normal request failed while ' + n
                    + ' connections were open: ' + err);
                verdict('t2-verdict', false, 'FAIL at ' + n + ' connections.');
            });
        }, 3000);
    });
})();
</script>
</body>
</html>
