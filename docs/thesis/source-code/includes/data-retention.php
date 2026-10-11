<?php

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/activity-logger.php';
require_once __DIR__ . '/document-requests.php';
require_once __DIR__ . '/system-actor.php';

const RETENTION_RUN_INTERVAL_HOURS = 24;
const RETENTION_CHECK_THROTTLE_SECONDS = 600;
const RETENTION_LOCK_NAME = 'barangay_rms_data_retention';
const RETENTION_RUN_LOG_PREFIX = 'Data retention run';

function retention_rule_catalog(): array
{
    return [
        'docreq_unissued' => [

            'label'  => 'Unpaid, cancelled or rejected document requests',
            'from'   => 'the cancellation date, or the filing date if never paid',
            'default_days' => 30, 'min_days' => 7, 'max_days' => 365,
            'short'  => 'unissued document requests deleted',
            'data'   => 'Document requests that were never issued: online requests never paid or cancelled before paying, and older requests that were rejected',
            'starts' => 'after the request was cancelled, or after it was filed if it was never paid',
            'action' => 'Deleted entirely.',
            'kept'   => 'Only the activity-log entries recording that it was filed and rejected. If a fee was already paid, the request is kept like a released one (next row) so the payment stays on record.',
        ],
        'docreq_released' => [
            'label'  => 'Issued document requests (printing window)',
            'from'   => 'the issue date',
            'default_days' => 30, 'min_days' => 7, 'max_days' => 365,
            'short'  => 'issued document requests erased',
            'data'   => 'Personal details on an issued (or later revoked) document request: date and place of birth, address, sex, civil status, email, contact number, the Barangay ID\'s photo link and emergency contact, the purpose as written, and the payment link',
            'starts' => 'after the document was issued',
            'action' => 'Erased. No more copies can be printed after this point. Request a new one if you need the document again.',
            'kept'   => 'Reference code, document type, the name it was issued to, issue date, the purpose category, its printed copies\' numbers, and fee/payment status, so every copy\'s QR code can still be verified and the barangay\'s revenue records stay complete.',
        ],
        'resident_rejected' => [
            'label'  => 'Rejected registrations',
            'from'   => 'the rejection date',
            'default_days' => 30, 'min_days' => 7, 'max_days' => 365,
            'short'  => 'rejected registrations deleted',
            'data'   => 'Rejected portal registrations (the account, its ID photo and location)',
            'starts' => 'after the registration was rejected',
            'action' => 'Deleted entirely, which also frees the username and email to register again.',
            'kept'   => 'Only the activity-log entry recording the decision.',
        ],
        'resident_id_evidence' => [
            'label'  => 'ID photos & registration locations',
            'from'   => 'the approval/rejection decision',
            'default_days' => 30, 'min_days' => 7, 'max_days' => 365,
            'short'  => 'ID photos/locations erased',
            'data'   => 'The government ID photo and the device location captured when you registered',
            'starts' => 'after your registration was approved',
            'action' => 'Permanently deleted (the photo file and the coordinates).',
            'kept'   => 'Which type of ID you used, who reviewed your registration, and when.',
        ],
        'survey_reviewed' => [
            'label'  => 'Reviewed census submissions',
            'from'   => 'the review date',
            'default_days' => 30, 'min_days' => 7, 'max_days' => 365,
            'short'  => 'reviewed census submissions deleted',
            'data'   => 'Census submissions (online, BHW-assisted, or a household member reporting another member), including any ID photo attached to one',
            'starts' => 'after barangay staff reviewed them',
            'action' => 'Deleted. An attached ID photo is deleted as soon as staff review the submission.',
            'kept'   => 'Approved answers are already part of your resident record, which is an official census record and is kept, together with the ID photo if staff approved it for your Barangay ID.',
        ],
        'court_unapproved' => [

            'label'  => 'Unpaid court reservations',
            'from'   => 'the reserved date',
            'default_days' => 30, 'min_days' => 7, 'max_days' => 365,
            'short'  => 'unpaid court reservations deleted',
            'data'   => 'Court reservations that expired without payment, or were cancelled or rejected before any payment',
            'starts' => 'after the reserved date',
            'action' => 'Deleted.',
            'kept'   => 'Confirmed reservations, and any reservation with a payment (including cancelled and refunded ones), are kept for the barangay\'s revenue records.',
        ],
        'sms_log' => [
            'label'  => 'SMS notification log',
            'from'   => 'the date sent',
            'default_days' => 90, 'min_days' => 30, 'max_days' => 365,
            'short'  => 'SMS log entries deleted',
            'data'   => 'Copies of SMS notifications sent to your mobile number',
            'starts' => 'after they were sent',
            'action' => 'Deleted.',
            'kept'   => 'Nothing.',
        ],
        'email_log' => [
            'label'  => 'Email log',
            'from'   => 'the date queued',
            'default_days' => 90, 'min_days' => 30, 'max_days' => 365,
            'short'  => 'email log entries deleted',
            'data'   => 'The record of emails sent to your email address (payment acknowledgements): the address used, subject, and whether delivery succeeded',
            'starts' => 'after the email was queued',
            'action' => 'Deleted.',
            'kept'   => 'The payment itself stays in the barangay\'s revenue records, and you can still view and print its acknowledgement in the portal.',
        ],
        'otp_codes' => [
            'label'  => 'Login and email-confirmation codes',
            'from'   => 'the date sent',
            'default_days' => 1, 'min_days' => 1, 'max_days' => 7,
            'short'  => 'login/confirmation code records deleted',
            'data'   => 'Records of the one-time codes sent to your email or mobile number to log in or to confirm your email (the address or number used and the time; the code itself is never stored readable)',
            'starts' => 'after the code was sent',
            'action' => 'Deleted.',
            'kept'   => 'Nothing.',
        ],
        'trusted_devices' => [
            'label'  => 'Remembered devices',
            'from'   => 'the date it expired or was signed out',
            'default_days' => 1, 'min_days' => 1, 'max_days' => 30,
            'short'  => 'expired remembered-device records deleted',
            'data'   => 'Browsers you chose to remember (the browser and device type, and when it was last used)',
            'starts' => 'after the 30-day remember period ended or the device was signed out',
            'action' => 'Deleted.',
            'kept'   => 'Nothing.',
        ],
        'security_attempts' => [
            'label'  => 'Failed login / document-lookup attempts',
            'from'   => 'the attempt',
            'default_days' => 7, 'min_days' => 1, 'max_days' => 30,
            'short'  => 'failed login/lookup attempts deleted',
            'data'   => 'Records of failed login and document-lookup attempts (username and IP address)',
            'starts' => 'after the attempt',
            'action' => 'Deleted.',
            'kept'   => 'Nothing.',
        ],
    ];
}

