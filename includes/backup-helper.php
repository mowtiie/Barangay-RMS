<?php
/**
 * Backup and restore (module 2.8.3) with two backends chosen by backup_method(): 'mysqldump' (the
 * client binaries) when they work, otherwise 'PHP-native' (pure PDO). Shared hosting often disables
 * shell_exec(), so the module must not depend on it.
 * - backup_method() is the one place that decides; the UI badge, backup_logs.method and the dispatch
 *   all call it.
 * - Detection is real: shell_exec() can exist but be neutered (backup_shell_exec_available()), and the
 *   binaries can be off PATH, as on a bare XAMPP install unless MYSQLDUMP_PATH / MYSQL_CLI_PATH are set
 *   in .env (backup_binary_runs()).
 * - The PHP-native restore splits statements with a small quote/comment-aware parser, not a full SQL
 *   lexer. That is enough because this schema has no routines, triggers or views.
 * Not auto-loaded: require_once it where needed (the backup pages, role-guard.php's login-piggyback
 * trigger, scripts/cron/run-scheduled-backup.php).
 */

const BACKUP_MAX_UPLOAD_SIZE = 20 * 1024 * 1024; // 20MB, a census DB dump is small; raise if you outgrow it.

// =====================================================================
// ENCRYPTION (Phase: encrypted backups)
// =====================================================================
// Every backup this app writes is encrypted with AES-256-GCM under a key
// derived (PBKDF2-HMAC-SHA256) from a passphrase. There are TWO sources
// for that passphrase, chosen per-backup by the Admin on the Backup
// form, the file itself records which one was used (BACKUP_ENC_MODE_*
// below, right after the magic header) so Restore knows what to ask for:
//
//   APP_KEY     .env's BACKUP_ENCRYPTION_KEY (see .env.example). Zero
//                extra steps at backup/restore time, Restore resolves
//                it automatically. Protects a backup FILE on its own
//                (stolen copy, misconfigured access), but NOT against
//                someone who fully compromises this server, since the
//                key sits right next to what it protects (same trade-
//                off as DB_PASS already living in the same .env). Also
//                what the automatic pre-restore safety backup always
//                uses, so Restore never has to prompt for a third
//                passphrase on top of the restore-file's own.
//   PASSPHRASE: the Admin types one in at backup time; NEVER stored
//                anywhere (not the database, not a file, not a session
//                past the one request that used it). Safe even against
//                a full server compromise, but with NO recovery path if
//                it's lost, the Admin is the only place it's ever held.
//
// Uses openssl_encrypt()/hash_pbkdf2() (both PHP core, no extension
// dependency), this host has openssl but not sodium (checked: `php -m
// | grep sodium` returns nothing), so sodium_crypto_* was not an option.
const BACKUP_ENC_MAGIC = 'BRE1';             // 4-byte header identifying this file format/version
const BACKUP_ENC_MODE_APP_KEY = "\x01";      // 1-byte mode flag: encrypted under BACKUP_ENCRYPTION_KEY
const BACKUP_ENC_MODE_PASSPHRASE = "\x02";   // 1-byte mode flag: encrypted under an Admin-typed passphrase
const BACKUP_ENC_SALT_LEN = 16;              // bytes, PBKDF2 salt
const BACKUP_ENC_IV_LEN = 12;                // bytes, the recommended GCM nonce length
const BACKUP_ENC_TAG_LEN = 16;               // bytes, GCM authentication tag
const BACKUP_ENC_KEY_LEN = 32;               // bytes = 256 bits, for aes-256-gcm
const BACKUP_ENC_PBKDF2_ITERATIONS = 100000;

/**
 * The app-wide backup key from .env's BACKUP_ENCRYPTION_KEY, or null if
 * it isn't configured. Generate one with e.g.
 * `php -r "echo bin2hex(random_bytes(32));"` and paste it into .env
 * see .env.example's Backup & Restore section for the full explanation.
 */
