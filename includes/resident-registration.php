<?php
/**
 * Resident self-registration with the email code asked AFTER the form is submitted
 * (docs/plans/DEFENSE_FEEDBACK_PLAN.md A1). With codes on, nothing is written to resident_records until the code
 * is right: the validated details wait in $_SESSION['reg_pending'] (password already hashed) and the ID photo in
 * uploads/id-verification/pending/, which register_pending_sweep() empties after an hour. With codes off the row
 * is created straight away.
 */

require_once __DIR__ . '/id-screening.php';

const REGISTER_PENDING_SECONDS = 1800;
const REGISTER_PENDING_DIR = 'id-verification/pending';

function register_uploads_dir(): string
{
    return dirname(__DIR__) . '/uploads/';
}

function register_pending_sweep(): void
{
    $dir = register_uploads_dir() . REGISTER_PENDING_DIR . '/';
    foreach (glob($dir . '*') ?: [] as $file) {
        if (is_file($file) && filemtime($file) < time() - 2 * REGISTER_PENDING_SECONDS) {
            @unlink($file);
        }
    }
}

/** Drops the waiting registration, and its ID photo unless it was just moved into place. */
function register_pending_clear(bool $delete_file = true): void
{
    $p = $_SESSION['reg_pending'] ?? null;
    unset($_SESSION['reg_pending']);
    if ($delete_file && is_array($p) && !empty($p['id_document_path'])) {
        @unlink(register_uploads_dir() . $p['id_document_path']);
    }
}

/** The waiting registration, or null when there is none or it is too old. */
function register_pending_get(): ?array
{
    $p = $_SESSION['reg_pending'] ?? null;
    if (!is_array($p)) {
        return null;
    }
    if (time() - (int) $p['since'] > REGISTER_PENDING_SECONDS) {
        register_pending_clear();
        return null;
    }
    return $p;
}

/** Keeps a validated registration until its email code is confirmed. A newer one replaces the old. */
function register_pending_store(array $data): void
{
    register_pending_clear();
    $data['since'] = time();
    $_SESSION['reg_pending'] = $data;
}

/**
 * Whether the username or email is free. A rejected registration does not keep its email: the same email registering
 * again takes over that row (reuse_id) and goes back in the queue, so the person need not wait for the data retention
 * job to delete it. A rejected row matched only by username still blocks, since that may be someone else's.
 *
 * @return array{error: ?string, reuse_id: ?int}
 */
function register_conflict(PDO $pdo, string $username, string $email, int $except_id = 0): array
{
    $stmt = $pdo->prepare('SELECT id, username, email, verification_status FROM resident_records WHERE (username = ? OR email = ?) AND id <> ?');
    $stmt->execute([$username, $email, $except_id]);
    $rows = $stmt->fetchAll();

    $reuse_id = null;
    foreach ($rows as $row) {
        if ($row['verification_status'] === VERIFICATION_REJECTED && $row['username'] !== null
            && strcasecmp((string) $row['email'], $email) === 0) {
            $reuse_id = (int) $row['id'];
        }
    }
    foreach ($rows as $row) {
        if ((int) $row['id'] === $reuse_id) {
            continue;
        }
        return ['error' => strcasecmp((string) $row['username'], $username) === 0
            ? 'That username is already taken.' : 'That email is already registered.', 'reuse_id' => null];
    }
    return ['error' => null, 'reuse_id' => $reuse_id];
}

/**
 * Creates the account. $r: firstname, midname, lastname, email, contact_no, username, pw_hash, id_document_type,
 * id_document_path (relative to uploads/), optional id_screening (result of screen_id_document()).
 *
 * @return array{ok: bool, id?: int, error?: string}
 */