function retention_setting_key(string $rule): string
{
    return 'retention_days_' . $rule;
}

function retention_set_overrides(array $days_by_rule): void
{
    $GLOBALS['__retention_overrides'] = $days_by_rule;
}

function retention_days(string $rule, ?PDO $pdo = null): int
{
    $meta = retention_rule_catalog()[$rule];
    $val = $GLOBALS['__retention_overrides'][$rule] ?? null;

    if ($val === null) {
        static $stored = [];
        $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
        if ($pdo instanceof PDO) {
            $id = spl_object_id($pdo);
            if (!isset($stored[$id])) {
                $stored[$id] = [];
                try {
                    $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM barangay_settings WHERE setting_key LIKE ?');
                    $stmt->execute(['retention\_days\_%']);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $stored[$id][$row['setting_key']] = $row['setting_value'];
                    }
                } catch (Throwable $e) {
                    error_log('retention_days: could not read barangay_settings: ' . $e->getMessage());
                }
            }
            $val = $stored[$id][retention_setting_key($rule)] ?? null;
        }
    }

    $days = is_numeric($val) ? (int) $val : $meta['default_days'];
    return max($meta['min_days'], min($meta['max_days'], $days));
}

function retention_rules(?PDO $pdo = null): array
{
    $rules = retention_rule_catalog();
    foreach ($rules as $key => &$rule) {
        $rule['days'] = retention_days($key, $pdo);
    }
    return $rules;
}

function docreq_retention_days(): int
{
    return retention_days('docreq_released');
}

function retention_kept_records(): array
{
    return [
        'Resident and household census records'            => 'official records of the Barangay as a local government unit; corrected or marked inactive (e.g. moved out, deceased) rather than deleted.',
        'Blotter records'                                  => 'legal records that may be needed as evidence.',
        'Revenue transactions'                             => 'government financial and audit requirements.',
        'Barangay employee records'                        => 'public office records.',
        'The activity log (audit trail)'                   => 'accountability: it records who did what and when, but by record number only, without your personal details.',
    ];
}

