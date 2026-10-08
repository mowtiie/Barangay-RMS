<?php
const BACKUP_MAX_UPLOAD_SIZE = 20 * 1024 * 1024;

const BACKUP_ENC_MAGIC = 'BRE1';
const BACKUP_ENC_MODE_APP_KEY = "\x01";
const BACKUP_ENC_MODE_PASSPHRASE = "\x02";
const BACKUP_ENC_SALT_LEN = 16;
const BACKUP_ENC_IV_LEN = 12;
const BACKUP_ENC_TAG_LEN = 16;
const BACKUP_ENC_KEY_LEN = 32;
const BACKUP_ENC_PBKDF2_ITERATIONS = 100000;

function backup_encryption_key(): ?string
{
    $key = backup_env('BACKUP_ENCRYPTION_KEY', '');
    return $key === '' ? null : $key;
}

function backup_derive_key(string $passphrase, string $salt): string
{
    return hash_pbkdf2('sha256', $passphrase, $salt, BACKUP_ENC_PBKDF2_ITERATIONS, BACKUP_ENC_KEY_LEN, true);
}

function backup_encrypt_file(string $plain_path, string $enc_path, string $mode, string $passphrase): array
{
    $plaintext = @file_get_contents($plain_path);
    if ($plaintext === false) {
        return ['ok' => false, 'error' => 'Could not read the backup before encrypting it.'];
    }

    $salt = random_bytes(BACKUP_ENC_SALT_LEN);
    $iv = random_bytes(BACKUP_ENC_IV_LEN);
    $key = backup_derive_key($passphrase, $salt);

    $tag = '';
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', BACKUP_ENC_TAG_LEN);
    if ($ciphertext === false) {
        return ['ok' => false, 'error' => 'Encryption failed.'];
    }

    $written = @file_put_contents($enc_path, BACKUP_ENC_MAGIC . $mode . $salt . $iv . $tag . $ciphertext);
    if ($written === false) {
        return ['ok' => false, 'error' => 'Could not write the encrypted backup file.'];
    }

    return ['ok' => true, 'error' => null];
}

function backup_decrypt_file(string $enc_path, string $passphrase): array
{
    $raw = @file_get_contents($enc_path);
    if ($raw === false) {
        return ['ok' => false, 'plaintext' => null, 'mode' => null, 'error' => 'Could not read the backup file.'];
    }

    $magic_len = strlen(BACKUP_ENC_MAGIC);
    $header_len = $magic_len + 1 + BACKUP_ENC_SALT_LEN + BACKUP_ENC_IV_LEN + BACKUP_ENC_TAG_LEN;
    if (strlen($raw) <= $header_len || substr($raw, 0, $magic_len) !== BACKUP_ENC_MAGIC) {
        return ['ok' => false, 'plaintext' => null, 'mode' => null, 'error' => "This doesn't look like one of this app's encrypted backup files."];
    }

    $offset = $magic_len;
    $mode = substr($raw, $offset, 1);
    $offset += 1;
    $salt = substr($raw, $offset, BACKUP_ENC_SALT_LEN);
    $offset += BACKUP_ENC_SALT_LEN;
    $iv = substr($raw, $offset, BACKUP_ENC_IV_LEN);
    $offset += BACKUP_ENC_IV_LEN;
    $tag = substr($raw, $offset, BACKUP_ENC_TAG_LEN);
    $offset += BACKUP_ENC_TAG_LEN;
    $ciphertext = substr($raw, $offset);

    $key = backup_derive_key($passphrase, $salt);
    $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

    if ($plaintext === false) {
        return ['ok' => false, 'plaintext' => null, 'mode' => $mode, 'error' => 'Incorrect passphrase, or the backup file is corrupted/tampered.'];
    }

    return ['ok' => true, 'plaintext' => $plaintext, 'mode' => $mode, 'error' => null];
}

function backup_looks_like_encrypted(string $path): bool
{
    $head = @file_get_contents($path, false, null, 0, strlen(BACKUP_ENC_MAGIC));
    return $head === BACKUP_ENC_MAGIC;
}

function backup_peek_encryption_mode(string $path): ?string
{
    $magic_len = strlen(BACKUP_ENC_MAGIC);
    $head = @file_get_contents($path, false, null, 0, $magic_len + 1);
    if ($head === false || strlen($head) < $magic_len + 1 || substr($head, 0, $magic_len) !== BACKUP_ENC_MAGIC) {
        return null;
    }
    return substr($head, $magic_len, 1);
}

function backup_encryption_mode_label(?string $mode): string
{
    return match ($mode) {
        BACKUP_ENC_MODE_APP_KEY => 'App key',
        BACKUP_ENC_MODE_PASSPHRASE => 'Custom passphrase',
        default => 'Not encrypted (legacy)',
    };
}

