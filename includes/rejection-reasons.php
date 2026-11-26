<?php
/**
 * The quick reasons offered when rejecting a self-registration (table rejection_reasons, Settings > Rejection Reasons).
 * resident_records.rejection_reason stores the wording itself, so editing or archiving a reason never changes a past decision.
 */

/** Active reasons in display order. @return string[] */
function rejection_reasons(PDO $pdo): array
{
    return $pdo->query('SELECT label FROM rejection_reasons WHERE archive IS NULL ORDER BY sort_order, label')->fetchAll(PDO::FETCH_COLUMN);
}

/** Emails the resident why the registration was not approved. Never throws. @return bool true if it was actually sent */
function rejection_notify_email(array $resident, string $reason): bool
{
    $email = trim((string) ($resident['email'] ?? ''));
    if ($email === '') {
        return false;
    }
    require_once __DIR__ . '/mail-helper.php';
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $name = trim((string) ($resident['firstname'] ?? ''));
    $title = 'Your registration was not approved';
    $subject = BARANGAY_NAME . ': your registration was not approved';
    $next = 'You can register again with the details corrected, or visit the Barangay Hall and the staff will help you.';

    $html = mail_layout($title, 'Your registration was not approved.',
        '<p style="margin:0 0 4px;">Good day' . ($name !== '' ? ', ' . $e($name) : '') . ',</p>'
        . '<p style="margin:0;">We reviewed your registration for the ' . $e(BARANGAY_NAME) . ' Residents Portal and could not approve it.</p>'
        . mail_callout('<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#1e3a8a;font-weight:600;">Reason</div>'
            . '<div style="font-size:16px;color:#111827;margin-top:6px;line-height:1.5;">' . nl2br($e($reason)) . '</div>')
        . '<p style="margin:0;">' . $e($next) . '</p>'
    );
    $text = mail_text_layout($title, "Good day" . ($name !== '' ? ", {$name}" : '') . ",

We reviewed your registration for the "
        . BARANGAY_NAME . " Residents Portal and could not approve it.

Reason: {$reason}

{$next}");

    $res = mail_send($email, $subject, $html, $text);
    return $res['ok'] && empty($res['logged']);
}
