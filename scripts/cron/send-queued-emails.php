<?php
/**
 * =====================================================================
 * QUEUED EMAIL SENDER (CRON ENTRY POINT)  scripts/cron/send-queued-emails.php
 * =====================================================================
 * Sends the emails waiting in `email_log` (today: Electronic Payment
 * Acknowledgements queued by the PayMongo webhook  see
 * includes/payment-acknowledgement.php). Primary trigger; staff and
 * resident page loads are the fallback. Run it often, e.g. a cPanel
 * Cron Job every 5 minutes:
 *
 *     php /home/USERNAME/public_html/scripts/cron/send-queued-emails.php
 *
 * A cheap no-op when nothing is queued. Safe alongside the page-load
 * triggers: each email is claimed before sending, so none goes twice.
 *
 * USAGE
 *   php scripts/cron/send-queued-emails.php                    send what's due
 *   php scripts/cron/send-queued-emails.php --test you@example.com
 *        send one test email to check the MAIL_* settings in .env
 *        (nothing is written to email_log)
 *
 * Exit codes: 0 = OK / nothing due; 1 = a send failed.
 * =====================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

require_once __DIR__ . '/../../includes/constants.php';
require_once __DIR__ . '/../../config/db.php';                    // $pdo, $env
require_once __DIR__ . '/../../includes/payment-acknowledgement.php';
require_once __DIR__ . '/../../includes/mail-helper.php';

$test_index = array_search('--test', $argv, true);
if ($test_index !== false) {
    $to = $argv[$test_index + 1] ?? '';
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Usage: php scripts/cron/send-queued-emails.php --test you@example.com\n");
        exit(1);
    }

    $cfg = mail_config();
    echo mail_is_configured()
        ? "Sending a test email through {$cfg['host']}:{$cfg['port']} ({$cfg['encryption']}) as {$cfg['from']}...\n"
        : "MAIL_HOST is blank: log-only mode, the email will be saved to uploads/mail-preview/.\n";

    $result = mail_send(
        $to,
        'Test email from the ' . BARANGAY_NAME . ' system',
        mail_layout('Test email', 'Email sending works.',
            '<p style="margin:0;">This is a test email from the ' . BARANGAY_NAME . ' Census Record Management System. '
            . 'If you can read this, email sending works.</p>'),
        mail_text_layout('Test email', 'This is a test email from the ' . BARANGAY_NAME . ' Census Record Management System. '
            . 'If you can read this, email sending works.')
    );
    if (!$result['ok']) {
        fwrite(STDERR, 'FAILED: ' . $result['error'] . "\n");
        exit(1);
    }
    echo $result['logged'] ? "Saved a preview copy (not sent).\n" : "Sent. Check the inbox (and the spam folder) of {$to}.\n";
    exit(0);
}

$counts = email_process_queue($pdo, 50);

if (!$counts) {
    echo "Nothing to send.\n";
    exit(0);
}
foreach ($counts as $status => $n) {
    printf("  %4d  %s\n", $n, $status);
}
exit(isset($counts[EMAIL_STATUS_FAILED]) ? 1 : 0);