function backup_env(string $key, string $default = ''): string
{
    global $env;
    $val = $env[$key] ?? null;
    return ($val === null || trim((string) $val) === '') ? $default : trim((string) $val);
}

function backup_shell_exec_available(): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    if (!function_exists('shell_exec')) {
        return $available = false;
    }

    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (in_array('shell_exec', $disabled, true)) {
        return $available = false;
    }

    $probe = @shell_exec('echo backup_probe_ok');
    return $available = (is_string($probe) && str_contains($probe, 'backup_probe_ok'));
}

function backup_binary_runs(string $bin): bool
{
    static $cache = [];
    if (isset($cache[$bin])) {
        return $cache[$bin];
    }
    if (!backup_shell_exec_available()) {
        return $cache[$bin] = false;
    }
    $out = @shell_exec(escapeshellarg($bin) . ' --version 2>&1');
    return $cache[$bin] = (is_string($out) && stripos($out, 'Ver') !== false);
}

function backup_method(): string
{
    static $method = null;
    if ($method !== null) {
        return $method;
    }

    $forced = backup_env('BACKUP_FORCE_METHOD', '');
    if (in_array($forced, ['mysqldump', 'PHP-native'], true)) {
        return $method = $forced;
    }

    if (!backup_shell_exec_available()) {
        return $method = 'PHP-native';
    }
    if (!backup_binary_runs(backup_env('MYSQLDUMP_PATH', 'mysqldump'))) {
        return $method = 'PHP-native';
    }
    if (!backup_binary_runs(backup_env('MYSQL_CLI_PATH', 'mysql'))) {
        return $method = 'PHP-native';
    }
    return $method = 'mysqldump';
}

function backup_method_label(): string
{
    return backup_method() === 'mysqldump' ? 'mysqldump' : 'PHP-native backup';
}

function backup_db_config(): array
{
    global $env;
    return [
        'host' => $env['DB_HOST'] ?? 'localhost',
        'name' => $env['DB_NAME'] ?? '',
        'user' => $env['DB_USER'] ?? '',
        'pass' => $env['DB_PASS'] ?? '',
        'mysqldump_path' => backup_env('MYSQLDUMP_PATH', 'mysqldump'),
        'mysql_path'     => backup_env('MYSQL_CLI_PATH', 'mysql'),
    ];
}

function backup_storage_dir(): string
{
    $dir = dirname(__DIR__) . '/uploads/backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

function backup_new_filename(string $prefix = 'backup'): string
{
    return $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.enc';
}

function backup_cnf_quote(string $value): string
{
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
}

function backup_write_options_file(array $db): string
{
    $path = tempnam(sys_get_temp_dir(), 'brms_cnf_');
    $contents = "[client]\n"
        . 'host=' . backup_cnf_quote($db['host']) . "\n"
        . 'user=' . backup_cnf_quote($db['user']) . "\n"
        . 'password=' . backup_cnf_quote($db['pass']) . "\n";
    file_put_contents($path, $contents);
    @chmod($path, 0600);
    return $path;
}

function backup_run(PDO $pdo, string $mode, string $passphrase, string $prefix = 'backup'): array
{
    $method = backup_method();
    $tmp_path = tempnam(sys_get_temp_dir(), 'brms_bak_');

    $result = $method === 'mysqldump'
        ? backup_run_mysqldump(backup_db_config(), $tmp_path)
        : backup_run_php_native($pdo, backup_db_config()['name'], $tmp_path);

    if (!$result['ok']) {
        @unlink($tmp_path);
        return ['ok' => false, 'file_name' => null, 'method' => $method, 'error' => $result['error']];
    }

    $file_name = backup_new_filename($prefix);
    $full_path = backup_storage_dir() . '/' . $file_name;
    $enc = backup_encrypt_file($tmp_path, $full_path, $mode, $passphrase);
    @unlink($tmp_path);

    if (!$enc['ok']) {
        return ['ok' => false, 'file_name' => null, 'method' => $method, 'error' => $enc['error']];
    }

    return ['ok' => true, 'file_name' => $file_name, 'method' => $method, 'error' => null];
}

function backup_run_mysqldump(array $db, string $out_path): array
{
    $opt_file = backup_write_options_file($db);

    $cmd = escapeshellarg($db['mysqldump_path'])
        . ' --defaults-extra-file=' . escapeshellarg($opt_file)
        . ' --single-transaction --add-drop-table --skip-comments'
        . ' --skip-triggers --skip-routines --skip-events --no-tablespaces'
        . ' --result-file=' . escapeshellarg($out_path)
        . ' ' . escapeshellarg($db['name']);

    $output = shell_exec($cmd . ' 2>&1');
    @unlink($opt_file);

    clearstatcache(true, $out_path);
    $ok = is_file($out_path) && filesize($out_path) > 0;

    return [
        'ok'    => $ok,
        'error' => $ok ? null : ('mysqldump did not produce a backup file. ' . trim((string) $output)),
    ];
}

function backup_run_php_native(PDO $pdo, string $db_name, string $out_path): array
{
    $fh = @fopen($out_path, 'w');
    if ($fh === false) {
        return ['ok' => false, 'error' => 'Could not open ' . $out_path . ' for writing.'];
    }

    fwrite($fh, "-- Barangay RMS PHP-native backup\n");
    fwrite($fh, '-- Generated: ' . date('Y-m-d H:i:s') . "\n");
    fwrite($fh, "-- Database: {$db_name}\n");
    fwrite($fh, "-- Method: PHP-native (shell_exec unavailable or mysqldump binary not found)\n\n");
    fwrite($fh, "SET NAMES utf8mb4;\n");
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $ident = backup_quote_ident($table);

        $create = $pdo->query('SHOW CREATE TABLE ' . $ident)->fetch();
        $create_sql = $create['Create Table'] ?? null;
        if ($create_sql === null) {
            continue;
        }

        fwrite($fh, "-- Table structure for `{$table}`\n");
        fwrite($fh, "DROP TABLE IF EXISTS {$ident};\n");
        fwrite($fh, $create_sql . ";\n\n");

        fwrite($fh, "-- Data for `{$table}`\n");
        $stmt = $pdo->query('SELECT * FROM ' . $ident);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cols = implode(', ', array_map('backup_quote_ident', array_keys($row)));
            $vals = implode(', ', array_map(
                fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v),
                array_values($row)
            ));
            fwrite($fh, "INSERT INTO {$ident} ({$cols}) VALUES ({$vals});\n");
        }
        fwrite($fh, "\n");
    }

    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);

    clearstatcache(true, $out_path);
    $ok = is_file($out_path) && filesize($out_path) > 0;

    return ['ok' => $ok, 'error' => $ok ? null : 'Backup file was not created.'];
}

