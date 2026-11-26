<?php
/**
 * Server push for the staff lists (Server-Sent Events), defense item G11 step 2. Plan: docs/plans/AUTOREFRESH_SSE_PLAN.md.
 * The endpoint (modules/shared/events.php) holds one request open per staff page and says "changed" when a topic's
 * signature differs from the one the page was drawn with. Shared hosting limits concurrent PHP processes, so the number
 * of open streams is capped with lock-file slots; a page that gets no slot keeps the timed refresh in ui.js.
 */

const SSE_DEFAULT_MAX_CONNECTIONS = 8;
const SSE_STREAM_SECONDS = 25;
const SSE_CHECK_SECONDS = 2;

/** @return array<string, array{permission: string, sql: string}> */
function sse_topics(): array
{
    return [
        'verification' => [
            'permission' => 'resident_verification.view',
            'sql' => "SELECT COUNT(*), COUNT(archive), COALESCE(MAX(id), 0), COALESCE(MAX(date_modified), ''),
                             COALESCE(SUM(CRC32(COALESCE(verification_status, ''))), 0)
                      FROM resident_records WHERE username IS NOT NULL",
        ],
        'documents' => [
            'permission' => 'document_requests.view',
            'sql' => "SELECT COUNT(*), COUNT(archive), COALESCE(MAX(id), 0), COALESCE(MAX(date_modified), ''),
                             COALESCE(SUM(docreq_status), 0), COALESCE(SUM(CRC32(COALESCE(transac_status, ''))), 0)
                      FROM document_request",
        ],
        'court' => [
            'permission' => 'court_reservations.view',
            'sql' => "SELECT COUNT(*), COALESCE(MAX(id), 0), COALESCE(SUM(CRC32(COALESCE(status, ''))), 0),
                             COALESCE(SUM(CRC32(COALESCE(refund_status, ''))), 0),
                             COALESCE(SUM(CRC32(CONCAT(reservation_date, time_start, time_end))), 0)
                      FROM court_reservations",
        ],
    ];
}

/** 0 turns server push off, blank takes the default. */
function sse_max_connections(): int
{
    global $env;
    $raw = trim((string) ($env['SSE_MAX_CONNECTIONS'] ?? ''));
    if ($raw === '' || !ctype_digit($raw)) {
        return SSE_DEFAULT_MAX_CONNECTIONS;
    }
    return min(40, (int) $raw);
}

function sse_signature(PDO $pdo, string $topic): string
{
    $topics = sse_topics();
    if (!isset($topics[$topic])) {
        return '';
    }
    try {
        $row = $pdo->query($topics[$topic]['sql'])->fetch(PDO::FETCH_NUM);
    } catch (PDOException $e) {
        return '';
    }
    return $row ? md5(implode('|', $row)) : '';
}

/** Attributes for the element that carries data-autorefresh; empty when push is off or not allowed. */
function sse_region_attrs(PDO $pdo, string $topic): string
{
    $topics = sse_topics();
    if (sse_max_connections() < 1 || !isset($topics[$topic]) || !has_permission($topics[$topic]['permission'])) {
        return '';
    }
    $sig = sse_signature($pdo, $topic);
    if ($sig === '') {
        return '';
    }
    $url = BASE_URL . '/modules/shared/events.php?topic=' . rawurlencode($topic);
    return ' data-autorefresh-stream="' . esc($url) . '" data-autorefresh-sig="' . esc($sig) . '"';
}

/**
 * Takes a free slot or returns null when all are in use. The lock is held by the returned handle and the system
 * drops it when the script ends, so a crashed stream never keeps a slot.
 *
 * @return resource|null
 */
function sse_slot_acquire()
{
    $max = sse_max_connections();
    $dir = dirname(__DIR__) . '/uploads/.sse';
    if ($max < 1 || (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir))) {
        return null;
    }
    for ($i = 0; $i < $max; $i++) {
        $handle = @fopen($dir . '/slot-' . $i . '.lock', 'c');
        if ($handle && flock($handle, LOCK_EX | LOCK_NB)) {
            return $handle;
        }
        if ($handle) {
            fclose($handle);
        }
    }
    return null;
}