function retention_enabled(): bool
{
    global $env;
    $val = strtolower(trim((string) ($env['DATA_RETENTION_ENABLED'] ?? '')));
    return !in_array($val, ['0', 'false', 'off', 'no'], true);
}

function docreq_download_expires_at(array $r): ?int
{
    if (($r['status_name'] ?? null) !== DOCREQ_STATUS_COMPLETED) {
        return null;
    }
    $released = docreq_issued_on($r);
    return $released ? strtotime((string) $released) + docreq_retention_days() * 86400 : null;
}

function docreq_is_expired(array $r): bool
{
    $expires = docreq_download_expires_at($r);
    return $expires !== null && $expires <= time();
}

function maybe_run_data_retention(PDO $pdo): void
{
    if (!retention_enabled()) {
        return;
    }
    $checked_at = $_SESSION['retention_checked_at'] ?? 0;
    if ((time() - $checked_at) < RETENTION_CHECK_THROTTLE_SECONDS) {
        return;
    }
    $_SESSION['retention_checked_at'] = time();

    run_data_retention($pdo, "a staff member's session");
}

function run_data_retention(PDO $pdo, string $trigger, bool $dry_run = false, ?string $uploads_dir = null, bool $force = false): array
{

    if (!$dry_run && !retention_enabled()) {
        return ['ran' => false, 'ok' => true, 'reason' => 'Data retention is off (DATA_RETENTION_ENABLED=0 in .env).'];
    }

    $uploads_dir = rtrim($uploads_dir ?? dirname(__DIR__) . '/uploads', '/\\');
    $locked = false;

    try {
        $actor = $dry_run ? 0 : system_actor_user_id($pdo);
        if ($actor === null) {
            return ['ran' => false, 'ok' => false, 'reason' => 'Could not find or create the System account (see the PHP error log).'];
        }

        if (!$force && !$dry_run) {
            $stmt = $pdo->prepare('SELECT MAX(log_date) FROM user_logs WHERE user_id = ? AND description LIKE ?');
            $stmt->execute([$actor, RETENTION_RUN_LOG_PREFIX . '%']);
            $last = $stmt->fetchColumn();
            if ($last && strtotime((string) $last) > time() - RETENTION_RUN_INTERVAL_HOURS * 3600) {
                return ['ran' => false, 'ok' => true, 'reason' => 'Not due yet (last run ' . $last . ').'];
            }
        }

        if (!$dry_run) {
            $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
            $lock->execute([RETENTION_LOCK_NAME]);
            $locked = (int) $lock->fetchColumn() === 1;
            if (!$locked) {
                return ['ran' => false, 'ok' => true, 'reason' => 'Another retention run is in progress.'];
            }
        }

        $counts = [];
        foreach (array_keys(retention_rule_catalog()) as $key) {
            $counts[$key] = ('retention_rule_' . $key)($pdo, $actor, $uploads_dir, $dry_run);
        }

        if (!$dry_run) {
            $parts = [];
            foreach ($counts as $key => $n) {
                if ($n > 0) {
                    $parts[] = $n . ' ' . retention_rule_catalog()[$key]['short'];
                }
            }
            log_activity(
                $actor,
                RETENTION_RUN_LOG_PREFIX . " (triggered by {$trigger}): " . ($parts ? implode('; ', $parts) : 'nothing was due') . '.',
                $pdo
            );
        }

        return ['ran' => true, 'ok' => true, 'counts' => $counts];
    } catch (Throwable $e) {
        error_log('Data retention run failed: ' . $e->getMessage());
        return ['ran' => true, 'ok' => false, 'reason' => $e->getMessage()];
    } finally {
        if ($locked) {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([RETENTION_LOCK_NAME]);
        }
    }
}

