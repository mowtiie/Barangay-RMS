<?php
/**
 * =====================================================================
 * ANNOUNCEMENT ALERTS  includes/announcement-notify.php
 * =====================================================================
 * 2026-10: posting an announcement always shows it on the portal (the bell,
 * the announcements page). Staff may ALSO alert residents by email and/or
 * SMS, chosen per announcement on the form; a resident only receives a
 * channel they have turned on in My Profile:
 *
 *   email -> resident_records.notify_announcements_email (default off)
 *   SMS   -> resident_records.notify_announcements       (default off)
 *
 * Email goes through the same outbox as the payment acknowledgements
 * (email_log, email_type 'announcement', one row per resident): the post
 * only QUEUES rows, and the sender (scripts/cron/send-queued-emails.php from
 * cron, plus page loads as a fallback; see includes/payment-
 * acknowledgement.php's email_send_row()) does the slow SMTP work, so
 * posting never waits on the mail server and a large barangay is paced
 * by the sender's batch size instead of one request.
 * SMS stays in includes/sms-helper.php (send_sms_broadcast_to_residents()).
 * Not in the approved data dictionary (the two columns are added by
 * scripts/migrations/migrate-announcement-channels.php)  confirm with the adviser.
 * =====================================================================
 */

require_once __DIR__ . '/sms-helper.php';

/** Verified, active residents with an address on file who opted in to announcement emails. */
const ANNOUNCEMENT_EMAIL_WHERE = "archive IS NULL
    AND verification_status = 'Verified'
    AND residency_status = 'Active'
    AND email IS NOT NULL AND email <> ''
    AND notify_announcements_email = 1";

/** Same audience rule as the SMS broadcast, plus the active-residency filter. */
const ANNOUNCEMENT_SMS_WHERE = "archive IS NULL
    AND verification_status = 'Verified'
    AND residency_status = 'Active'
    AND contact_no IS NOT NULL AND contact_no <> ''
    AND notify_announcements = 1";

/**
 * How many residents each channel would reach right now, for the form.
 *
 * @return array{email: int, sms: int}
 */
function announcement_channel_counts(PDO $pdo): array
{
    return [
        'email' => (int) $pdo->query('SELECT COUNT(*) FROM resident_records WHERE ' . ANNOUNCEMENT_EMAIL_WHERE)->fetchColumn(),
        'sms'   => (int) $pdo->query('SELECT COUNT(*) FROM resident_records WHERE ' . ANNOUNCEMENT_SMS_WHERE)->fetchColumn(),
    ];
}

/**
 * Queue one email_log row per opted-in resident for this announcement.
 * Sends nothing. A row that already exists (a double submit) is skipped
 * by the dedupe key.
 *
 * @return int rows queued
 */
function announcement_queue_emails(PDO $pdo, int $announcement_id, ?int $staff_id): int
{
    $subject = announcement_email_subject_for($pdo, $announcement_id);
    if ($subject === null) {
        return 0;
    }

    $residents = $pdo->query('SELECT id, email FROM resident_records WHERE ' . ANNOUNCEMENT_EMAIL_WHERE)->fetchAll();
    $insert = $pdo->prepare(
        "INSERT IGNORE INTO email_log
            (email_type, announcement_id, recipient, subject, status, dedupe_key, requested_by, date_added, date_modified)
         VALUES ('announcement', ?, ?, ?, 'Pending', ?, ?, NOW(), NOW())"
    );

    $queued = 0;
    foreach ($residents as $r) {
        $insert->execute([
            $announcement_id,
            $r['email'],
            $subject,
            'announcement:' . $announcement_id . ':' . (int) $r['id'],
            $staff_id,
        ]);
        $queued += $insert->rowCount();
    }
    return $queued;
}

function announcement_email_subject_for(PDO $pdo, int $announcement_id): ?string
{
    $stmt = $pdo->prepare('SELECT announcement_title FROM announcements WHERE id = ?');
    $stmt->execute([$announcement_id]);
    $title = $stmt->fetchColumn();
    return $title === false ? null : BARANGAY_NAME . ' announcement: ' . $title;
}

/** Link to the announcement on the portal, or '' when APP_BASE_URL isn't set. */
function announcement_portal_url(int $announcement_id): string
{
    $base = defined('APP_BASE_URL') ? APP_BASE_URL : rtrim((string) ($GLOBALS['env']['APP_BASE_URL'] ?? ''), '/');
    return $base === '' ? '' : $base . '/modules/resident/announcements-view.php?id=' . $announcement_id;
}

/** Subject, HTML and plain-text body for one announcement email, or null if it is gone. */
function announcement_email_build(PDO $pdo, int $announcement_id): ?array
{
    require_once __DIR__ . '/mail-helper.php';

    $stmt = $pdo->prepare('SELECT announcement_title, announcement_desc FROM announcements WHERE id = ? AND archive IS NULL');
    $stmt->execute([$announcement_id]);
    $a = $stmt->fetch();
    if (!$a) {
        return null;
    }

    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $url = announcement_portal_url($announcement_id);

    // announcement_desc is already whitelisted HTML (sanitize_announcement_html() on save).
    $plain = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], "\n", (string) $a['announcement_desc'])), ENT_QUOTES, 'UTF-8'));
    $preheader = mb_strimwidth(preg_replace('/\s+/', ' ', $plain), 0, 110, '…');

    $button = $url !== ''
        ? '<div style="text-align:center;margin:24px 0 4px;">'
            . '<a href="' . $e($url) . '" style="display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 22px;border-radius:6px;">'
            . 'View on the portal</a></div>'
        : '';

    $html = mail_layout(
        (string) $a['announcement_title'],
        $preheader,
        '<div style="font-size:15px;line-height:1.6;">' . $a['announcement_desc'] . '</div>'
        . $button
        . mail_note('You are getting this because you turned on announcement emails. You can turn them off any time in My Profile → Notification Preferences.')
    );
    $text = mail_text_layout(
        (string) $a['announcement_title'],
        $plain . ($url !== '' ? "\n\nView on the portal: " . $url : '')
        . "\n\nYou can turn announcement emails off in My Profile > Notification Preferences."
    );

    return [BARANGAY_NAME . ' announcement: ' . $a['announcement_title'], $html, $text];
}