function backup_encryption_key(): ?string
{
    $key = backup_env('BACKUP_ENCRYPTION_KEY', '');
    return $key === '' ? null : $key;
}

/**
 * Derive a 256-bit AES key from a passphrase (either an Admin-typed one,
 * or the app-wide key resolved above, this function doesn't care which)
 * + a per-backup random salt. Same passphrase + same salt always
 * reproduces the same key (needed for decrypt), but a brute-force
 * attempt against the passphrase has to redo all 100,000 PBKDF2 rounds
 * per guess.
 */
function backup_derive_key(string $passphrase, string $salt): string
{
    return hash_pbkdf2('sha256', $passphrase, $salt, BACKUP_ENC_PBKDF2_ITERATIONS, BACKUP_ENC_KEY_LEN, true);
}

/**
 * Encrypt $plain_path's contents under a key derived from $passphrase,
 * writing MAGIC . mode . salt . iv . tag . ciphertext to $enc_path.
 * $mode is one of the BACKUP_ENC_MODE_* constants above, recorded so a
 * later restore knows whether to expect .env's key or a typed
 * passphrase without having to guess or ask twice. Does NOT touch
 * $plain_path itself, the caller unlinks the plaintext scratch file
 * once this returns (success or failure), so a plaintext dump never
 * lingers on disk any longer than the encryption step takes.
 */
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

/**
 * Reverse of backup_encrypt_file(). A wrong passphrase and a
 * corrupted/tampered file both come back as ok=false with the same
 * message, GCM's auth tag makes openssl_decrypt() fail outright on
 * either rather than handing back silently-wrong plaintext, so there's
 * no way to tell the two apart from here (which is the point: it never
 * leaks whether a guessed passphrase was "close"). Includes 'mode' in
 * every return so a caller that already has the plaintext can also see
 * which key source produced it, without a second peek.
 */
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

/**
 * Cheap precheck that an uploaded file is one of this app's own
 * encrypted backups (correct magic header) before spending a PBKDF2
 * derivation + decrypt attempt on it. Not a security boundary (same
 * caveat as the old backup_looks_like_sql() this replaces), just a
 * fast, friendly rejection of an obviously-wrong file.
 */
function backup_looks_like_encrypted(string $path): bool
{
    $head = @file_get_contents($path, false, null, 0, strlen(BACKUP_ENC_MAGIC));
    return $head === BACKUP_ENC_MAGIC;
}

/**
 * Peek JUST the mode byte (APP_KEY vs PASSPHRASE), no passphrase needed,
 * no decrypt attempted. Used two places: the history table's "Key"
 * column (so an Admin can tell at a glance which backups need a typed
 * passphrase to restore), and handle_restore() deciding, before it has
 * even asked for one, whether a passphrase field is required at all for
 * the specific file that was uploaded.
 */
function backup_peek_encryption_mode(string $path): ?string
{
    $magic_len = strlen(BACKUP_ENC_MAGIC);
    $head = @file_get_contents($path, false, null, 0, $magic_len + 1);
    if ($head === false || strlen($head) < $magic_len + 1 || substr($head, 0, $magic_len) !== BACKUP_ENC_MAGIC) {
        return null;
    }
    return substr($head, $magic_len, 1);
}

/** Human-facing label for the history table's "Key" column. */
function backup_encryption_mode_label(?string $mode): string
{
    return match ($mode) {
        BACKUP_ENC_MODE_APP_KEY => 'App key',
        BACKUP_ENC_MODE_PASSPHRASE => 'Custom passphrase',
        default => 'Not encrypted (legacy)',
    };
}

/**
 * Read one .env key via the same $env array config/db.php already
 * parsed (available as a plain script-scope variable in any page that
 * required init.php -> config/db.php first; `global` makes it visible
 * inside this function, same as log_activity() does for $pdo).
 */
