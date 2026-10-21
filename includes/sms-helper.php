<?php
/**
 * SMS notifications through Semaphore (one REST call, no SDK), the same shape as paymongo-helper.php.
 * Used for announcements and court reservation notices (MODULE_SPEC 1.2, 1.3, 1.1.4).
 * - send_sms_notification() ALWAYS writes one sms_log row per message, whether or not Semaphore is
 *   configured or the call succeeds. sms_log has no delivery status, so only the PHP error log tells a
 *   failed send from a good one.
 * - A failure is logged, never thrown: a notification must not break the action that triggered it.
 * - SMS_ENABLED=0 in .env switches SMS off entirely (blank = on): nothing is sent or logged,
 *   announcements skip the broadcast, and the OTP screen stops offering SMS. A blank SEMAPHORE_API_KEY
 *   is the softer log-only mode.
 * Not auto-loaded; require_once it in controllers that send notifications.
 */

require_once __DIR__ . '/../config/db.php';

const SEMAPHORE_API_BASE = 'https://api.semaphore.co/api/v4';

/**
 * Read the Semaphore settings out of .env once and cache them.
 * Parsed independently of config/db.php's $env the same way
 * paymongo_config() does, this file can be require_once'd from a
 * controller function where that variable isn't reliably in scope.
 *
 * @return array{enabled: bool, api_key: string, sender_name: string}
 */
function sms_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $env_file = dirname(__DIR__) . '/.env';
    $env = is_readable($env_file) ? parse_ini_file($env_file) : [];
    if ($env === false) {
        $env = [];
    }

    $enabled = strtolower(trim((string) ($env['SMS_ENABLED'] ?? '')));
    $cfg = [
        'enabled'     => !in_array($enabled, ['0', 'false', 'off', 'no'], true),
        'api_key'     => trim($env['SEMAPHORE_API_KEY'] ?? ''),
        'sender_name' => trim($env['SEMAPHORE_SENDER_NAME'] ?? ''),
    ];
    return $cfg;
}

/** .env SMS_ENABLED, blank/missing means ON (see file header). */
function sms_enabled(): bool
{
    return sms_config()['enabled'];
}

/**
 * True when an API key is present. False means "not configured" 
 * send_sms_notification() still logs the attempt but skips the real
 * API call, same fallback shape as paymongo_is_configured().
 */
function sms_is_configured(): bool
{
    return sms_config()['api_key'] !== '';
}

/**
 * Low-level call to Semaphore's Send Message endpoint.
 *
 * @param string $contact_no PH mobile number, e.g. "09171234567"
 * @param string $message    SMS body
 * @return array{ok: bool, error: ?string}
 */
function semaphore_send_sms(string $contact_no, string $message): array
{
    $cfg = sms_config();
    if (!$cfg['enabled']) {
        return ['ok' => false, 'error' => 'SMS is switched off (.env SMS_ENABLED=0).'];
    }
    if ($cfg['api_key'] === '') {
        return ['ok' => false, 'error' => 'Semaphore API key is not configured (.env SEMAPHORE_API_KEY).'];
    }

    $fields = [
        'apikey'  => $cfg['api_key'],
        'number'  => $contact_no,
        'message' => $message,
    ];
    if ($cfg['sender_name'] !== '') {
        $fields['sendername'] = $cfg['sender_name'];
    }

    $ch = curl_init(SEMAPHORE_API_BASE . '/messages');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);

    $raw = curl_exec($ch);
    $curl_errno = curl_errno($ch);
    $curl_error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curl_errno !== 0) {
        return ['ok' => false, 'error' => 'Network error talking to Semaphore: ' . $curl_error];
    }

    $decoded = json_decode((string) $raw, true);

    if ($status < 200 || $status >= 300) {
        // Semaphore returns errors as a JSON object with a "message" key,
        // or sometimes a bare array of field errors.
        $detail = is_array($decoded) ? ($decoded['message'] ?? json_encode($decoded)) : ('HTTP ' . $status);
        return ['ok' => false, 'error' => (string) $detail];
    }

    // Success responses are a JSON array of one message-status object
    // per recipient; a malformed-but-2xx body still counts as sent.
    return ['ok' => true, 'error' => null];
}

