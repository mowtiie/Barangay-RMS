<?php
/**
 * =====================================================================
 * DATABASE CONNECTION  config/db.php
 * =====================================================================
 * This file's ONE job: give the rest of the app a ready-to-use PDO
 * connection object called $pdo. Any page that needs the database does:
 *
 *     require_once __DIR__ . '/../config/db.php';
 *     $stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ?');
 *     $stmt->execute([$id]);
 *
 * ---------------------------------------------------------------------
 * WHY PDO (and not mysqli or raw queries)?
 * ---------------------------------------------------------------------
 * PDO (PHP Data Objects) is a database-access layer that supports
 * PREPARED STATEMENTS. A prepared statement separates your SQL
 * structure from user-supplied data  the driver sends the query and
 * the values as two separate things, so a malicious value like
 * `' OR '1'='1` can never be interpreted as SQL. This is what stops
 * SQL injection. CLAUDE.md requires prepared statements for every
 * query in this project, no exceptions  this file is what makes that
 * possible everywhere else.
 *
 * If you ever see a query built with string concatenation
 * (e.g. "SELECT * FROM users WHERE id = " . $_GET['id']), that's a
 * bug  fix it to use $pdo->prepare() + ->execute([...]) instead.
 * =====================================================================
 */

// ---------------------------------------------------------------------
// STEP 1: Load database credentials from .env
// ---------------------------------------------------------------------
// We keep DB_HOST / DB_NAME / DB_USER / DB_PASS in a plain-text file
// called `.env` at the project root (NOT inside /config, NOT inside
// any web-servable folder by itself  it's protected by .htaccess too).
//
// WHY a .env file instead of hardcoding credentials in this PHP file?
//   1. This file (db.php) gets committed to Git so teammates can see
//      the connection logic. The .env file does NOT get committed
//      (it's listed in .gitignore)  so real credentials, especially
//      production DB passwords later on, never end up in Git history.
//      Once a secret is committed, it's in the repo's history forever
//      even if you delete it in a later commit.
//   2. Each developer's local XAMPP setup can have different
//      credentials (e.g. a MySQL root password) without anyone having
//      to edit shared code  just edit your own local .env.
//   3. When we deploy to real hosting later (Phase 12), the production
//      .env will have different values than your local one, and the
//      code doesn't change at all  only the .env file does.
//
// If you're a teammate setting this up for the first time and there's
// no .env file yet, copy .env.example (if present) to .env and fill in
// your local XAMPP MySQL credentials (usually user=root, pass=empty).
$env_file = dirname(__DIR__) . '/.env';

if (!file_exists($env_file)) {
    die('Database config error: .env file not found. Copy .env.example to .env and fill in your local DB credentials.');
}

// parse_ini_file() reads a simple KEY=VALUE file (like .env) and
// returns it as a PHP associative array, e.g.:
//   ['DB_HOST' => 'localhost', 'DB_NAME' => 'census_db', ...]
$env = parse_ini_file($env_file);

if ($env === false) {
    die('Database config error: could not parse .env file (check for syntax errors  should be plain KEY=VALUE lines).');
}

// ---------------------------------------------------------------------
// TIMEZONE  PHP and MySQL must agree (fixed 2026-10)
// ---------------------------------------------------------------------
// The app mixes PHP time (date(), time(), strtotime()) with MySQL time
// (NOW(), DEFAULT CURRENT_TIMESTAMP) all over: e.g. login_is_locked_out()
// computes its cutoff in PHP and compares it with attempt_time rows
// written by MySQL NOW(). Before this, PHP ran on XAMPP's php.ini default
// (Europe/Berlin) while MariaDB ran on the machine's clock (UTC+8): a
// 6-hour skew that, among other things, made a 15-minute login lockout
// last about 6 hours. A shared host's server timezone can differ again.
//
// So: PHP is set explicitly here (every page and CLI script loads this
// file first), and below, each MySQL connection is pinned to the same
// UTC offset. Asia/Manila has no daylight saving time, so a fixed offset
// is exact. .env APP_TIMEZONE can override it (optional).
date_default_timezone_set(trim($env['APP_TIMEZONE'] ?? '') ?: 'Asia/Manila');

