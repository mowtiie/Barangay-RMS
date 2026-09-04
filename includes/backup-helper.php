<?php
/**
 * =====================================================================
 * BACKUP & RESTORE HELPERS — includes/backup-helper.php
 * =====================================================================
 * Module 2.8.3 (MODULE_SPEC.md: "Administrator triggers a database
 * export ... and can restore from a backup file if needed"). Phase
 * 12B adds a second backend because shell_exec() is routinely disabled
 * on shared PHP hosting (exactly the deployment target in CLAUDE.md's
 * "Deployment target: shared PHP/MySQL hosting") — a module that only
 * works when shell_exec() is available would silently be unusable on
 * the very hosting this app is meant to ship to.
 *
 * TWO BACKENDS, chosen automatically by backup_method():
 *   'mysqldump'  — shells out to the mysqldump/mysql client binaries.
 *                  Preferred wherever it works: faster, and its output
 *                  is the standard tool everyone already trusts.
 *   'PHP-native' — pure PDO. Backup: walks every table with
 *                  SHOW CREATE TABLE + SELECT *, writes a plain .sql
 *                  file by hand. Restore: splits that file back into
 *                  individual statements (a small quote/comment-aware
 *                  parser, NOT a full SQL lexer — see
 *                  backup_split_sql_statements()) and runs each one
 *                  through PDO. No stored routines/triggers/views in
 *                  this schema, so that's the only real gap versus a
 *                  real mysqldump, and it doesn't apply here.
 *
 * backup_method() is the ONE place that decides which backend is
 * active — the UI badge, backup_logs.method, and backup_run()/
 * backup_restore()'s own dispatch all call it, so there is never a
 * chance of the UI claiming one backend while another actually ran.
 *
 * Detection is real, not just "does the function exist": some hosts
 * leave shell_exec() defined but neutered (disable_functions, or a
 * sandboxed/jailed shell that returns nothing) — see
 * backup_shell_exec_available(). Even when shell_exec() genuinely
 * works, the mysqldump/mysql BINARIES might not be on PATH (true of a
 * bare XAMPP install on Windows unless MYSQLDUMP_PATH/MYSQL_CLI_PATH
 * are set in .env) — see backup_binary_runs(). Either failure falls
 * back to PHP-native automatically.
 *
 * Not auto-loaded by includes/init.php — require_once this only on the
 * 3 files that need it (backup-restore.php, backup-controller.php,
 * backup-download.php).
 * =====================================================================
 */

const BACKUP_MAX_UPLOAD_SIZE = 20 * 1024 * 1024; // 20MB — a census DB dump is small; raise if you outgrow it.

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
 * Real availability check for shell_exec() — NOT just function_exists().
 *   1. function_exists('shell_exec')                         — the
 *      function was compiled in at all.
 *   2. not listed in php.ini's disable_functions               — the
 *      most common way hosts turn it off while leaving it "existing".
 *   3. an actual probe call returns what we asked for            —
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
 * that shell_exec() itself works — a bare XAMPP install on Windows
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
 * single source of truth — everything else (UI badge, backup_logs.method,
 * which functions backup_run()/backup_restore() call) reads THIS, never
 * re-derives its own answer.
 *
 * .env's BACKUP_FORCE_METHOD ('mysqldump' | 'PHP-native') overrides
 * auto-detection when set to exactly one of those two values — useful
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
 * parsed — PDO doesn't expose host/user/password back out once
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
 * direct access, same treatment as uploads/id-verification/ — a
 * database dump is far more sensitive than a single resident's ID scan)
 * — the only legitimate read path is backup-download.php, after its own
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

/** A fresh backup filename, timestamped so history sorts naturally. */
function backup_new_filename(string $prefix = 'backup'): string
{
    return $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql';
}

/**
 * Escape a value for a my.cnf-style [client] options file (used to hand
 * mysqldump/mysql the DB password WITHOUT it appearing on the command
 * line / in `ps` output — command-line args are visible to every other
 * process on a shared host for as long as the command runs, which a
 * plain --password=xxx would expose). Wraps in double quotes and
 * escapes backslash/quote, which is what MySQL's option-file parser
 * expects for a quoted value — mirrors the exact class of bug already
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
 * when done — these live in the system temp dir only for the duration
 * of one shell_exec() call.
 */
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

// =====================================================================
// BACKUP
// =====================================================================

/**
 * Create a backup using whichever method is active. Returns
 * ['ok' => bool, 'file_name' => ?string, 'method' => string, 'error' => ?string].
 * $file_name is relative to backup_storage_dir() — store THAT (not a
 * full filesystem path) anywhere it needs to be persisted.
 */
function backup_run(PDO $pdo): array
{
    $method = backup_method();
    $file_name = backup_new_filename('backup');
    $full_path = backup_storage_dir() . '/' . $file_name;

    $result = $method === 'mysqldump'
        ? backup_run_mysqldump(backup_db_config(), $full_path)
        : backup_run_php_native($pdo, backup_db_config()['name'], $full_path);

    return [
        'ok'        => $result['ok'],
        'file_name' => $result['ok'] ? $file_name : null,
        'method'    => $method,
        'error'     => $result['error'],
    ];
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
 * — same guarantee prepared statements give, just building static SQL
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
 * Restore from a .sql file already sitting in backup_storage_dir()
 * (the caller is responsible for having validated/moved the upload
 * there first — see backup-controller.php). Uses whichever method is
 * active, same as backup_run().
 *
 * Returns ['ok' => bool, 'method' => string, 'statements_run' => int, 'error' => ?string].
 */
function backup_restore(PDO $pdo, string $full_path): array
{
    $method = backup_method();

    $result = $method === 'mysqldump'
        ? backup_restore_mysql_cli(backup_db_config(), $full_path)
        : backup_restore_php_native($pdo, $full_path);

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

    // shell_exec() gives us no exit code — the best signal available is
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
        // failure partway through can't be rolled back — surfacing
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
 * NOT a full SQL lexer — deliberately just enough to correctly handle
 * what THIS app's own PHP-native backup produces (and, in practice,
 * plain mysqldump/phpMyAdmin output too): quoted string literals
 * (single or double quotes, backslash-escaped, so a semicolon or quote
 * character INSIDE a resident's free-text data — e.g. a blotter
 * description — never gets mistaken for a statement boundary), `--`
 * line comments, and `;` as the statement terminator otherwise. Does
 * NOT understand C-style slash-star block comments containing a literal
 * `;`, or DELIMITER-based stored routines/triggers — this schema has none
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
            // consuming it) — keep it. Dropping it here would glue this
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

/**
 * Cheap sanity check on an uploaded "restore" file before we act on it
 * — not a security boundary (only an Admin, already role-gated and
 * CSRF-checked, can reach this at all), just a fast, friendly rejection
 * of an obviously-wrong file instead of a confusing mid-restore failure.
 */
function backup_looks_like_sql(string $path): bool
{
    $head = @file_get_contents($path, false, null, 0, 4096);
    if ($head === false || trim($head) === '') {
        return false;
    }
    return (bool) preg_match('/\b(CREATE TABLE|INSERT INTO|DROP TABLE|SET NAMES|SET FOREIGN_KEY_CHECKS)\b/i', $head);
}