function retention_apply(PDO $pdo, int $actor, callable $change, string $log_message): bool
{
    $pdo->beginTransaction();
    try {
        $affected = $change();
        if ($affected < 1) {
            $pdo->rollBack();
            return false;
        }
        if (!log_activity($actor, $log_message, $pdo)) {
            throw new RuntimeException('audit log write failed');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Data retention: rolled back "' . $log_message . '": ' . $e->getMessage());
        return false;
    }
}

function retention_unlink_id_file(string $uploads_dir, ?string $relative_path): void
{
    if (!$relative_path || strpos($relative_path, '..') !== false || strpos($relative_path, 'id-verification/') !== 0) {
        return;
    }
    $full = $uploads_dir . '/' . $relative_path;
    if (is_file($full) && !@unlink($full)) {
        error_log('Data retention: could not delete ' . $full);
    }
}

function retention_each(PDO $pdo, string $select, array $params, bool $dry_run, callable $each): int
{
    $stmt = $pdo->prepare($select);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($dry_run) {
        return count($rows);
    }
    $done = 0;
    foreach ($rows as $row) {
        if ($each($row)) {
            $done++;
        }
    }
    return $done;
}

function retention_rule_docreq_unissued(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    $days = retention_days('docreq_unissued', $pdo);
    return retention_each($pdo,
        'SELECT dr.id, dr.ref_code FROM document_request dr
         JOIN document_request_status s ON s.id = dr.docreq_status
         WHERE ((dr.archive IS NOT NULL AND dr.archive < NOW() - INTERVAL ? DAY)
                OR (dr.archive IS NULL AND s.status_name = ? AND dr.date_added < NOW() - INTERVAL ? DAY))
           AND s.status_name NOT IN (?, ?)
           AND NOT EXISTS (SELECT 1 FROM transactions t WHERE t.docreq_id = dr.id)',
        [$days, DOCREQ_STATUS_AWAITING_PAYMENT, $days, DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_REVOKED], $dry_run,
        function (array $r) use ($pdo, $actor, $days): bool {
            return retention_apply($pdo, $actor,
                function () use ($pdo, $r): int {

                    $d = $pdo->prepare(
                        'DELETE FROM document_request WHERE id = ?
                           AND (archive IS NOT NULL OR docreq_status = ?)
                           AND docreq_status NOT IN (?, ?)
                           AND NOT EXISTS (SELECT 1 FROM transactions t WHERE t.docreq_id = ?)'
                    );
                    $d->execute([
                        $r['id'], docreq_status_id($pdo, DOCREQ_STATUS_AWAITING_PAYMENT),
                        docreq_status_id($pdo, DOCREQ_STATUS_COMPLETED), docreq_status_id($pdo, DOCREQ_STATUS_REVOKED), $r['id'],
                    ]);
                    return $d->rowCount();
                },
                "Data retention: deleted unissued document request {$r['ref_code']} (#{$r['id']}), {$days} days after it was cancelled or left unpaid."
            );
        }
    );
}

function retention_rule_docreq_released(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    $days = retention_days('docreq_released', $pdo);

    return retention_each($pdo,
        'SELECT dr.id, dr.ref_code FROM document_request dr
         JOIN document_request_status s ON s.id = dr.docreq_status
         WHERE ((s.status_name IN (?, ?) AND COALESCE(dr.issued_at, dr.date_modified, dr.date_added) < NOW() - INTERVAL ? DAY)
                OR (dr.archive IS NOT NULL AND dr.archive < NOW() - INTERVAL ? DAY))
           AND (dr.dob IS NOT NULL OR dr.pob_city IS NOT NULL OR dr.pob_province IS NOT NULL OR dr.email IS NOT NULL OR dr.contactno IS NOT NULL
                OR dr.docreq_purpose IS NOT NULL OR dr.paymongo_checkout_url IS NOT NULL
                OR dr.address IS NOT NULL OR dr.sex IS NOT NULL OR dr.civil_status IS NOT NULL OR dr.photo_path IS NOT NULL
                OR dr.emergency_name IS NOT NULL OR dr.emergency_contact IS NOT NULL)',
        [DOCREQ_STATUS_COMPLETED, DOCREQ_STATUS_REVOKED, $days, $days], $dry_run,
        function (array $r) use ($pdo, $actor, $days): bool {
            return retention_apply($pdo, $actor,
                function () use ($pdo, $r): int {

                    $u = $pdo->prepare(
                        'UPDATE document_request
                         SET dob = NULL, pob_city = NULL, pob_province = NULL, email = NULL, contactno = NULL,
                             docreq_purpose = NULL, paymongo_checkout_url = NULL,
                             address = NULL, sex = NULL, civil_status = NULL, emergency_name = NULL, emergency_contact = NULL,
                             photo_path = NULL
                         WHERE id = ?'
                    );
                    $u->execute([$r['id']]);
                    return $u->rowCount();
                },
                "Data retention: erased personal details of document request {$r['ref_code']} (#{$r['id']}), {$days} days after it was issued."
            );
        }
    );
}

function retention_rule_resident_rejected(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    $days = retention_days('resident_rejected', $pdo);

    return retention_each($pdo,
        'SELECT r.id, r.id_document_path FROM resident_records r
         WHERE r.verification_status = ? AND r.username IS NOT NULL
           AND r.verified_date IS NOT NULL AND r.verified_date < NOW() - INTERVAL ? DAY
           AND NOT EXISTS (SELECT 1 FROM document_request x WHERE x.resident_id = r.id)
           AND NOT EXISTS (SELECT 1 FROM court_reservations x WHERE x.resident_id = r.id)
           AND NOT EXISTS (SELECT 1 FROM survey_submissions x WHERE x.resident_id = r.id OR x.submitted_by_resident_id = r.id)',
        [VERIFICATION_REJECTED, $days], $dry_run,
        function (array $r) use ($pdo, $actor, $days, $uploads_dir): bool {
            $ok = retention_apply($pdo, $actor,
                function () use ($pdo, $r): int {
                    $d = $pdo->prepare('DELETE FROM resident_records WHERE id = ? AND verification_status = ?');
                    $d->execute([$r['id'], VERIFICATION_REJECTED]);
                    return $d->rowCount();
                },
                "Data retention: deleted rejected registration of resident #{$r['id']} (account, ID photo, location), {$days} days after rejection."
            );
            if ($ok) {
                retention_unlink_id_file($uploads_dir, $r['id_document_path']);
            }
            return $ok;
        }
    );
}

function retention_rule_resident_id_evidence(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    $days = retention_days('resident_id_evidence', $pdo);
    return retention_each($pdo,
        'SELECT id, id_document_path FROM resident_records
         WHERE verification_status IN (?, ?)
           AND verified_date IS NOT NULL AND verified_date < NOW() - INTERVAL ? DAY
           AND (id_document_path IS NOT NULL OR gps_lat IS NOT NULL OR gps_lng IS NOT NULL)',
        [VERIFICATION_VERIFIED, VERIFICATION_REJECTED, $days], $dry_run,
        function (array $r) use ($pdo, $actor, $days, $uploads_dir): bool {
            $ok = retention_apply($pdo, $actor,
                function () use ($pdo, $r): int {
                    $u = $pdo->prepare('UPDATE resident_records SET id_document_path = NULL, gps_lat = NULL, gps_lng = NULL, gps_accuracy_m = NULL WHERE id = ?');
                    $u->execute([$r['id']]);
                    return $u->rowCount();
                },
                "Data retention: erased government ID photo and registration location of resident #{$r['id']}, {$days} days after the verification decision."
            );
            if ($ok) {
                retention_unlink_id_file($uploads_dir, $r['id_document_path']);
            }
            return $ok;
        }
    );
}

function retention_rule_survey_reviewed(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    $days = retention_days('survey_reviewed', $pdo);
    return retention_each($pdo,
        'SELECT id, submitted_data FROM survey_submissions
         WHERE verification_status IN (?, ?)
           AND verified_date IS NOT NULL AND verified_date < NOW() - INTERVAL ? DAY',
        [SURVEY_STATUS_VERIFIED, SURVEY_STATUS_REJECTED, $days], $dry_run,
        function (array $r) use ($pdo, $actor, $days, $uploads_dir): bool {
            return retention_apply($pdo, $actor,
                function () use ($pdo, $r, $uploads_dir): int {
                    $d = $pdo->prepare('DELETE FROM survey_submissions WHERE id = ?');
                    $d->execute([$r['id']]);

                    $photo = (json_decode((string) $r['submitted_data'], true) ?: [])['_photo'] ?? null;
                    if (is_string($photo) && str_starts_with($photo, 'survey-photos/') && !str_contains($photo, '..')) {
                        @unlink(rtrim($uploads_dir, '/\\') . '/' . $photo);
                    }
                    return $d->rowCount();
                },
                "Data retention: deleted reviewed census submission #{$r['id']}, {$days} days after review."
            );
        }
    );
}

function retention_rule_court_unapproved(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    $days = retention_days('court_unapproved', $pdo);
    return retention_each($pdo,
        'SELECT cr.id, cr.ref_code FROM court_reservations cr
         WHERE cr.status IN (?, ?, ?) AND cr.time_end < NOW() - INTERVAL ? DAY
           AND NOT EXISTS (SELECT 1 FROM court_reservation_transactions t WHERE t.reservation_id = cr.id)',
        [COURT_STATUS_REJECTED, COURT_STATUS_EXPIRED, COURT_STATUS_CANCELLED, $days], $dry_run,
        function (array $r) use ($pdo, $actor, $days): bool {
            $ref = $r['ref_code'] ? $r['ref_code'] . ' ' : '';
            return retention_apply($pdo, $actor,
                function () use ($pdo, $r): int {
                    $d = $pdo->prepare(
                        'DELETE FROM court_reservations WHERE id = ?
                           AND NOT EXISTS (SELECT 1 FROM court_reservation_transactions t WHERE t.reservation_id = ?)'
                    );
                    $d->execute([$r['id'], $r['id']]);
                    return $d->rowCount();
                },
                "Data retention: deleted unpaid court reservation {$ref}(#{$r['id']}), {$days} days after the reserved date."
            );
        }
    );
}

function retention_bulk_delete(PDO $pdo, int $actor, bool $dry_run, array $statements, int $days, string $what): int
{
    $total = 0;
    foreach ($statements as $count_sql => $delete_sql) {
        $stmt = $pdo->prepare($dry_run ? $count_sql : $delete_sql);
        $stmt->execute([$days]);
        $total += $dry_run ? (int) $stmt->fetchColumn() : $stmt->rowCount();
    }
    if (!$dry_run && $total > 0) {
        log_activity($actor, "Data retention: deleted {$total} {$what} older than {$days} days.", $pdo);
    }
    return $total;
}
function retention_rule_sms_log(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    return retention_bulk_delete($pdo, $actor, $dry_run, [
            'SELECT COUNT(*) FROM sms_log WHERE date_sent < NOW() - INTERVAL ? DAY'
                => 'DELETE FROM sms_log WHERE date_sent < NOW() - INTERVAL ? DAY',
        ],
        retention_days('sms_log', $pdo), 'SMS log entr(ies)');
}

function retention_rule_email_log(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    return retention_bulk_delete($pdo, $actor, $dry_run, [
            'SELECT COUNT(*) FROM email_log WHERE date_added < NOW() - INTERVAL ? DAY'
                => 'DELETE FROM email_log WHERE date_added < NOW() - INTERVAL ? DAY',
        ],
        retention_days('email_log', $pdo), 'email log entr(ies)');
}

function retention_rule_otp_codes(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    return retention_bulk_delete($pdo, $actor, $dry_run, [
            'SELECT COUNT(*) FROM otp_codes WHERE date_added < NOW() - INTERVAL ? DAY'
                => 'DELETE FROM otp_codes WHERE date_added < NOW() - INTERVAL ? DAY',
        ],
        retention_days('otp_codes', $pdo), 'login/confirmation code record(s)');
}

function retention_rule_trusted_devices(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    return retention_bulk_delete($pdo, $actor, $dry_run, [
            'SELECT COUNT(*) FROM trusted_devices WHERE expires_at < NOW() - INTERVAL ? DAY'
                => 'DELETE FROM trusted_devices WHERE expires_at < NOW() - INTERVAL ? DAY',
        ],
        retention_days('trusted_devices', $pdo), 'expired remembered-device record(s)');
}

function retention_rule_security_attempts(PDO $pdo, int $actor, string $uploads_dir, bool $dry_run): int
{
    return retention_bulk_delete($pdo, $actor, $dry_run,
        [
            'SELECT COUNT(*) FROM login_attempts WHERE attempt_time < NOW() - INTERVAL ? DAY'
                => 'DELETE FROM login_attempts WHERE attempt_time < NOW() - INTERVAL ? DAY',
            'SELECT COUNT(*) FROM document_verify_attempts WHERE attempt_time < NOW() - INTERVAL ? DAY'
                => 'DELETE FROM document_verify_attempts WHERE attempt_time < NOW() - INTERVAL ? DAY',
        ],
        retention_days('security_attempts', $pdo), 'failed login/document-lookup attempt record(s)');
}