// ---------------------------------------------------------------------
// STEP 2: Open the PDO connection
// ---------------------------------------------------------------------
// The DSN (Data Source Name) string tells PDO which driver to use
// (mysql), which server (host), and which database (dbname).
//
// GOTCHA  charset=utf8mb4:
// Our schema uses utf8mb4 everywhere (see DATABASE_SCHEMA.sql comments)
// specifically so we can store the FULL Unicode range, including
// 4-byte characters like emoji and some accented characters that
// plain "utf8" in MySQL can't hold. If this connection charset doesn't
// match, you can get garbled text ("mojibake") even though the table
// itself is utf8mb4  so we set it here on every connection, not just
// on the tables.
try {
    $dsn = 'mysql:host=' . $env['DB_HOST'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        $env['DB_USER'],
        $env['DB_PASS'],
        [
            // Throw exceptions on DB errors instead of silently
            // returning false. This means a bad query fails LOUDLY
            // during development instead of failing silently and
            // corrupting data or confusing whoever's debugging it.
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            // Every fetch() / fetchAll() returns associative arrays
            // (['id' => 1, 'firstname' => 'Juan']) instead of PDO's
            // default of BOTH numeric and associative keys duplicated
            // in the same array. Cleaner to work with, less memory.
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            // Use REAL prepared statements at the MySQL driver level
            // instead of PHP emulating them. This matters for two
            // reasons: (1) it's the strongest protection against SQL
            // injection, since the SQL and the data are sent to MySQL
            // as genuinely separate messages, and (2) it makes sure
            // typed columns (like INT or DECIMAL) are compared with
            // the correct type instead of everything being treated as
            // a string.
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Same clock as PHP (see TIMEZONE above): NOW() and
    // CURRENT_TIMESTAMP now match date()/time() on any server.
    $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
} catch (PDOException $e) {
    // Never echo $e->getMessage() to end users in production  it can
    // leak the DB host, username, or schema details. For local dev
    // this is fine to see directly; if this ever runs on the live
    // server, swap this for a generic message + error_log($e).
    die('Database connection failed: ' . $e->getMessage());
}

// ---------------------------------------------------------------------
// STEP 3: Connection self-test helper
// ---------------------------------------------------------------------
// Call test_db_connection() from anywhere after including this file to
// get a simple true/false + message, without writing raw SQL yourself.
// Handy for a one-off "is the DB actually reachable?" check.
function test_db_connection(PDO $pdo): array {
    try {
        $pdo->query('SELECT 1');
        return ['success' => true, 'message' => 'Database connection OK.'];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()];
    }
}

/**
 * =====================================================================
 * WHAT'S IN census_db  QUICK TABLE REFERENCE (18 tables)
 * =====================================================================
 * Full column-level detail lives in docs/DATABASE_SCHEMA.sql  this is
 * just a map so you know where to look. Every "record" table below
 * also has date_added / date_modified / archive columns (see the
 * SOFT DELETES note further down) unless noted otherwise.
 *
 * -- FROM THESIS (matches the original approved data dictionary) -----
 *   users                 Staff/admin login accounts + their role
 *                         (user_access), used for the Record Management
 *                         System side (not residents).
 *   resident_records      The core census record for each resident:
 *                         name, DOB, contact info, gov-ID, voter status,
 *                         linked to a household via household_id. Also
 *                         carries the portal login + registration-
 *                         verification columns, and last_seen_announcements
 *                         (Phase 9A) for the notification bell  all
 *                         proposed, all here rather than `users` because
 *                         residents aren't staff.
 *   announcements         Posts shown on the public Residents Portal
 *                         (1.3 Announcements), who posted them. Staff CRUD
 *                         is modules/admin/announcements/ (Phase 9A).
 *   blotters               Barangay blotter/incident reports  complainant
 *                         and complainee are free-text names, NOT linked
 *                         by foreign key to resident_records (parties
 *                         involved aren't always registered residents).
 *   document_request      A request for one of the 4 canonical documents
 *                         (Barangay Clearance, Cert. of Indigency, Cert.
 *                         of Residency, Barangay ID)  tracks status,
 *                         payment, and a qr_code_value used to verify
 *                         the printed document later.
 *   document_type         Lookup table seeded with exactly those 4
 *                         document types, in that order. Do NOT add a
 *                         5th ("Certificate to File Action" was removed
 *                         from scope in the approved revisions).
 *   officials_staffs      Barangay officials/staff directory (2.1).
 *   transactions          One row per payment tied to a document_request
 *                          this is the Revenue Records module (2.6),
 *                         kept as its OWN table, deliberately separate
 *                         from households (see revision #9 below).
 *   user_logs             Every state-changing action (login, add,
 *                         update, archive, release, etc.) writes a row
 *                         here  the audit log, viewed through the Audit
 *                         Trail report (2.7). Always log through the
 *                         shared helper, never bypass it with a one-off
 *                         insert.
 *   court_reservations    Barangay court booking requests: date/time
 *                         range, status (Pending/Approved/Rejected),
 *                         rejection_reason (staff fill it in on reject,
 *                         Phase 8B  resident sees it in My Reservations).
 *                         Has a generated `slot_lock` column + UNIQUE
 *                         index (Phase 8A, proposed) so two residents
 *                         can't both hold the identical slot  see the
 *                         .sql comment on the table.
 *
 * -- PROPOSED ADDITIONS (not in the original data dictionary  added to
 *    satisfy the approved revisions; flagged here + in the .sql file so
 *    you can confirm with the adviser if the panel expects the written
 *    ERD to match 1:1) -------------------------------------------------
 *   households             Split out of Resident Records so Household
 *                          Records can be its own module (2.5), per
 *                          revision #9. resident_records.household_id
 *                          points here.
 *   survey_submissions     Raw answers from the public online survey
 *                          (1.1) BEFORE they're checked for duplicates
 *                          and verified by a Secretary/BHW  see
 *                          verification_status. Only gets linked to a
 *                          real resident_records row once matched.
 *   user_access            Lookup table for the 5 role names used across
 *                          the whole system (System Administrator,
 *                          Barangay Secretary, Barangay Chairman,
 *                          Barangay Health Worker  Resident isn't in
 *                          here since residents don't log into `users`,
 *                          they're rows in resident_records instead).
 *   document_request_status  Lookup table for document_request's status
 *                          field (Submitted / Evaluation / Completed).
 *   payment_type            Lookup table for how a document fee was
 *                          paid (E-Wallet / Bank Transfer / PayMongo
 *                          Test Mode).
 *   backup_logs             One row per database backup taken, who
 *                          triggered it  supports 2.8.3 Backup and
 *                          Restore with its own history separate from
 *                          user_logs.
 *   court_blocked_dates     Days the barangay has closed the court for
 *                          an event/holiday (Phase 8A)  distinct from
 *                          days that merely have a booking. Staff add
 *                          rows; the resident calendar renders them red.
 *   sms_log                 One row per SMS the system WOULD have sent
 *                          (Phase 9A)  announcement broadcasts, court
 *                          reservation approve/reject. No real gateway
 *                          yet; includes/sms-helper.php writes here.
 *   email_log               Outbox + history for system emails (2026-10)
 *                          the Electronic Payment Acknowledgement after
 *                          a PayMongo payment. The webhook queues a row;
 *                          includes/payment-acknowledgement.php sends it.
 *
 * -- SOFT DELETES (archive column) ------------------------------------
 * We NEVER hard-delete a record table row. Instead, "deleting" means
 * setting archive = NOW() (a DATETIME, not a boolean). A row is
 * considered ACTIVE when `archive IS NULL`. Always filter list/report
 * queries with `WHERE archive IS NULL` unless you specifically want to
 * include archived rows (e.g. an "Archived Records" view). Forgetting
 * this filter is a common bug  "deleted" residents/requests silently
 * reappearing in lists usually means a missing `archive IS NULL` clause.
 *
 * -- FOREIGN KEYS ------------------------------------------------------
 * Every relationship in the schema is a REAL FOREIGN KEY constraint
 * (not just an int column we treat as a reference informally). MySQL
 * enforces referential integrity for us  e.g. you cannot insert a
 * document_request with a doc_type that doesn't exist in document_type.
 * If an INSERT/UPDATE throws a foreign key constraint error, it means
 * the referenced ID doesn't exist (or was mistyped)  check the parent
 * table, don't just widen the column or drop the constraint.
 *
 * -- InnoDB -------------------------------------------------------------
 * Every table uses ENGINE=InnoDB (not the older MyISAM). InnoDB is
 * required for foreign key constraints to work at all, and it supports
 * transactions  useful later when a single user action needs to write
 * to more than one table atomically (e.g. approving a document request
 * AND inserting its transactions row together).
 * =====================================================================
 */
