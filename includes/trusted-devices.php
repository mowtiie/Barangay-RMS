<?php
/**
 * =====================================================================
 * REMEMBERED DEVICES  includes/trusted-devices.php
 * =====================================================================
 * 2026-10 (docs/plans/OTP_PLAN.md): after a correct login code, the person may
 * tick "Remember this device" and skip the code on that browser for
 * TRUSTED_DEVICE_DAYS. The password is still required every time.
 *
 * The browser keeps a random token in a cookie (Secure on HTTPS,
 * HttpOnly, SameSite=Lax); the database keeps only its SHA-256, so a
 * leaked database can't be turned into working cookies. One cookie per
 * side (staff / resident) holds up to TRUSTED_DEVICE_COOKIE_MAX tokens,
 * so a shared office PC can remember several staff accounts.
 *
 * Signing a device out sets expires_at = NOW() (not a delete); the data
 * retention schedule removes expired rows (includes/data-retention.php).
 *
 * $type is 'staff' (users.id) or 'resident' (resident_records.id)
 * everywhere in this file.
 * =====================================================================
 */

const TRUSTED_DEVICE_DAYS = 30;
const TRUSTED_DEVICE_COOKIE_MAX = 5;

function trusted_device_cookie_name(string $type): string
{
    return $type === 'staff' ? 'brms_td_staff' : 'brms_td_resident';
}

/** The tokens this browser holds for $type (hex strings only). */
function trusted_device_cookie_tokens(string $type): array
{
    $raw = (string) ($_COOKIE[trusted_device_cookie_name($type)] ?? '');
    $tokens = array_filter(explode('.', $raw), fn($t) => preg_match('/^[a-f0-9]{64}$/', $t) === 1);
    return array_slice(array_values($tokens), 0, TRUSTED_DEVICE_COOKIE_MAX);
}