function register_create(PDO $pdo, array $r, bool $email_verified): array
{
    $conflict = register_conflict($pdo, $r['username'], $r['email']);
    if ($conflict['error'] !== null) {
        return ['ok' => false, 'error' => $conflict['error']];
    }
    if ($conflict['reuse_id'] !== null) {
        return register_again($pdo, $conflict['reuse_id'], $r, $email_verified);
    }

    try {
        $pdo->prepare(
            'INSERT INTO resident_records
                (firstname, midname, lastname, email, contact_no, username, password,
                 id_document_type, id_document_path,
                 verification_status, email_verified_at, consent_version, consent_at, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, IF(? = 1, NOW(), NULL), ?, NOW(), NOW())'
        )->execute([
            $r['firstname'], $r['midname'], $r['lastname'], $r['email'], $r['contact_no'], $r['username'],
            $r['pw_hash'], $r['id_document_type'], $r['id_document_path'],
            VERIFICATION_PENDING, $email_verified ? 1 : 0, POLICY_VERSION,
        ]);
    } catch (PDOException $e) {
        error_log('Resident registration failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Registration failed. Please try again.'];
    }

    $id = (int) $pdo->lastInsertId();
    id_screening_save($pdo, $id, $r['id_screening'] ?? null);
    log_resident_activity($id, 'Registered and agreed to the Terms of Service and Privacy Policy (version ' . POLICY_VERSION . ')');
    error_log('New resident registration (pending verification): username=' . $r['username'] . ', resident_records.id=' . $id);
    return ['ok' => true, 'id' => $id];
}

/**
 * The same email registering again after a rejection: the rejected row is overwritten and goes back to Pending. The old
 * ID photo and its screening result are deleted, since only the new one is reviewed.
 *
 * @return array{ok: bool, id?: int, error?: string}
 */
