<?php
/**
 * Shared logic for the document request workflow: ref_code generation, the status names with their
 * labels and badge colours (Awaiting Payment, Completed "Issued", Revoked), and the 4 canonical
 * documents.
 * Not auto-loaded by init.php. QR rendering is separate (includes/qr.php, a large vendored library
 * only needed on the print and verify pages).
 */

require_once __DIR__ . '/constants.php';
// docreq_fee() lives in its own file so the PayMongo layer can pull an
// amount without this whole helper. Re-required here so every existing
// caller of document-requests.php still gets docreq_fee() as before.
require_once __DIR__ . '/document-fees.php';
// Same reasoning for docreq_validity_months() / docreq_valid_until()
// (2026-10), how long an ISSUED document stays valid, as opposed to
// how long WE keep its data (includes/data-retention.php).
require_once __DIR__ . '/document-validity.php';
// Predefined purposes + "Other" (2026-10 revision, plan §8): the shared
// dropdown, its validation and the edit-mode prefill.
require_once __DIR__ . '/document-purposes.php';
// Numbered printed copies, each with its own QR token (plan §6).
require_once __DIR__ . '/document-copies.php';
// Walk-in Issuance: autofill eligibility, counter payment methods (plan §5.2).
require_once __DIR__ . '/document-walkin.php';
// 2026-10 printed-document redesign: saved address/sex/civil status/photo/
// emergency contact, and the Clearance blotter check.
require_once __DIR__ . '/document-details.php';

/**
 * document_request_status lookup, seeded in docs/DATABASE_SCHEMA.sql as
 * exactly these three rows. The IDs are fixed by that seed (1/2/3) but
 * we never hard-code the number, always resolve through
 * docreq_status_id() / docreq_status_name() so a re-imported DB with
 * different AUTO_INCREMENT values still works.
 */
// Since the 2026-10 revision (docs/plans/DOCREQ_REVISION_PLAN.md §4) a request
// is Awaiting Payment (online, unpaid) -> Completed (shown as "Issued") ->
// optionally Revoked. Submitted / Evaluation belong to the retired staff
// review flow: kept so old rows still resolve, never set any more.
const DOCREQ_STATUS_SUBMITTED  = 'Submitted';
const DOCREQ_STATUS_EVALUATION = 'Evaluation';
const DOCREQ_STATUS_COMPLETED  = 'Completed';
const DOCREQ_STATUS_AWAITING_PAYMENT = 'Awaiting Payment';
const DOCREQ_STATUS_REVOKED          = 'Revoked';

/**
 * document_request.channel values (2026-10, plan S1). A walk-in may now
 * carry a resident_id (autofilled from Resident Records), so test THIS
 * column for "walk-in or online", never resident_id IS NULL. resident_id
 * still answers "is there a portal account to notify / show it to".
 */
const DOCREQ_CHANNEL_ONLINE = 'online';
const DOCREQ_CHANNEL_WALKIN = 'walkin';

/**
 * transac_status values written to document_request.transac_status.
 *
 *   'Pending', no payment collected yet (freshly submitted, or a
 *               PayMongo checkout that hasn't been completed).
 *   'Paid'     staff confirmed a manual payment (walk-in / E-Wallet /
 *               Bank Transfer) at release time. Matches the demo seed.
 *   'Success', PayMongo test checkout confirmed the payment via
 *               webhook (Phase 10). Set BEFORE the document is released;
 *               the release flow leaves an already-'Success' request
 *               alone rather than downgrading it to 'Paid'.
 *   'Failed'   PayMongo reported the payment attempt failed (Phase 10).
 *               The request itself is untouched so the resident can
 *               retry the checkout link.
 */
const DOCREQ_TRANSAC_PENDING = 'Pending';
const DOCREQ_TRANSAC_PAID    = 'Paid';
const DOCREQ_TRANSAC_SUCCESS = 'Success';
const DOCREQ_TRANSAC_FAILED  = 'Failed';

/**
 * payment_type.type_name for the PayMongo option (seeded in
 * docs/DATABASE_SCHEMA.sql). The resident controller and the webhook
 * both branch on this exact name; the id is resolved through
 * payment_type_id() so a re-imported DB with different AUTO_INCREMENT
 * values still works.
 */
const PAYMENT_TYPE_PAYMONGO = 'PayMongo';
const PAYMENT_TYPE_PAYMONGO_OLD = 'PayMongo (Test Mode)';
const PAYMENT_TYPE_EWALLET = 'E-Wallet';
const PAYMENT_TYPE_CARD = 'Credit/Debit Card';

/** Both names of the PayMongo row: a database made before the rename keeps the old one until scripts/migrations/migrate-paymongo-label.php runs. */
function paymongo_type_names(): array
{
    return [PAYMENT_TYPE_PAYMONGO, PAYMENT_TYPE_PAYMONGO_OLD];
}