function backup_quote_ident(string $ident): string
{
    return '`' . str_replace('`', '``', $ident) . '`';
}

function backup_restore(PDO $pdo, string $full_path, string $passphrase): array
{
    $method = backup_method();

    $dec = backup_decrypt_file($full_path, $passphrase);
    if (!$dec['ok']) {
        return ['ok' => false, 'method' => $method, 'statements_run' => null, 'error' => $dec['error']];
    }

    $tmp_path = tempnam(sys_get_temp_dir(), 'brms_restore_');
    file_put_contents($tmp_path, $dec['plaintext']);
    unset($dec);

    $result = $method === 'mysqldump'
        ? backup_restore_mysql_cli(backup_db_config(), $tmp_path)
        : backup_restore_php_native($pdo, $tmp_path);

    @unlink($tmp_path);

    return [
        'ok'             => $result['ok'],
        'method'         => $method,
        'statements_run' => $result['statements_run'] ?? null,
        'error'          => $result['error'],
    ];
}

function backup_restore_mysql_cli(array $db, string $sql_path): array
{
    $opt_file = backup_write_options_file($db);

    $cmd = escapeshellarg($db['mysql_path'])
        . ' --defaults-extra-file=' . escapeshellarg($opt_file)
        . ' ' . escapeshellarg($db['name'])
        . ' < ' . escapeshellarg($sql_path);

    $output = shell_exec($cmd . ' 2>&1');
    @unlink($opt_file);

    $ok = !(is_string($output) && preg_match('/\bERROR\b/i', $output) === 1);

    return [
        'ok'             => $ok,
        'statements_run' => null,
        'error'          => $ok ? null : trim((string) $output),
    ];
}

function backup_restore_php_native(PDO $pdo, string $sql_path): array
{
    $sql = file_get_contents($sql_path);
    if ($sql === false) {
        return ['ok' => false, 'statements_run' => 0, 'error' => 'Could not read the backup file.'];
    }

    $statements = backup_split_sql_statements($sql);
    $ran = 0;

    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($statements as $statement) {
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
            $ran++;
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    } catch (PDOException $e) {

        return [
            'ok'             => false,
            'statements_run' => $ran,
            'error'          => "Restore failed after {$ran} statement(s): " . $e->getMessage(),
        ];
    }

    return ['ok' => true, 'statements_run' => $ran, 'error' => null];
}