function backup_env(string $key, string $default = ''): string
{
    global $env;
    $val = $env[$key] ?? null;
    return ($val === null || trim((string) $val) === '') ? $default : trim((string) $val);
}

/**
 * Real availability check for shell_exec(), NOT just function_exists().
 *   1. function_exists('shell_exec')                          the
 *      function was compiled in at all.
 *   2. not listed in php.ini's disable_functions                the
 *      most common way hosts turn it off while leaving it "existing".
 *   3. an actual probe call returns what we asked for            
 *      catches the rarer case of a jailed/sandboxed shell that lets
 *      the call through but silently returns nothing (open_basedir-
 *      style restrictions, some managed hosts).
 */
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

/**
 * Does running "$bin --version" actually produce sane output? Confirms
 * the configured mysqldump/mysql binary is real and reachable, not just
 * that shell_exec() itself works, a bare XAMPP install on Windows
 * doesn't put mysql\bin on PATH, so the bare command name alone would
 * otherwise fail silently and this module would think it's using
 * mysqldump while every backup actually comes back empty.
 */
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

/**
 * Which backend is active RIGHT NOW. Cached per-request. This is the
 * single source of truth, everything else (UI badge, backup_logs.method,
 * which functions backup_run()/backup_restore() call) reads THIS, never
 * re-derives its own answer.
 *
 * .env's BACKUP_FORCE_METHOD ('mysqldump' | 'PHP-native') overrides
 * auto-detection when set to exactly one of those two values, useful
 * to force PHP-native on a host where mysqldump technically works but
 * you'd rather not depend on it, and it's how this phase's fallback
 * path gets tested locally (see the Phase 12B test notes) without
 * needing an actually-broken shell_exec() to test against. Leave unset
 * for normal auto-detection.
 */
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

/** Human-facing label for the UI badge. */
function backup_method_label(): string
{
    return backup_method() === 'mysqldump' ? 'mysqldump' : 'PHP-native backup';
}

/**
 * DB connection details pulled from the same .env config/db.php already
 * parsed, PDO doesn't expose host/user/password back out once
 * connected, so this is the only way to hand mysqldump/mysql the same
 * credentials $pdo is using.
 */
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

/**
 * Full filesystem path to /uploads/backups/, creating it on first use
 * (same on-demand mkdir() pattern as handle_image_upload() in
 * includes/helpers.php). Protected by its own .htaccess (deny ALL
 * direct access, same treatment as uploads/id-verification/, a
 * database dump is far more sensitive than a single resident's ID scan)
 *  the only legitimate read path is backup-download.php, after its own
 * Admin role check.
 */