/** Every payment_type a PayMongo checkout can be recorded under. E-Wallet is shared with the counter option. */
function online_payment_type_names(): array
{
    return [PAYMENT_TYPE_PAYMONGO, PAYMENT_TYPE_PAYMONGO_OLD, PAYMENT_TYPE_EWALLET, PAYMENT_TYPE_CARD];
}

/** How a payment type is shown to people. */
function payment_type_label(?string $name): string
{
    return $name === PAYMENT_TYPE_PAYMONGO_OLD ? PAYMENT_TYPE_PAYMONGO : (string) $name;
}

/**
 * Resolve a payment_type.type_name to its id (or null if it isn't in
 * the lookup table). Cached per-request.
 */
function payment_type_id(PDO $pdo, string $name): ?int
{
    static $byName = null;
    if ($byName === null) {
        $byName = [];
        foreach ($pdo->query('SELECT id, type_name FROM payment_type') as $row) {
            $byName[$row['type_name']] = (int) $row['id'];
        }
    }
    if ($name === PAYMENT_TYPE_PAYMONGO) {
        return $byName[PAYMENT_TYPE_PAYMONGO] ?? $byName[PAYMENT_TYPE_PAYMONGO_OLD] ?? null;
    }
    return $byName[$name] ?? null;
}

/** The id for a PayMongo source type, or the plain PayMongo row on a database without the new types. */
function paymongo_method_type_id(PDO $pdo, ?string $source_type): ?int
{
    return payment_type_id($pdo, paymongo_method_type_name($source_type)) ?? payment_type_id($pdo, PAYMENT_TYPE_PAYMONGO);
}

/**
 * Generate a unique 6-character ref_code for a new document_request.
 *
 * Format: 6 chars from an unambiguous alphabet (no 0/O, no 1/I) so it
 * can be read aloud at the counter or typed into the resident tracker
 * without confusion. Uppercase only, matching the existing seed codes
 * (A1B2C3, D4E5F6, ...).
 *
 * Uniqueness is enforced two ways, belt-and-braces:
 *   1. We re-roll here if the code already exists in document_request.
 *   2. document_request.ref_code has a UNIQUE constraint, so even a
 *      race between two concurrent inserts can't produce a duplicate 
 *      the loser gets a PDOException and the caller retries.
 *
 * @throws RuntimeException if it somehow can't find a free code in a
 *         sane number of tries (would mean the table is astronomically
 *         full or something is very wrong).
 */
function generate_ref_code(PDO $pdo): string
{
    // 32 chars: A-Z + 2-9, minus I and O.
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $check = $pdo->prepare('SELECT 1 FROM document_request WHERE ref_code = ?');

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        // Always include a digit, so the chatbot can tell a code from an
        // ordinary word (modules/resident/chatbot/controller.php).
        if (!preg_match('/[0-9]/', $code)) {
            continue;
        }
        $check->execute([$code]);
        if ($check->fetchColumn() === false) {
            return $code;
        }
    }

    throw new RuntimeException('Could not generate a unique ref_code after 20 attempts.');
}

/**
 * Resolve a status name ('Submitted'|'Evaluation'|'Completed') to its
 * document_request_status.id. Result is cached per-request so a list
 * page rendering 15 rows doesn't run 15 identical lookups.
 */
function docreq_status_id(PDO $pdo, string $name): int
{
    static $byName = null;
    if ($byName === null) {
        $byName = [];
        foreach ($pdo->query('SELECT id, status_name FROM document_request_status') as $row) {
            $byName[$row['status_name']] = (int) $row['id'];
        }
    }
    if (!isset($byName[$name])) {
        throw new InvalidArgumentException("Unknown document request status: {$name}");
    }
    return $byName[$name];
}

/**
 * Reverse of docreq_status_id(), id back to its name. Returns null for
 * an id that isn't in the lookup table.
 */
function docreq_status_name(PDO $pdo, int $id): ?string
{
    static $byId = null;
    if ($byId === null) {
        $byId = [];
        foreach ($pdo->query('SELECT id, status_name FROM document_request_status') as $row) {
            $byId[(int) $row['id']] = $row['status_name'];
        }
    }
    return $byId[$id] ?? null;
}

// docreq_fee() lives in includes/document-fees.php
// (still available here, this file require_once's that one at the top).

/**
 * Badge colour CSS value for a status, matching
 * get_docreq_status_badge_color() in modules/admin/revenue/index.php
 * (Submitted = warning/orange, Evaluation = primary-light, Completed =
 * success/green).
 */