function backup_split_sql_statements(string $sql): array
{
    $statements = [];
    $current = '';
    $len = strlen($sql);
    $in_string = false;
    $quote_char = '';

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];

        if ($in_string) {
            $current .= $ch;
            if ($ch === '\\' && $i + 1 < $len) {
                $current .= $sql[++$i];
                continue;
            }
            if ($ch === $quote_char) {
                $in_string = false;
            }
            continue;
        }

        if ($ch === "'" || $ch === '"') {
            $in_string = true;
            $quote_char = $ch;
            $current .= $ch;
            continue;
        }

        if ($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-') {
            while ($i < $len && $sql[$i] !== "\n") {
                $current .= $sql[$i];
                $i++;
            }

            if ($i < $len) {
                $current .= "\n";
            }
            continue;
        }

        if ($ch === ';') {
            $trimmed = trim($current);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $current = '';
            continue;
        }

        $current .= $ch;
    }

    $trimmed = trim($current);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

const BACKUP_AUTO_CHECK_THROTTLE_SECONDS = 600;

function backup_auto_interval_hours(): ?float
{
    $val = backup_env('BACKUP_AUTO_INTERVAL_HOURS', '');
    if ($val === '' || !is_numeric($val) || (float) $val <= 0) {
        return null;
    }
    return (float) $val;
}

function backup_auto_retain_count(): int
{
    $val = backup_env('BACKUP_AUTO_RETAIN', '');
    return (is_numeric($val) && (int) $val > 0) ? (int) $val : 14;
}

function run_scheduled_backup_if_due(PDO $pdo, int $actor_user_id, string $trigger_label): array
{
    $interval_hours = backup_auto_interval_hours();
    if ($interval_hours === null) {
        return ['ran' => false, 'ok' => true, 'reason' => 'Automatic backups are off (BACKUP_AUTO_INTERVAL_HOURS not set).'];
    }

    try {
        $last = $pdo->query('SELECT MAX(date_created) FROM backup_logs')->fetchColumn();
        $due = $last === null || $last === false
            || strtotime((string) $last) <= (time() - (int) round($interval_hours * 3600));

        if (!$due) {
            return ['ran' => false, 'ok' => true, 'reason' => 'Not due yet.'];
        }

        $key = backup_encryption_key();
        if ($key === null) {
            $msg = 'Automatic backup skipped: BACKUP_ENCRYPTION_KEY is not configured.';
            error_log($msg);
            return ['ran' => false, 'ok' => false, 'reason' => $msg];
        }

        $result = backup_run($pdo, BACKUP_ENC_MODE_APP_KEY, $key, 'auto-backup');
        if (!$result['ok']) {
            error_log('Automatic backup failed (method: ' . $result['method'] . '): ' . $result['error']);
            log_activity($actor_user_id, 'Automatic scheduled backup FAILED: ' . $result['error']);
            return ['ran' => true, 'ok' => false, 'reason' => $result['error']];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO backup_logs (file_name, action, method, created_by, date_created) VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$result['file_name'], 'Backup', $result['method'], $actor_user_id]);

        log_activity(
            $actor_user_id,
            "Automatic scheduled backup: {$result['file_name']} (method: {$result['method']}; app key; triggered by {$trigger_label})"
        );

        $pruned = backup_prune_automatic();
        if ($pruned > 0) {
            log_activity($actor_user_id, "Automatic backup retention: removed {$pruned} old automatic backup(s), keeping the most recent " . backup_auto_retain_count() . '.');
        }

        return ['ran' => true, 'ok' => true, 'file_name' => $result['file_name'], 'method' => $result['method']];
    } catch (Throwable $e) {

        error_log('Automatic backup crashed: ' . $e->getMessage());
        return ['ran' => true, 'ok' => false, 'reason' => $e->getMessage()];
    }
}

require_once __DIR__ . '/system-actor.php';

function maybe_run_automatic_backup(PDO $pdo, int $current_user_id): void
{
    if (backup_auto_interval_hours() === null) {
        return;
    }

    $checked_at = $_SESSION['backup_auto_checked_at'] ?? 0;
    if ((time() - $checked_at) < BACKUP_AUTO_CHECK_THROTTLE_SECONDS) {
        return;
    }
    $_SESSION['backup_auto_checked_at'] = time();

    $actor = system_actor_user_id($pdo) ?? $current_user_id;
    run_scheduled_backup_if_due($pdo, $actor, "a staff member's session");
}

function backup_prune_automatic(): int
{
    $retain = backup_auto_retain_count();
    $files = glob(backup_storage_dir() . '/auto-backup-*.sql.enc') ?: [];

    if (count($files) <= $retain) {
        return 0;
    }

    natsort($files);
    $to_delete = array_slice($files, 0, count($files) - $retain);

    $removed = 0;
    foreach ($to_delete as $path) {
        if (@unlink($path)) {
            $removed++;
        }
    }
    return $removed;
}