/**
 * "Send" one SMS: calls Semaphore if configured, then always logs the
 * attempt to `sms_log`.
 *
 * Never throws, a notification failure must not break the action that
 * triggered it. On a DB error it writes to the PHP error log and
 * returns false; a failed/skipped Semaphore call is also logged but
 * does NOT stop the sms_log row from being written (see file header).
 *
 * @param string|null $contact_no recipient's mobile number (may be null/
 *                    blank, a resident without one on file; we still log
 *                    the attempt so staff can see who was missed)
 * @param string      $message    the SMS body
 * @return bool, true if the row was written
 */
function send_sms_notification(?string $contact_no, string $message): bool
{
    global $pdo;

    $contact_no = $contact_no !== null ? trim($contact_no) : '';
    $message = trim($message);
    if ($message === '' || !sms_enabled()) {
        return false;
    }

    if ($contact_no !== '' && sms_is_configured()) {
        $res = semaphore_send_sms($contact_no, $message);
        if (!$res['ok']) {
            error_log('semaphore_send_sms failed for ' . $contact_no . ': ' . $res['error']);
        }
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO sms_log (contact_no, message, date_sent) VALUES (?, ?, NOW())'
        );
        $stmt->execute([$contact_no !== '' ? $contact_no : null, $message]);
        return true;
    } catch (PDOException $e) {
        error_log('send_sms_notification failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Broadcast one message to every verified resident who has a contact
 * number on file. Used by the announcement controller's "add" action.
 * Returns the number of recipients logged.
 *
 * Semaphore bulk-sends are still one API call per recipient here (no
 * batching), fine at capstone-demo volume; a real deployment sending
 * to hundreds of residents per announcement would want Semaphore's
 * bulk endpoint instead.
 *
 * @param PDO $pdo
 * @param string $message
 * @return int
 */
function send_sms_broadcast_to_residents(PDO $pdo, string $message): int
{
    if (!sms_enabled()) {
        return 0;
    }
    $rows = $pdo->query(
        "SELECT contact_no FROM resident_records
         WHERE archive IS NULL
           AND verification_status = 'Verified'
           AND residency_status = 'Active'
           AND contact_no IS NOT NULL AND contact_no <> ''
           AND notify_announcements = 1"  // keep in step with ANNOUNCEMENT_SMS_WHERE (announcement-notify.php)
    )->fetchAll(PDO::FETCH_COLUMN);

    $sent = 0;
    foreach ($rows as $contact_no) {
        if (send_sms_notification($contact_no, $message)) {
            $sent++;
        }
    }
    return $sent;
}

/**
 * Text one resident about their own account (verification, census result). A service message, so there is no
 * opt-out category; the barangay name leads so the resident can tell who sent it. Never throws.
 */
function sms_notify_resident(PDO $pdo, int $resident_id, string $message): void
{
    if ($resident_id <= 0) {
        return;
    }
    try {
        $stmt = $pdo->prepare('SELECT contact_no FROM resident_records WHERE id = ?');
        $stmt->execute([$resident_id]);
        send_sms_notification($stmt->fetchColumn() ?: null, BARANGAY_NAME . ': ' . $message);
    } catch (PDOException $e) {
        error_log('sms_notify_resident failed: ' . $e->getMessage());
    }
}

/**
 * Phase 17, does this resident want an SMS for $category? Checked
 * before the document-request and court-reservation SMS triggers (the
 * announcement broadcast filters notify_announcements in its own query
 * above instead, since it's one query for everyone rather than a
 * per-resident lookup). Defaults to true (notify) for a resident who
 * somehow has no row here, or an unrecognized category, this can only
 * ever suppress a notification for someone who explicitly opted out,
 * never silently mute one by accident.
 *
 * Categories map to resident_records.notify_* (includes/init.php,
 * modules/resident/profile/index.php's toggle form), 'document_request'
 * / 'court_reservation'. There's no 'announcement' case since that path
 * never calls this function.
 */
function resident_wants_sms(PDO $pdo, int $resident_id, string $category): bool
{
    $column = match ($category) {
        'document_request'  => 'notify_document_requests',
        'court_reservation'  => 'notify_court_reservations',
        default              => null,
    };
    if ($column === null) {
        return true;
    }

    $stmt = $pdo->prepare("SELECT $column FROM resident_records WHERE id = ?");
    $stmt->execute([$resident_id]);
    $value = $stmt->fetchColumn();

    return $value === false ? true : (bool) (int) $value;
}