function register_again(PDO $pdo, int $id, array $r, bool $email_verified): array
{
    $old = $pdo->prepare('SELECT id_document_path FROM resident_records WHERE id = ? AND verification_status = ?');
    $old->execute([$id, VERIFICATION_REJECTED]);
    $old_path = $old->fetchColumn();

    try {
        $pdo->beginTransaction();
        id_screening_erase($pdo, $id);
        $upd = $pdo->prepare(
            'UPDATE resident_records
             SET firstname = ?, midname = ?, lastname = ?, email = ?, contact_no = ?, username = ?, password = ?,
                 id_document_type = ?, id_document_path = ?, verification_status = ?, verified_by = NULL, verified_date = NULL,
                 rejection_reason = NULL, email_verified_at = IF(? = 1, NOW(), NULL), consent_version = ?, consent_at = NOW(),
                 date_modified = NOW()
             WHERE id = ? AND verification_status = ?'
        );
        $upd->execute([
            $r['firstname'], $r['midname'], $r['lastname'], $r['email'], $r['contact_no'], $r['username'], $r['pw_hash'],
            $r['id_document_type'], $r['id_document_path'], VERIFICATION_PENDING, $email_verified ? 1 : 0, POLICY_VERSION,
            $id, VERIFICATION_REJECTED,
        ]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That email is already registered.'];
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Resident re-registration failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Registration failed. Please try again.'];
    }

    if ($old_path && $old_path !== $r['id_document_path'] && str_starts_with((string) $old_path, 'id-verification/') && !str_contains((string) $old_path, '..')) {
        @unlink(register_uploads_dir() . $old_path);
    }
    id_screening_save($pdo, $id, $r['id_screening'] ?? null);
    log_resident_activity($id, 'Registered again after a rejected registration and agreed to the Terms of Service and Privacy Policy (version ' . POLICY_VERSION . ')');
    error_log('Resident re-registration (pending verification): username=' . $r['username'] . ', resident_records.id=' . $id);
    return ['ok' => true, 'id' => $id];
}

/** A 10-character temporary password that passes input_password_error(), without look-alike characters (0/O, 1/l/I). */
function walkin_temp_password(): string
{
    $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '#$%&*+?'];
    $chars = [];
    foreach ($sets as $set) {
        $chars[] = $set[random_int(0, strlen($set) - 1)];
    }
    $all = implode('', $sets);
    while (count($chars) < 10) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/** Census records with the same name and no portal account yet, for the walk-in to attach the account to. */
function walkin_candidates(PDO $pdo, string $firstname, string $lastname): array
{
    $stmt = $pdo->prepare(
        "SELECT id, firstname, midname, lastname, dob, sitio FROM resident_records
         WHERE firstname = ? AND lastname = ? AND username IS NULL AND archive IS NULL AND residency_status = 'Active'
         ORDER BY id LIMIT 10"
    );
    $stmt->execute([$firstname, $lastname]);
    return $stmt->fetchAll();
}

/**
 * A resident registered in person (G7). The Secretary has seen the ID, so the account starts Verified (no queue) and the
 * temporary password must be replaced at first login (resident_records.must_change_password). The email is not confirmed
 * by a code: it stays unverified until the resident's first login code arrives there.
 * $r: firstname, midname, lastname, email, contact_no, username, id_document_type, temp_password, staff_id, and
 * optionally link_id: an existing record with no account (see walkin_candidates()) that receives the account instead of a new row,
 * guardian (who agreed for a child), new_record (dob, gender, household_id, sitio: creates the person's record and the account
 * together, for someone met during field work who is not on file) and context (extra words for the Audit Trail, e.g. "during field work").
 *
 * @return array{ok: bool, id?: int, error?: string}
 */
function walkin_register_create(PDO $pdo, array $r): array
{
    $link_id = (int) ($r['link_id'] ?? 0);
    $conflict = register_conflict($pdo, $r['username'], $r['email'], $link_id);
    if ($conflict['error'] !== null) {
        return ['ok' => false, 'error' => $conflict['error']];
    }
    if ($conflict['reuse_id'] !== null) {
        // A rejected online registration holds this email. Staff have now checked the ID in person, so that row gives up
        // the email (the retention job still deletes it later). Its username stays taken until then.
        $held = $pdo->prepare('SELECT username FROM resident_records WHERE id = ?');
        $held->execute([$conflict['reuse_id']]);
        if (strcasecmp((string) $held->fetchColumn(), $r['username']) === 0) {
            return ['ok' => false, 'error' => 'That username is still held by a rejected online registration. Choose another username.'];
        }
        $pdo->prepare('UPDATE resident_records SET email = NULL, date_modified = NOW() WHERE id = ? AND verification_status = ?')
            ->execute([$conflict['reuse_id'], VERIFICATION_REJECTED]);
        log_activity($r['staff_id'], "Released the email of rejected resident registration #{$conflict['reuse_id']} for an in-person registration");
    }

    if ($link_id > 0) {
        try {
            $upd = $pdo->prepare(
                "UPDATE resident_records
                 SET email = ?, contact_no = ?, username = ?, password = ?, must_change_password = 1, id_document_type = ?,
                     verification_status = ?, verified_by = ?, verified_date = NOW(), consent_version = ?, consent_at = NOW(),
                     guardian_consent_name = ?, date_modified = NOW()
                 WHERE id = ? AND username IS NULL AND archive IS NULL AND residency_status = 'Active'"
            );
            $upd->execute([
                $r['email'], $r['contact_no'], $r['username'], hash_password($r['temp_password']), $r['id_document_type'],
                VERIFICATION_VERIFIED, $r['staff_id'], POLICY_VERSION, ($r['guardian'] ?? null) ?: null, $link_id,
            ]);
        } catch (PDOException $e) {
            error_log('Walk-in account link failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Registration failed. Has the walk-in migration been run (scripts/migrations/migrate-resident-walkin.php)?'];
        }
        if ($upd->rowCount() === 0) {
            return ['ok' => false, 'error' => 'That record already has an account or is no longer available. Choose again.'];
        }
        log_activity($r['staff_id'], "Registered a portal account in person for existing resident record #$link_id" . (!empty($r['context']) ? ' ' . $r['context'] : '') . (!empty($r['guardian']) ? " with a guardian's consent" : '') . ' (ID checked: ' . $r['id_document_type'] . ', temporary password issued)');
        return ['ok' => true, 'id' => $link_id];
    }

    if (!empty($r['new_record'])) {
        $n = $r['new_record'];
        try {
            $pdo->prepare(
                'INSERT INTO resident_records
                    (firstname, midname, lastname, dob, gender, household_id, sitio, email, contact_no, username, password, must_change_password,
                     id_document_type, verification_status, verified_by, verified_date, consent_version, consent_at, guardian_consent_name, date_added)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW(), ?, NOW(), ?, NOW())'
            )->execute([
                $r['firstname'], $r['midname'], $r['lastname'], $n['dob'], $n['gender'], $n['household_id'], $n['sitio'] ?: null,
                $r['email'], $r['contact_no'], $r['username'], hash_password($r['temp_password']), $r['id_document_type'],
                VERIFICATION_VERIFIED, $r['staff_id'], POLICY_VERSION, ($r['guardian'] ?? null) ?: null,
            ]);
        } catch (PDOException $e) {
            error_log('Census new resident and account failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Registration failed. Has the walk-in migration been run (scripts/migrations/migrate-resident-walkin.php)?'];
        }
        $id = (int) $pdo->lastInsertId();
        log_activity($r['staff_id'], "Added resident #$id and registered a portal account in person" . (!empty($r['context']) ? ' ' . $r['context'] : '') . (!empty($r['guardian']) ? " with a guardian's consent" : '') . ' (ID checked: ' . $r['id_document_type'] . ', temporary password issued)');
        return ['ok' => true, 'id' => $id];
    }

    try {
        $pdo->prepare(
            'INSERT INTO resident_records
                (firstname, midname, lastname, email, contact_no, username, password, must_change_password,
                 id_document_type, verification_status, verified_by, verified_date, consent_version, consent_at, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW(), ?, NOW(), NOW())'
        )->execute([
            $r['firstname'], $r['midname'], $r['lastname'], $r['email'], $r['contact_no'], $r['username'],
            hash_password($r['temp_password']), $r['id_document_type'], VERIFICATION_VERIFIED, $r['staff_id'], POLICY_VERSION,
        ]);
    } catch (PDOException $e) {
        error_log('Walk-in registration failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Registration failed. Has the walk-in migration been run (scripts/migrations/migrate-resident-walkin.php)?'];
    }

    $id = (int) $pdo->lastInsertId();
    log_activity($r['staff_id'], "Registered resident #$id in person (ID checked: " . $r['id_document_type'] . ', temporary password issued)');
    return ['ok' => true, 'id' => $id];
}

