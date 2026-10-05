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
require_once __DIR__ . '/constants.php';     // BARANGAY_NAME
require_once __DIR__ . '/report-export.php'; // report_org_lines()  the shared letterhead text
require_once __DIR__ . '/lib/phpmailer/Exception.php';
require_once __DIR__ . '/lib/phpmailer/PHPMailer.php';
require_once __DIR__ . '/lib/phpmailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

const MAIL_PREVIEW_DIR = __DIR__ . '/../uploads/mail-preview';
const MAIL_SENDER_NAME = 'Barangay Balibago Lian';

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
        'from_name'  => trim($env['MAIL_FROM_NAME'] ?? '') ?: MAIL_SENDER_NAME,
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

/* ---------------------------------------------------------------------
 * Shared layout. Every system email goes through these two so they all
 * carry the same letterhead, footer and tone. Table-based with inline
 * styles only: most email clients drop <style> blocks and flexbox.
 * ------------------------------------------------------------------- */

/**
 * The full HTML document around an email's content.
 *
 * @param string $title        shown as the heading inside the card
 * @param string $preheader    the one-line preview inbox apps show next to the subject
 * @param string $content_html already-escaped body markup
 */
function mail_layout(string $title, string $preheader, string $content_html): string
{
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $org = report_org_lines();
    $barangay = array_pop($org);

    $contact = array_filter([
        barangay_setting('contact_address'),
        implode(' · ', array_filter([barangay_setting('contact_phone'), barangay_setting('contact_email')])),
    ]);

    $font = "font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";

    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><title>' . $e($title) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#eef1f6;' . $font . '">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $e($preheader) . '</div>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef1f6;">'
        . '<tr><td align="center" style="padding:32px 12px;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;">'

        // Letterhead band
        . '<tr><td style="background:#1e3a8a;border-radius:8px 8px 0 0;padding:22px 28px;text-align:center;color:#ffffff;' . $font . '">'
        . implode('', array_map(fn($l) => '<div style="font-size:11px;letter-spacing:1.2px;text-transform:uppercase;color:#c7d2fe;">' . $e($l) . '</div>', $org))
        . '<div style="font-size:20px;font-weight:700;margin-top:6px;">' . $e($barangay) . '</div>'
        . '</td></tr>'

        // Card
        . '<tr><td style="background:#ffffff;padding:30px 28px 26px;color:#1f2937;font-size:15px;line-height:1.6;' . $font . '">'
        . '<h1 style="margin:0 0 18px;font-size:19px;font-weight:700;color:#111827;">' . $e($title) . '</h1>'
        . $content_html
        . '</td></tr>'

        // Footer
        . '<tr><td style="background:#f8fafc;border-top:1px solid #e5e7eb;border-radius:0 0 8px 8px;padding:18px 28px;text-align:center;color:#6b7280;font-size:12px;line-height:1.6;' . $font . '">'
        . '<div style="font-weight:600;color:#374151;">Office of ' . $e(BARANGAY_NAME) . '</div>'
        . implode('', array_map(fn($l) => '<div>' . $e($l) . '</div>', $contact))
        . '</td></tr>'

        . '<tr><td style="padding:16px 12px 0;text-align:center;color:#9ca3af;font-size:11px;line-height:1.5;' . $font . '">'
        . 'This is an automated message from ' . $e(BARANGAY_NAME) . '. Replies to this email go to the Barangay Hall.'
        . '</td></tr>'

        . '</table></td></tr></table></body></html>';
}

/** Plain-text version of the same frame, for clients that don't render HTML. */
function mail_text_layout(string $title, string $body): string
{
    $org = report_org_lines();
    $barangay = end($org);
    $contact = array_filter([
        barangay_setting('contact_address'),
        barangay_setting('contact_phone'),
        barangay_setting('contact_email'),
    ]);

    return strtoupper($barangay) . "\n" . implode(' / ', array_slice($org, 0, -1)) . "\n"
        . str_repeat('-', 48) . "\n\n"
        . $title . "\n\n"
        . trim($body) . "\n\n"
        . str_repeat('-', 48) . "\n"
        . 'Office of ' . BARANGAY_NAME . "\n"
        . ($contact ? implode("\n", $contact) . "\n" : '')
        . "\nThis is an automated message. Replies to this email go to the Barangay Hall.\n";
}

/** A highlighted box for a key fact (a code, an amount). */
function mail_callout(string $inner_html): string
{
    return '<div style="margin:20px 0;padding:18px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;text-align:center;">'
        . $inner_html . '</div>';
}

/** A muted note at the bottom of the content (security reminders, disclaimers). */
function mail_note(string $inner_html): string
{
    return '<p style="margin:20px 0 0;padding-top:16px;border-top:1px solid #e5e7eb;font-size:13px;color:#6b7280;line-height:1.6;">'
        . $inner_html . '</p>';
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
