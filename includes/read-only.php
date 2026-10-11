<?php
/**
 * Downtime copy (docs/guides/DOWNTIME_COPY.md): a laptop at the barangay hall runs this system from a restored backup when the
 * internet is down. .env READ_ONLY_MODE=1 makes that copy lookups only: every save is refused (a POST, except the staff
 * login), a banner says so, and the things that need the internet or would change the copy on their own (the emailed login
 * code, automatic backups, data retention, queued email) switch themselves off. Blank or 0 = a normal system.
 */

/** Only the value 1 turns it on (on/yes/true read as 1 in .env). */
function app_read_only(): bool
{
    global $env;
    return trim((string) ($env['READ_ONLY_MODE'] ?? '')) === '1';
}

/** Which backup this copy was restored from, written by scripts/tools/downtime-restore.php, or null. */
function downtime_info(): ?array
{
    $file = dirname(__DIR__) . '/config/downtime.json';
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

/** Refuse anything that would save data. The staff login stays open so people can sign in to look things up. */
function read_only_guard(): void
{
    if (!app_read_only() || PHP_SAPI === 'cli') {
        return;
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (str_ends_with($path, '/modules/admin/login.php')) {
        return;
    }

    $message = 'This is the downtime copy: it is for lookups only, and nothing can be saved here. Write it down and enter it on the live system when the internet is back.';
    http_response_code(403);
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== '') {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'error' => $message]);
        exit;
    }
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Downtime copy</title></head>'
        . '<body style="font-family:sans-serif;max-width:560px;margin:15vh auto;padding:0 16px;"><h1>Downtime copy</h1><p>'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><p><a href="javascript:history.back()">Go back</a></p></body></html>';
    exit;
}

/** The strip shown under the staff top bar and on the staff login page. */
function render_read_only_banner(): void
{
    if (!app_read_only()) {
        return;
    }
    $info = downtime_info();
    $as_of = '';
    if (!empty($info['backup_date'])) {
        $as_of = ' Data as of ' . htmlspecialchars(date('F j, Y g:i A', strtotime((string) $info['backup_date'])), ENT_QUOTES, 'UTF-8') . '.';
    }
    echo '<div class="readonly-banner" role="status"><strong>Downtime copy: lookups only.</strong> Nothing done here is saved to the live system.'
        . $as_of . ' Write new records down and enter them when the internet is back.</div>' . "\n";
}