function trusted_device_set_cookie(string $type, array $tokens): void
{
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    setcookie(trusted_device_cookie_name($type), implode('.', $tokens), [
        'expires'  => $tokens ? time() + TRUSTED_DEVICE_DAYS * 86400 : time() - 3600,
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * True when this browser is a remembered device for the account. Also
 * bumps last_used_at. Never throws (a failure just means "ask for a code").
 */
function trusted_device_check(PDO $pdo, string $type, int $account_id): bool
{
    $sql = $type === 'staff'
        ? 'SELECT id FROM trusted_devices WHERE token_hash = ? AND user_id = ? AND expires_at > NOW()'
        : 'SELECT id FROM trusted_devices WHERE token_hash = ? AND resident_id = ? AND expires_at > NOW()';
    try {
        $stmt = $pdo->prepare($sql);
        foreach (trusted_device_cookie_tokens($type) as $token) {
            $stmt->execute([hash('sha256', $token), $account_id]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                $pdo->prepare('UPDATE trusted_devices SET last_used_at = NOW() WHERE id = ?')->execute([$id]);
                return true;
            }
        }
    } catch (PDOException $e) {
        error_log('trusted_device_check: ' . $e->getMessage());
    }
    return false;
}

/** Remember this browser for the account (after a correct login code). */
function trusted_device_remember(PDO $pdo, string $type, int $account_id): void
{
    $token = bin2hex(random_bytes(32));
    try {
        $pdo->prepare(
            'INSERT INTO trusted_devices (user_id, resident_id, token_hash, label, expires_at, date_added)
             VALUES (?, ?, ?, ?, NOW() + INTERVAL ? DAY, NOW())'
        )->execute([
            $type === 'staff' ? $account_id : null,
            $type === 'resident' ? $account_id : null,
            hash('sha256', $token),
            trusted_device_label($_SERVER['HTTP_USER_AGENT'] ?? ''),
            TRUSTED_DEVICE_DAYS,
        ]);
    } catch (PDOException $e) {
        error_log('trusted_device_remember: ' . $e->getMessage());
        return;
    }
    // Newest first; the oldest token falls off once the cookie is full.
    $tokens = array_slice(array_merge([$token], trusted_device_cookie_tokens($type)), 0, TRUSTED_DEVICE_COOKIE_MAX);
    trusted_device_set_cookie($type, $tokens);
}

/** "Chrome on Windows"-style label from a User-Agent string. */
function trusted_device_label(string $ua): string
{
    $browser = match (true) {
        str_contains($ua, 'Edg/')     => 'Edge',
        str_contains($ua, 'OPR/')     => 'Opera',
        str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
        str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/')  => 'Chrome',
        str_contains($ua, 'Safari/')  => 'Safari',
        default                       => 'A browser',
    };
    $os = match (true) {
        str_contains($ua, 'Android')  => 'Android',
        str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
        str_contains($ua, 'Windows')  => 'Windows',
        str_contains($ua, 'Mac OS X') => 'macOS',
        str_contains($ua, 'Linux')    => 'Linux',
        default                       => 'an unknown device',
    };
    return $browser . ' on ' . $os;
}

/** The account's active remembered devices, newest first. */
function trusted_devices_list(PDO $pdo, string $type, int $account_id): array
{
    $stmt = $pdo->prepare($type === 'staff'
        ? 'SELECT id, label, date_added, last_used_at, expires_at FROM trusted_devices WHERE user_id = ? AND expires_at > NOW() ORDER BY id DESC'
        : 'SELECT id, label, date_added, last_used_at, expires_at FROM trusted_devices WHERE resident_id = ? AND expires_at > NOW() ORDER BY id DESC');
    $stmt->execute([$account_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Sign out one remembered device of this account. Returns true if one was. */
function trusted_device_revoke(PDO $pdo, string $type, int $account_id, int $device_id): bool
{
    $stmt = $pdo->prepare($type === 'staff'
        ? 'UPDATE trusted_devices SET expires_at = NOW() WHERE id = ? AND user_id = ? AND expires_at > NOW()'
        : 'UPDATE trusted_devices SET expires_at = NOW() WHERE id = ? AND resident_id = ? AND expires_at > NOW()');
    $stmt->execute([$device_id, $account_id]);
    return $stmt->rowCount() > 0;
}

/** Sign out every remembered device of this account. Returns how many. */
function trusted_devices_revoke_all(PDO $pdo, string $type, int $account_id): int
{
    $stmt = $pdo->prepare($type === 'staff'
        ? 'UPDATE trusted_devices SET expires_at = NOW() WHERE user_id = ? AND expires_at > NOW()'
        : 'UPDATE trusted_devices SET expires_at = NOW() WHERE resident_id = ? AND expires_at > NOW()');
    $stmt->execute([$account_id]);
    return $stmt->rowCount();
}

/**
 * Echoes the "Remembered devices" list with sign-out buttons. Posts to
 * $action_url with action=revoke_device (+ device_id) or
 * action=revoke_all_devices. Used on both profile pages.
 */
function render_trusted_devices_section(PDO $pdo, string $type, int $account_id, string $action_url): void
{
    $devices = trusted_devices_list($pdo, $type, $account_id);
    ?>
    <div class="section" id="remembered-devices">
        <h2>Remembered Devices</h2>
        <p class="text-muted">
            Browsers where you ticked "Remember this device" skip the login code for
            <?= TRUSTED_DEVICE_DAYS ?> days. Your password is still required. Sign out any device you
            don't recognise or no longer use.
        </p>
        <?php if (!$devices): ?>
            <p class="text-muted"><em>No remembered devices.</em></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Device</th><th>Remembered on</th><th>Last used</th><th>Until</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($devices as $d): ?>
                        <tr>
                            <td><?= esc($d['label']) ?></td>
                            <td><?= esc(format_date($d['date_added'], 'M d, Y')) ?></td>
                            <td><?= $d['last_used_at'] ? esc(format_date($d['last_used_at'], 'M d, Y g:i A')) : '—' ?></td>
                            <td><?= esc(format_date($d['expires_at'], 'M d, Y')) ?></td>
                            <td>
                                <form method="post" action="<?= esc($action_url) ?>" style="display:inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="revoke_device">
                                    <input type="hidden" name="device_id" value="<?= (int) $d['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Sign out</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <form method="post" action="<?= esc($action_url) ?>" style="margin-top:var(--spacing-16)">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="revoke_all_devices">
                <button type="submit" class="btn btn-danger" data-confirm="Sign out all remembered devices? They'll need a login code next time.">Sign out all devices</button>
            </form>
        <?php endif; ?>
    </div>
    <?php
}