function backup_storage_dir(): string
{
    $dir = dirname(__DIR__) . '/uploads/backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

const BACKUP_TEMP_PREFIX = 'brms_';

/**
 * A scratch file for a plaintext dump or the DB-password options file. Kept in backup_storage_dir() (web access denied,
 * owned by the app) rather than the shared system temp folder, where other accounts on a shared host may read it.
 * Downloads only serve *.sql.enc, so these names are never downloadable. Callers unlink it in a finally block;
 * backup_sweep_temp() removes any left behind by a crash.
 */
function backup_private_tempfile(string $kind): string
{
    $path = tempnam(backup_storage_dir(), BACKUP_TEMP_PREFIX . $kind . '_');
    if ($path === false) {
        throw new RuntimeException('Could not create a temporary file in the backup folder.');
    }
    @chmod($path, 0600);
    return $path;
}

/** Deletes scratch files older than an hour (a crashed backup or restore). */
function backup_sweep_temp(): void
{
    foreach (glob(backup_storage_dir() . '/' . BACKUP_TEMP_PREFIX . '*') ?: [] as $f) {
        if (is_file($f) && filemtime($f) < time() - 3600) {
            @unlink($f);
        }
    }
}

/** A fresh backup filename, timestamped so history sorts naturally. Every
 * file this app writes to backup_storage_dir() is now an encrypted
 * backup (see the ENCRYPTION section above), hence the .sql.enc extension. */
function backup_new_filename(string $prefix = 'backup'): string
{
    return $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.enc';
}

/**
 * Escape a value for a my.cnf-style [client] options file (used to hand
 * mysqldump/mysql the DB password WITHOUT it appearing on the command
 * line / in `ps` output, command-line args are visible to every other
 * process on a shared host for as long as the command runs, which a
 * plain --password=xxx would expose). Wraps in double quotes and
 * escapes backslash/quote, which is what MySQL's option-file parser
 * expects for a quoted value, mirrors the exact class of bug already
 * fixed in .env.example (an unescaped special character breaking a
 * simple config-file parser), just for my.cnf syntax instead of INI.
 */
function backup_cnf_quote(string $value): string
{
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
}

/**
 * Write a throwaway [client] options file for mysqldump/mysql to read
 * their connection details from. Caller MUST unlink() the returned path
 * right after its one shell_exec() call.
 */
function backup_write_options_file(array $db): string
{
    $path = backup_private_tempfile('cnf');
    $contents = "[client]\n"
        . 'host=' . backup_cnf_quote($db['host']) . "\n"
        . 'user=' . backup_cnf_quote($db['user']) . "\n"
        . 'password=' . backup_cnf_quote($db['pass']) . "\n";
    file_put_contents($path, $contents);
    @chmod($path, 0600);
    return $path;
}

// =====================================================================
// BACKUP
// =====================================================================

/**
 * Create a backup using whichever method is active, then encrypt it
 * under $passphrase (the key source $mode says it came from) before it
 * ever lands in backup_storage_dir(). The plaintext dump only ever
 * exists as a scratch file in the system temp dir for the few moments
 * between the export finishing and the encrypted copy being written
 * it's unlinked in every code path below (success or failure), same
 * discipline backup_write_options_file()'s caller already follows for
 * the mysqldump credentials file.
 *
 * $mode/$passphrase: the caller has already resolved which key source
 * to use (BACKUP_ENC_MODE_APP_KEY + backup_encryption_key(), or
 * BACKUP_ENC_MODE_PASSPHRASE + whatever the Admin typed), this function
 * doesn't care which, it just encrypts under whatever string it's given
 * and records $mode in the file so a later restore knows which was used.
 *
 * $prefix distinguishes WHO/WHAT asked for this backup in the filename
 * itself (no schema change needed to track it): 'backup' for a manual
 * Backup Now click, 'safety-backup' for the automatic pre-restore
 * snapshot, 'auto-backup' for the unattended scheduled kind (see the
 * AUTOMATIC BACKUPS section below), which is also how
 * backup_prune_automatic() knows to ONLY ever delete the last kind and
 * never touch a backup a human deliberately made.
 *
 * Returns ['ok' => bool, 'file_name' => ?string, 'method' => string, 'error' => ?string].
 * $file_name is relative to backup_storage_dir(), store THAT (not a
 * full filesystem path) anywhere it needs to be persisted.
 */
function backup_run(PDO $pdo, string $mode, string $passphrase, string $prefix = 'backup'): array
{
    $method = backup_method();
    backup_sweep_temp();
    try {
        $tmp_path = backup_private_tempfile('bak');
    } catch (RuntimeException $e) {
        return ['ok' => false, 'file_name' => null, 'method' => $method, 'error' => $e->getMessage()];
    }

    try {
        $result = $method === 'mysqldump'
            ? backup_run_mysqldump(backup_db_config(), $tmp_path)
            : backup_run_php_native($pdo, backup_db_config()['name'], $tmp_path);

        if (!$result['ok']) {
            return ['ok' => false, 'file_name' => null, 'method' => $method, 'error' => $result['error']];
        }

        $file_name = backup_new_filename($prefix);
        $full_path = backup_storage_dir() . '/' . $file_name;
        $enc = backup_encrypt_file($tmp_path, $full_path, $mode, $passphrase);
    } catch (RuntimeException $e) {
        return ['ok' => false, 'file_name' => null, 'method' => $method, 'error' => $e->getMessage()];
    } finally {
        @unlink($tmp_path);
    }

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

/**
 * Pure-PDO backup: DROP TABLE IF EXISTS + the real CREATE TABLE (from
 * SHOW CREATE TABLE, so it carries the exact engine/charset/keys) for
 * every table, then one INSERT per row via PDO::quote() (safe escaping
 *  same guarantee prepared statements give, just building static SQL
 * text instead of executing it directly). FOREIGN_KEY_CHECKS is toggled
 * off/on around the whole file, same convention docs/DATABASE_SCHEMA.sql
 * itself uses, so table order (which table's FK points at which) never
 * matters on restore.
 */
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

// =====================================================================
// RESTORE
// =====================================================================

/**
 * Restore from an encrypted .sql.enc file already sitting in
 * backup_storage_dir() (the caller is responsible for having
 * validated/moved the upload there first, see backup-controller.php).
 * Decrypts under $passphrase into a system-temp scratch file, runs it
 * through whichever method is active (same as backup_run()), then
 * unlinks the decrypted plaintext regardless of outcome.
 *
 * Returns ['ok' => bool, 'method' => string, 'statements_run' => int, 'error' => ?string].
 */
function backup_restore(PDO $pdo, string $full_path, string $passphrase): array
{
    $method = backup_method();

    $dec = backup_decrypt_file($full_path, $passphrase);
    if (!$dec['ok']) {
        return ['ok' => false, 'method' => $method, 'statements_run' => null, 'error' => $dec['error']];
    }

    backup_sweep_temp();
    try {
        $tmp_path = backup_private_tempfile('restore');
    } catch (RuntimeException $e) {
        return ['ok' => false, 'method' => $method, 'statements_run' => null, 'error' => $e->getMessage()];
    }

    try {
        file_put_contents($tmp_path, $dec['plaintext']);
        unset($dec);

        $result = $method === 'mysqldump'
            ? backup_restore_mysql_cli(backup_db_config(), $tmp_path)
            : backup_restore_php_native($pdo, $tmp_path);
    } catch (RuntimeException $e) {
        return ['ok' => false, 'method' => $method, 'statements_run' => null, 'error' => $e->getMessage()];
    } finally {
        @unlink($tmp_path);
    }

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

    // shell_exec() gives us no exit code, the best signal available is
    // whether the client printed anything that looks like an error.
    $ok = !(is_string($output) && preg_match('/\bERROR\b/i', $output) === 1);

    return [
        'ok'             => $ok,
        'statements_run' => null, // the mysql CLI doesn't report a count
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
        // MySQL DDL (DROP/CREATE TABLE) auto-commits as it goes, so a
        // failure partway through can't be rolled back, surfacing
        // exactly how many statements DID run before the failure is
        // the honest thing to show the admin, not a generic "it failed".
        return [
            'ok'             => false,
            'statements_run' => $ran,
            'error'          => "Restore failed after {$ran} statement(s): " . $e->getMessage(),
        ];
    }

    return ['ok' => true, 'statements_run' => $ran, 'error' => null];
}

/**
 * Split a .sql file's text into individual executable statements.
 *
 * NOT a full SQL lexer, deliberately just enough to correctly handle
 * what THIS app's own PHP-native backup produces (and, in practice,
 * plain mysqldump/phpMyAdmin output too): quoted string literals
 * (single or double quotes, backslash-escaped, so a semicolon or quote
 * character INSIDE a resident's free-text data, e.g. a blotter
 * description, never gets mistaken for a statement boundary), `--`
 * line comments, and `;` as the statement terminator otherwise. Does
 * NOT understand C-style slash-star block comments containing a literal
 * `;`, or DELIMITER-based stored routines/triggers, this schema has none
 * of those, and mysqldump was run with --skip-triggers/--skip-routines/
 * --skip-events specifically so its own output never needs that either.
 */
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
            // $i now points AT the newline (the while stopped without
            // consuming it), keep it. Dropping it here would glue this
            // comment line directly onto whatever comes next with no
            // separator, silently merging e.g. a `-- comment` line into
            // the following `DROP TABLE ...;` statement's text.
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

// =====================================================================
// AUTOMATIC BACKUPS
// =====================================================================
// A manual backup only ever happens if someone remembers to click
// "Backup Now", automatic backups close that gap. Two triggers share
// the same due-check/run/log/prune core (run_scheduled_backup_if_due()
// below):
//
//   1. Real cron (PRIMARY), scripts/cron/run-scheduled-backup.php, run on a
//      schedule via the host's cron (Namecheap Stellar/Stellar Plus and
//      similar shared plans expose this through cPanel, see
//      docs/guides/DEPLOYMENT_GUIDE.md). Reliable: runs on schedule regardless
//      of whether any staff member happens to log in.
//   2. Login piggyback (FALLBACK), maybe_run_automatic_backup(), called
//      from require_login() in role-guard.php on every STAFF request
//      (never resident-facing pages). Covers hosts where cron isn't
//      available or hasn't been configured yet; a no-op most of the
//      time once cron is doing the real work, since the due-check just
//      finds it's already been done.
//
// Off entirely unless .env's BACKUP_AUTO_INTERVAL_HOURS is set, same
// "blank = disabled" convention as SEMAPHORE_API_KEY/PAYMONGO_*. When
// on, ALWAYS uses the app-wide key (BACKUP_ENCRYPTION_KEY), there's no
// human present during an unattended run to type a custom passphrase,
// so this is one place the stronger passphrase mode simply can't apply.
//
// Both triggers are throttled by the same due-check (a single indexed
// query comparing the last backup's timestamp against the configured
// interval), so running both concurrently is safe and never produces
// duplicate backups. The login trigger adds a cheap session-level check
// on top (skips the DB entirely most of the time) since it runs far
// more often than a sane cron interval would. Any failure is logged and
// swallowed, NEVER surfaced to whoever/whatever triggered the check
// an automatic backup going wrong must never block a staff member's
// normal work or make a cron run "fail" loudly.

const BACKUP_AUTO_CHECK_THROTTLE_SECONDS = 600; // 10 min between even the cheap "is it due" checks, per session

const BACKUP_SCHEDULE_CHOICES = [
    '0'   => 'Off (manual only)',
    '6'   => 'Every 6 hours',
    '12'  => 'Every 12 hours',
    '24'  => 'Every day',
    '48'  => 'Every 2 days',
    '168' => 'Every week',
];
const BACKUP_RETAIN_MIN = 1;
const BACKUP_RETAIN_MAX = 60;

/**
 * A schedule value the Administrator saved on the Backup & Restore page (barangay_settings), or null if none was saved.
 * A saved value wins over .env, which stays the starting default and the fallback. The rows are part of the database,
 * so a restore brings back the schedule that was saved when that backup was made.
 */
function backup_saved_setting(string $key): ?string
{
    static $saved = null;
    if ($saved === null) {
        global $pdo;
        $saved = [];
        try {
            $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM barangay_settings WHERE setting_key IN (?, ?)');
            $stmt->execute(['backup_interval_hours', 'backup_retain_count']);
            foreach ($stmt as $row) {
                $saved[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            error_log('Backup schedule setting unreadable, using .env: ' . $e->getMessage());
        }
    }
    return $saved[$key] ?? null;
}

/** Hours between automatic backups (saved setting, else .env's BACKUP_AUTO_INTERVAL_HOURS), or null if they are off. */
function backup_auto_interval_hours(): ?float
{
    $val = backup_saved_setting('backup_interval_hours') ?? backup_env('BACKUP_AUTO_INTERVAL_HOURS', '');
    if ($val === '' || !is_numeric($val) || (float) $val <= 0) {
        return null;
    }
    return (float) $val;
}

/** How many scheduled backups to keep (saved setting, else .env's BACKUP_AUTO_RETAIN), defaulting to 14. */
function backup_auto_retain_count(): int
{
    $val = backup_saved_setting('backup_retain_count') ?? backup_env('BACKUP_AUTO_RETAIN', '');
    return (is_numeric($val) && (int) $val > 0) ? (int) $val : 14;
}

function backup_schedule_label(?float $hours): string
{
    if ($hours === null) {
        return BACKUP_SCHEDULE_CHOICES['0'];
    }
    $key = (string) (int) $hours;
    if ((float) $key === $hours && isset(BACKUP_SCHEDULE_CHOICES[$key])) {
        return BACKUP_SCHEDULE_CHOICES[$key];
    }
    return 'Every ' . rtrim(rtrim(number_format($hours, 1), '0'), '.') . ' hours';
}

/**
 * The shared core both triggers (cron and login-piggyback) call: checks
 * whether a scheduled backup is due, and if so runs it, logs it (both
 * backup_logs and user_logs), and prunes old automatic backups beyond
 * the retention count. $trigger_label is folded into the user_logs
 * description so the Audit Trail shows which path produced a given
 * automatic backup (e.g. "scheduled cron job" vs. "this session's
 * login"). Returns a small status array for the caller to report/log
 * on its own terms; never throws, any failure is caught, logged via
 * error_log(), and reflected in the return value instead.
 *
 * @return array{ran: bool, ok: bool, reason?: string, file_name?: string, method?: string}
 */
function run_scheduled_backup_if_due(PDO $pdo, int $actor_user_id, string $trigger_label): array
{
    $interval_hours = backup_auto_interval_hours();
    if ($interval_hours === null) {
        return ['ran' => false, 'ok' => true, 'reason' => 'Automatic backups are off.'];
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
        // Never let an automatic backup break whatever triggered it.
        error_log('Automatic backup crashed: ' . $e->getMessage());
        return ['ran' => true, 'ok' => false, 'reason' => $e->getMessage()];
    }
}

/**
 * Called from require_login() on every STAFF request, the fallback
 * trigger for hosts without cron configured (see the section header
 * above). Does nothing (fast) unless automatic backups are configured
 * AND the session-level throttle has elapsed; the real due-check
 * happens in run_scheduled_backup_if_due().
 */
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

    // Attributed to the System account (includes/system-actor.php), not to
    // whoever's login happened to trigger it, falls back to that user only
    // if the System account can't be found/created.
    $actor = system_actor_user_id($pdo) ?? $current_user_id;
    run_scheduled_backup_if_due($pdo, $actor, "a staff member's session");
}

/**
 * Deletes the oldest automatic backups beyond backup_auto_retain_count(),
 * so an unattended schedule doesn't quietly fill up disk on a shared
 * host. Matches ONLY the 'auto-backup-' filename prefix backup_run()
 * gives these, a manual backup or a pre-restore safety backup (however
 * old) is never touched here, since either represents a deliberate
 * action someone took on purpose. Returns how many files were removed.
 */
function backup_prune_automatic(): int
{
    $retain = backup_auto_retain_count();
    $files = glob(backup_storage_dir() . '/auto-backup-*.sql.enc') ?: [];

    if (count($files) <= $retain) {
        return 0;
    }

    natsort($files); // timestamp-prefixed filenames, so this sorts oldest -> newest
    $to_delete = array_slice($files, 0, count($files) - $retain);

    $removed = 0;
    foreach ($to_delete as $path) {
        if (@unlink($path)) {
            $removed++;
        }
    }
    return $removed;
}

