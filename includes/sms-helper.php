<?php
/**
 * =====================================================================
 * SMS NOTIFICATION HELPER — includes/sms-helper.php
 * =====================================================================
 * MODULE_SPEC.md 1.2 / 1.3: residents get an "SMS fallback" when they're
 * offline / not logged in — for new announcements, and for court
 * reservation approve/reject (MODULE_SPEC.md 1.1.4).
 *
 * NOT a real SMS integration. For the capstone demo, send_sms_notification()
 * just records one row in `sms_log` per message it WOULD have sent, so
 * the notification hooks are wired for real and testable end to end
 * (post an announcement -> rows appear; approve a reservation -> a row
 * appears). A production SMS provider (Semaphore and Twilio are the
 * usual picks for PH numbers) would be dropped in INSIDE this one
 * function — every call site stays exactly as it is.
 *
 * NOT auto-loaded by includes/init.php — require_once this only on the
 * controllers that actually send notifications.
 * =====================================================================
 */

require_once __DIR__ . '/../config/db.php';

/**
 * "Send" one SMS: for now, log what would have gone out.
 *
 * Never throws — a notification failure must not break the action that
 * triggered it (approving a reservation, posting an announcement). On a
 * DB error it writes to the PHP error log and returns false.
 *
 * @param string|null $contact_no recipient's mobile number (may be null/
 *                    blank — a resident without one on file; we still log
 *                    the attempt so staff can see who was missed)
 * @param string      $message    the SMS body
 * @return bool  true if the row was written
 */
function send_sms_notification(?string $contact_no, string $message): bool
{
    global $pdo;

    $contact_no = $contact_no !== null ? trim($contact_no) : '';
    $message = trim($message);
    if ($message === '') {
        return false;
    }

    try {
        // --- swap point for a real provider ---------------------------
        // A live integration would call the gateway API here and only
        // log the outcome. e.g.:
        //   $ok = Semaphore::send($contact_no, $message);
        // -------------------------------------------------------------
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
 * A real provider would batch these / respect rate limits; the stub
 * just loops.
 *
 * @param PDO $pdo
 * @param string $message
 * @return int
 */
function send_sms_broadcast_to_residents(PDO $pdo, string $message): int
{
    $rows = $pdo->query(
        "SELECT contact_no FROM resident_records
         WHERE archive IS NULL
           AND verification_status = 'Verified'
           AND contact_no IS NOT NULL AND contact_no <> ''"
    )->fetchAll(PDO::FETCH_COLUMN);

    $sent = 0;
    foreach ($rows as $contact_no) {
        if (send_sms_notification($contact_no, $message)) {
            $sent++;
        }
    }
    return $sent;
}
