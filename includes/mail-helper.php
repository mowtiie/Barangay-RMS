<?php
/**
 * =====================================================================
 * EMAIL SENDING HELPER  includes/mail-helper.php
 * =====================================================================
 * 2026-10, per adviser: the system can send email (today only the
 * Electronic Payment Acknowledgement, includes/payment-acknowledgement.php).
 *
 * Sends over SMTP with PHPMailer, vendored into includes/lib/phpmailer/
 * (three files + LICENSE, LGPL-2.1) the same way includes/lib/qrcode.php
 * is: no Composer, no build step. Works with any SMTP mailbox, so moving
 * between accounts is an .env change, not a code change:
 *   - deployment: a cPanel mailbox on the barangay's domain
 *     (noreply@yourdomain, Namecheap hosting)
 *   - development/demo: the same mailbox from local XAMPP, or a Gmail
 *     account with an app password
 *
 * Same shape as sms-helper.php / paymongo-helper.php: settings from .env,
 * a configured/not-configured switch, and a send function that NEVER
 * throws. Not configured (MAIL_HOST blank) = "log-only" mode: the
 * rendered email is written to uploads/mail-preview/ instead of being
 * sent, so the whole flow is testable with no mailbox at all.
 *
 * Replies: every email sets Reply-To to the barangay's public contact
 * email (Barangay Settings), since the sending mailbox isn't read.
 *
 * NOT auto-loaded by includes/init.php  only the email sender needs it.
 * =====================================================================
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/lib/phpmailer/Exception.php';
require_once __DIR__ . '/lib/phpmailer/PHPMailer.php';
require_once __DIR__ . '/lib/phpmailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

const MAIL_PREVIEW_DIR = __DIR__ . '/../uploads/mail-preview';

/**
 * The MAIL_* settings from .env, read once (parsed independently of
 * config/db.php's $env, same reason as sms_config()).
 *
 * @return array{host: string, port: int, encryption: string, user: string, pass: string, from: string, from_name: string}
 */
function mail_config(): array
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

    $encryption = strtolower(trim($env['MAIL_ENCRYPTION'] ?? ''));
    $port = (int) ($env['MAIL_PORT'] ?? 0);
    if ($encryption === '') {
        $encryption = $port === 587 ? 'tls' : 'ssl';
    }

    $cfg = [
        'host'       => trim($env['MAIL_HOST'] ?? ''),
        'port'       => $port > 0 ? $port : ($encryption === 'tls' ? 587 : 465),
        'encryption' => $encryption,               // 'ssl' (port 465) | 'tls' (STARTTLS, 587)
        'user'       => trim($env['MAIL_USER'] ?? ''),
        'pass'       => (string) ($env['MAIL_PASS'] ?? ''),
        'from'       => trim($env['MAIL_FROM'] ?? '') ?: trim($env['MAIL_USER'] ?? ''),
        'from_name'  => trim($env['MAIL_FROM_NAME'] ?? '') ?: 'Barangay Balibago',
    ];
    return $cfg;
}

/** True when there's an SMTP server and a From address. False = log-only mode. */
function mail_is_configured(): bool
{
    $cfg = mail_config();
    return $cfg['host'] !== '' && $cfg['from'] !== '';
}

/**
 * Send one email. Never throws.
 *
 * @return array{ok: bool, logged: bool, error: ?string}
 *         logged = true when mail isn't configured and the message was
 *         written to uploads/mail-preview/ instead of being sent.
 */
function mail_send(string $to, string $subject, string $html, string $text): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'logged' => false, 'error' => 'Invalid recipient address.'];
    }

    if (!mail_is_configured()) {
        return mail_write_preview($to, $subject, $html);
    }

    $cfg = mail_config();
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->Port       = $cfg['port'];
        $mail->SMTPSecure = $cfg['encryption'] === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->SMTPAuth   = $cfg['user'] !== '';
        $mail->Username   = $cfg['user'];
        $mail->Password   = $cfg['pass'];
        $mail->Timeout    = 15;   // seconds; a slow server must not hang a page for long
        $mail->CharSet    = PHPMailer::CHARSET_UTF8;

        $mail->setFrom($cfg['from'], $cfg['from_name']);
        $reply_to = barangay_setting('contact_email');
        if (filter_var($reply_to, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($reply_to, $cfg['from_name']);
        }
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $text;

        $mail->send();
        return ['ok' => true, 'logged' => false, 'error' => null];
    } catch (MailerException $e) {
        // ErrorInfo is PHPMailer's own message ("SMTP connect() failed",
        // "Could not authenticate", ...)  never contains the password.
        return ['ok' => false, 'logged' => false, 'error' => $mail->ErrorInfo ?: $e->getMessage()];
    }
}

/** Log-only mode: save the rendered email as an .html file. */
function mail_write_preview(string $to, string $subject, string $html): array
{
    if (!is_dir(MAIL_PREVIEW_DIR) && !@mkdir(MAIL_PREVIEW_DIR, 0750, true)) {
        return ['ok' => false, 'logged' => false, 'error' => 'Mail is not configured and the preview folder could not be created.'];
    }

    $file = MAIL_PREVIEW_DIR . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.html';
    $header = '<!-- To: ' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8')
        . ' | Subject: ' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . " -->\n";

    if (@file_put_contents($file, $header . $html) === false) {
        return ['ok' => false, 'logged' => false, 'error' => 'Mail is not configured and the preview file could not be written.'];
    }
    return ['ok' => true, 'logged' => true, 'error' => null];
}