function docreq_status_badge_color(?string $status): string
{
    return match ($status) {
        DOCREQ_STATUS_SUBMITTED        => 'var(--color-warning)',
        DOCREQ_STATUS_EVALUATION       => 'var(--color-primary-light)',
        DOCREQ_STATUS_COMPLETED        => 'var(--color-success)',
        DOCREQ_STATUS_AWAITING_PAYMENT => 'var(--color-warning)',
        DOCREQ_STATUS_REVOKED          => 'var(--color-danger)',
        default                        => 'var(--color-text-light)',
    };
}

/**
 * What a status is called on screen. 'Completed' stays the stored value
 * (every DOCREQ_STATUS_COMPLETED check, the verify page and retention key
 * off it) but reads "Issued" since the 2026-10 revision
 * (docs/plans/DOCREQ_REVISION_PLAN.md §4).
 */
function docreq_status_label(?string $status): string
{
    return $status === DOCREQ_STATUS_COMPLETED ? 'Issued' : (string) ($status ?? 'Unknown');
}

/**
 * SQL for an issued document's valid-until moment (aliases `dr` =
 * document_request, `dt` = document_type), the database twin of
 * docreq_valid_until(): issue date + the validity frozen at release
 * (falling back to the document type's current setting for an old row).
 * Pair it with DOCREQ_SQL_NEVER_EXPIRES, since 0 months = never expires.
 * Fixed text, no input, so it's safe to splice into a query.
 */
const DOCREQ_SQL_VALID_UNTIL =
    'DATE_ADD(COALESCE(dr.issued_at, dr.date_modified, dr.date_added),
              INTERVAL COALESCE(dr.validity_months_at_release, dt.validity_months) MONTH)';
const DOCREQ_SQL_NEVER_EXPIRES = 'COALESCE(dr.validity_months_at_release, dt.validity_months, 0) = 0';

/**
 * The public URL a released document's QR code points at. $absolute
 * (the default) builds off APP_BASE_URL, scheme+host baked in from
 * .env, not guessed from whichever request happens to be releasing the
 * document, which the QR needs (a phone camera can't resolve a
 * site-relative path) and which matters in practice: staff often
 * release documents from an internal/localhost session while the
 * public reaches the app through a different host (an ngrok tunnel,
 * the live domain). Guessing from $_SERVER at release time would bake
 * the STAFF session's host into the QR instead of the PUBLIC one. See
 * includes/init.php's APP_BASE_URL for the fallback when it's unset.
 */
function docreq_verify_url(string $qrToken, bool $absolute = true): string
{
    $route = '/modules/verify-document.php?code=' . urlencode($qrToken);
    return $absolute ? (APP_BASE_URL . $route) : (BASE_URL . $route);
}

/**
 * =====================================================================
 * REF-CODE GUESS RATE LIMITING
 * =====================================================================
 * ref_code is only 6 chars from a 32-symbol alphabet (generate_ref_code()
 * above), guessable at scale, so every public entry point that accepts
 * one (modules/verify-document.php's form) has
 * to bound how many an IP can try, one `document_verify_attempts` bucket per IP.
 *
 * Same shape as the login throttle in includes/auth-helpers.php
 * (login_is_locked_out() / record_failed_login() / clear_login_attempts()),
 * just keyed on IP alone: there's no "account" to protect per code the
 * way login protects one username while leaving others on the same IP
 * unaffected, here the whole point is bounding one IP's total guesses.
 * =====================================================================
 */
const DOCUMENT_VERIFY_LOCKOUT_THRESHOLD = 10;
const DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES = 15;

function document_verify_is_locked_out(): bool
{
    global $pdo;

    $cutoff = date('Y-m-d H:i:s', time() - DOCUMENT_VERIFY_LOCKOUT_WINDOW_MINUTES * 60);
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM document_verify_attempts WHERE ip_address = ? AND attempt_time > ?'
    );
    // login_client_ip() (includes/auth-helpers.php) is generic despite
    // its name, REMOTE_ADDR only, never a client-settable header 
    // already loaded unconditionally by includes/init.php.
    $stmt->execute([login_client_ip(), $cutoff]);

    return (int) $stmt->fetchColumn() >= DOCUMENT_VERIFY_LOCKOUT_THRESHOLD;
}

function record_failed_document_verify(): void
{
    global $pdo;

    $pdo->prepare('INSERT INTO document_verify_attempts (ip_address, attempt_time) VALUES (?, NOW())')
        ->execute([login_client_ip()]);

    // Opportunistic prune, same convention as record_failed_login().
    $pdo->prepare('DELETE FROM document_verify_attempts WHERE attempt_time < ?')
        ->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

function clear_document_verify_attempts(): void
{
    global $pdo;

    $pdo->prepare('DELETE FROM document_verify_attempts WHERE ip_address = ?')
        ->execute([login_client_ip()]);
}