/** Sends the confirmation code for the waiting registration. @return array{ok: bool, error?: string, resend_in?: int, message?: string} */
function register_pending_send_code(PDO $pdo): array
{
    $p = register_pending_get();
    if (!$p) {
        return ['ok' => false, 'restart' => true, 'error' => 'Your registration expired. Please fill in the form again.'];
    }
    $res = otp_issue($pdo, 'register', otp_register_key($p['email']), null, null, 'email', $p['email']);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error'], 'resend_in' => $res['retry_after'] ?? 0];
    }
    return ['ok' => true, 'resend_in' => OTP_RESEND_SECONDS,
            'message' => 'We emailed a new 6-digit code to ' . otp_mask_email($p['email']) . '.'];
}

/** Checks the code and, if right, creates the account. @return array{ok: bool, error?: string, expired?: bool, restart?: bool, redirect?: string} */
function register_pending_confirm(PDO $pdo, string $code): array
{
    $p = register_pending_get();
    if (!$p) {
        return ['ok' => false, 'restart' => true, 'error' => 'Your registration expired. Please fill in the form again.'];
    }
    $res = otp_check($pdo, 'register', otp_register_key($p['email']), $code);
    if (!$res['ok']) {
        return $res;
    }

    $final = 'id-verification/' . basename($p['id_document_path']);
    if (!@rename(register_uploads_dir() . $p['id_document_path'], register_uploads_dir() . $final)) {
        register_pending_clear();
        return ['ok' => false, 'restart' => true, 'error' => 'We could not save your ID file. Please fill in the form again.'];
    }
    $p['id_document_path'] = $final;

    $created = register_create($pdo, $p, true);
    if (!$created['ok']) {
        @unlink(register_uploads_dir() . $final);
        register_pending_clear(false);
        return ['ok' => false, 'restart' => true, 'error' => $created['error'] . ' Please fill in the form again.'];
    }
    register_pending_clear(false);
    return ['ok' => true, 'redirect' => BASE_URL . '/modules/resident/register.php?success=1'];
}
