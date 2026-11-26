<?php
/**
 * Shared logic for the survey (MODULE_SPEC 1.1.3): resident online submissions, BHW intake and
 * household reports, with the duplicate/fraud check and the verification workflow before anything
 * touches resident_records. Used by modules/resident/survey/, modules/resident/household/ and
 * modules/admin/survey-review/. Not auto-loaded by init.php.
 * survey_submissions.verification_status reuses the VERIFICATION_PENDING / VERIFIED / REJECTED
 * constants of resident_records. The SURVEY_STATUS_* constants in includes/constants.php are unused
 * leftovers and do NOT match what the database holds.
 */

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/place-of-birth.php'; // pob_validate()
require_once __DIR__ . '/input-validation.php'; // names, contact number, lengths, date of birth
require_once __DIR__ . '/census-fields.php';    // employment, education and sector flags (2026-10)

/** survey_submissions.submitted_via values (schema comment + CHECK-by-convention). */
const SURVEY_VIA_ONLINE = 'Online';
const SURVEY_VIA_BHW    = 'BHW-Assisted';
/** 2026-10-09: a verified resident reports someone in their own household from the portal (includes/household-roster.php). */
const SURVEY_VIA_HOUSEHOLD = 'Household';

/**
 * The only fields a household report carries. A report about a person
 * already on file must never blank what the head did not give (religion,
 * voter status, the sector flags ...), so survey_update_fields() writes just
 * these, and only the ones that were actually filled in.
 */
const SURVEY_ROSTER_FIELDS = [
    'firstname', 'midname', 'lastname', 'dob', 'gender', 'civil_status', 'contact_no', 'occupation',
    'employment_status', 'educational_attainment', 'position_in_family', 'family_no', 'sitio', 'house_no',
];

/** Is this submission a household report (someone else reporting a member), rather than the person's own survey? */
function survey_is_roster(array $data): bool
{
    return !empty($data['_reported_by']);
}

/** Staff-facing name for submitted_via. */
function survey_via_label(string $via): string
{
    return $via === SURVEY_VIA_HOUSEHOLD ? 'Household report' : $via;
}

const SURVEY_VOTER_STATUSES  = ['Registered', 'Not Registered'];

/**
 * The census fields this survey collects, in display order, mapped to
 * their resident_records column name (identical for every field here,
 * but written explicitly so it's obvious this is the shared contract).
 * Used to build submitted_data's key set consistently and to loop the
 * "final resident record" table in review.php.
 *
 * @return array<string,string> field key => human label
 */
function survey_field_labels(): array
{
    $labels = [
        'firstname'      => 'First name',
        'midname'        => 'Middle name',
        'lastname'       => 'Last name',
        'dob'            => 'Date of birth',
        'gender'         => 'Gender',
        'civil_status'   => 'Civil status',
        'religion'       => 'Religion',
        'nationality'    => 'Nationality',
        'pob_city'       => 'Place of Birth (City/Municipality)',
        'pob_province'   => 'Place of Birth (Province)',
        'contact_no'     => 'Contact number',
        'national_id_no' => 'Government ID number',
        'sitio'          => 'Sitio',
        'occupation'     => 'Occupation',
        'house_no'       => 'House number',
        'postal_code'    => 'Postal code',
        'voter_status'   => 'Voter status',
        'precinct_no'    => 'Precinct number',
    ];

    // 2026-10: employment status, education and the sector flags (includes/census-fields.php).
    return $labels + census_extra_labels();
}

/**
 * The value to save for $f from a submission's cleaned data. A submission
 * filed before the census extras existed has no such keys: a new row then
 * gets the column default (NULL, or 0 for a flag), never an error.
 */
function survey_save_value(array $data, string $f)
{
    if (array_key_exists($f, $data)) {
        return $data[$f];
    }
    return array_key_exists($f, census_extra_labels()) ? census_extra_default($f) : null;
}

/**
 * The fields to WRITE when a submission updates an existing resident:
 * every field, except a census extra the submission never carried (so an
 * old pending survey cannot blank what is already on file).
 *
 * @return string[]
 */
function survey_update_fields(array $data): array
{
    if (survey_is_roster($data)) {
        // A household report writes only what it actually carries: never a blank over what is on file.
        return array_values(array_filter(
            SURVEY_ROSTER_FIELDS,
            static fn (string $f) => array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== ''
        ));
    }
    $extras = census_extra_labels();
    return array_values(array_filter(
        array_keys(survey_field_labels()),
        static fn (string $f) => (!array_key_exists($f, $extras) && $f !== 'postal_code') || array_key_exists($f, $data)
    ));
}

/**
 * One Head per household, for a survey about to land on a resident record
 * (includes/census-fields.php household_head_conflict()). The household is
 * the one the BHW pinned at intake, else the matched resident's own.
 *
 * @param array|null $match the existing resident the survey would update, or null for a new one
 * @return string|null an error message, or null when there is no conflict
 */
function survey_head_conflict(PDO $pdo, array $data, ?array $match = null): ?string
{
    $position = $data['position_in_family'] ?? null;
    if ($position !== 'Head') {
        return null;
    }
    $household_id = (int) ($data['_household_id'] ?? 0);
    if ($household_id <= 0 && $match !== null) {
        $household_id = (int) ($match['household_id'] ?? 0);
    }
    return household_head_conflict($pdo, $household_id ?: null, $position, $match ? (int) $match['id'] : null);
}

/**
 * Validates a raw $_POST against the survey's field rules. Shared by
 * modules/resident/survey/controller.php (Online) and
 * modules/admin/survey-review/controller.php's intake action
 * (BHW-Assisted), both collect the exact same fields, so this is the
 * ONE place the rules live rather than two copies that could drift.
 *
 * firstname/lastname/dob are required: firstname+lastname because
 * resident_records itself requires them (NOT NULL columns), dob because
 * it's half of the duplicate-check signal below, a survey with no dob
 * can't be meaningfully checked against existing records.
 *
 * @return array{0: string[], 1: array} [errors, cleaned data]
 */
function validate_survey_input(array $post, ?string $current_sitio = null, bool $full_record = true, array $require = []): array
{
    global $pdo;
    [$post, $errors] = census_resolve_other_choices($post);
    $d = [];

    $d['firstname'] = trim($post['firstname'] ?? '');
    $d['midname'] = trim($post['midname'] ?? '') ?: null;
    $d['lastname'] = trim($post['lastname'] ?? '');
    $d['dob'] = trim($post['dob'] ?? '') ?: null;
    $d['gender'] = trim($post['gender'] ?? '') ?: null;
    $d['civil_status'] = trim($post['civil_status'] ?? '') ?: null;
    $d['religion'] = trim($post['religion'] ?? '') ?: null;
    $d['nationality'] = trim($post['nationality'] ?? '') ?: null;
    [$pob_errors, $d['pob_city'], $d['pob_province']] = pob_validate($post, in_array('pob', $require, true));
    $errors = array_merge($errors, $pob_errors);
    $d['contact_no'] = trim($post['contact_no'] ?? '') ?: null;
    $d['national_id_no'] = trim($post['national_id_no'] ?? '') ?: null;
    [$d['sitio'], $sitio_error] = sitio_resolve($pdo, $post['sitio'] ?? '', $current_sitio);
    if ($sitio_error) {
        $errors[] = $sitio_error;
    } elseif ($full_record && $d['sitio'] === null) {
        $errors[] = 'Please choose a sitio.';
    }
    $d['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $d['house_no'] = trim($post['house_no'] ?? '') ?: null;
    $d['postal_code'] = trim($post['postal_code'] ?? '') ?: null;
    $d['voter_status'] = trim($post['voter_status'] ?? '') ?: null;
    $d['precinct_no'] = trim($post['precinct_no'] ?? '') ?: null;

    // Shared rules (includes/input-validation.php): required names with a
    // sane character set and the database's length limits, a real date of
    // birth, a Philippine contact number (normalized), and length caps on
    // the free-text fields, so a bad value is refused here instead of
    // failing (or being truncated) when a Secretary verifies it.
    foreach ([
        input_name_error('First name', $d['firstname']),
        input_name_error('Middle name', $d['midname'], false),
        input_name_error('Last name', $d['lastname']),
        input_dob_error($d['dob']),
        input_id_number_error($d['national_id_no']),
        input_text_error('Religion', $d['religion']),
        input_text_error('Nationality', $d['nationality']),
        input_text_error('Sitio', $d['sitio']),
        input_text_error('House number', $d['house_no']),
        input_postal_error($d['postal_code']),
        input_text_error('Precinct number', $d['precinct_no']),
        input_text_error('Occupation', $d['occupation'], INPUT_OCCUPATION_MAX),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    [$contact_error, $contact] = input_contact_check($d['contact_no']);
    if ($contact_error !== null) {
        $errors[] = $contact_error;
    } else {
        $d['contact_no'] = $contact;
    }
    if ($full_record) {
        $errors = array_merge($errors, input_voter_errors($d['dob'], $d['voter_status'], $d['precinct_no']));
        if ($d['religion'] === null) {
            $errors[] = 'Religion is required. Enter "' . RELIGION_NONE . '" if the person has no religion (for example a newborn).';
        }
        if ($d['nationality'] === null) {
            $errors[] = 'Nationality is required.';
        }
        if ($d['postal_code'] === null) {
            $errors[] = 'Postal code is required.';
        }
    }
    if ($d['gender'] === null) {
        $errors[] = 'Please choose a gender.';
    } elseif (!in_array($d['gender'], GENDERS, true)) {
        $errors[] = 'Invalid gender selected.';
    }
    if ($d['civil_status'] === null) {
        $errors[] = 'Please choose a civil status.';
    } elseif (!in_array($d['civil_status'], CIVIL_STATUSES, true)) {
        $errors[] = 'Invalid civil status selected.';
    }
    if ($d['voter_status'] !== null && !in_array($d['voter_status'], SURVEY_VOTER_STATUSES, true)) {
        $errors[] = 'Invalid voter status selected.';
    }

    // Employment, education and sector flags (includes/census-fields.php).
    [$census_errors, $census] = census_extra_validate($post);
    $errors = array_merge($errors, $census_errors);
    $d = array_merge($d, $census);

    // Extra rules for a form that collects the roster in the field (BHW intake): $require may hold 'pob' (handled above), 'education',
    // 'employment' (from age 15) and 'role'.
    if (in_array('education', $require, true) && $d['educational_attainment'] === null) {
        $errors[] = 'Please choose the highest education reached. Choose "No formal education" if the person has not started school.';
    }
    if (in_array('role', $require, true) && $d['position_in_family'] === null) {
        $errors[] = 'Please choose the role in the family.';
    }
    if (in_array('employment', $require, true) && $d['employment_status'] === null && $d['dob'] !== null && input_dob_error($d['dob']) === null) {
        $age = (new DateTime($d['dob']))->diff(new DateTime('today'))->y;
        if ($age >= 15) {
            $errors[] = 'Please choose an employment status.';
        }
    }

    return [$errors, $d];
}

/**
 * Is a survey for this same person (name + date of birth) already waiting
 * for review? Catches a double entry before it reaches the Secretary's
 * queue, which the resident-records duplicate check below can't see
 * (that one only compares against people already on file).
 *
 * @param int|null $ignore_submitter_resident_id an online resident's OWN pending
 *        survey is not a duplicate of itself (resubmitting updates it)
 * Also looks in the temporary duplicates table (survey_duplicates).
 *
 * @return array|null the waiting submission's id + date_added, or null
 */
function find_pending_survey_duplicate(PDO $pdo, array $data, ?int $ignore_submitter_resident_id = null): ?array
{
    if (empty($data['firstname']) || empty($data['lastname']) || empty($data['dob'])) {
        return null;
    }
    $params = [
        mb_strtolower(trim($data['firstname'])),
        mb_strtolower(trim($data['lastname'])),
        $data['dob'],
        $ignore_submitter_resident_id,
        $ignore_submitter_resident_id,
    ];
    $match = "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.firstname')))) = ?
           AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.lastname')))) = ?
           AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.dob')) = ?
           AND (? IS NULL OR submitted_by_resident_id IS NULL OR submitted_by_resident_id <> ?)";
    foreach (["SELECT id, date_added FROM survey_submissions WHERE verification_status = 'Pending' AND $match ORDER BY id LIMIT 1",
              "SELECT id, date_added FROM survey_duplicates WHERE status = 'Waiting' AND $match ORDER BY id LIMIT 1"] as $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($row = $stmt->fetch()) {
            return $row;
        }
    }
    return null;
}

/**
 * Save a new census entry. A possible duplicate (survey_duplicate_check()) goes to survey_duplicates and waits for the
 * Secretary there; anything else goes to the normal review queue. $self_resident_id is the resident who is filing about
 * themselves, whose own record is not a duplicate.
 *
 * @return array{table:string, id:int, check:?array} table: 'submissions' or 'duplicates'
 */
function survey_store_submission(PDO $pdo, array $data, string $via, ?int $submitted_by_resident_id, ?int $self_resident_id = null): array
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $check = survey_duplicate_check($pdo, $data, $self_resident_id);
    if ($check) {
        $pdo->prepare(
            'INSERT INTO survey_duplicates
                (submitted_by_resident_id, submitted_via, submitted_data, match_kind, match_resident_id, match_note, status, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([$submitted_by_resident_id, $via, $json, $check['kind'], $check['resident_id'], $check['note'], 'Waiting']);
        return ['table' => 'duplicates', 'id' => (int) $pdo->lastInsertId(), 'check' => $check];
    }
    $pdo->prepare(
        'INSERT INTO survey_submissions (resident_id, submitted_by_resident_id, submitted_via, submitted_data, verification_status, date_added)
         VALUES (NULL, ?, ?, ?, ?, NOW())'
    )->execute([$submitted_by_resident_id, $via, $json, VERIFICATION_PENDING]);
    return ['table' => 'submissions', 'id' => (int) $pdo->lastInsertId(), 'check' => null];
}

/**
 * The Secretary's decision on a waiting duplicate: move the entry into the normal review queue (as Pending, with its original
 * date) and close the temporary row, whose copy of the answers is cleared. Run inside the caller's transaction. The
 * Secretary's actual verdict (new resident, merge, reject) is then made on the released submission like any other.
 *
 * @return int|null the new survey_submissions id, or null when the entry was not waiting any more
 */
function survey_release_duplicate(PDO $pdo, int $dup_id, int $staff_id, string $resolution): ?int
{
    $stmt = $pdo->prepare("SELECT * FROM survey_duplicates WHERE id = ? AND status = 'Waiting' FOR UPDATE");
    $stmt->execute([$dup_id]);
    $dup = $stmt->fetch();
    if (!$dup) {
        return null;
    }
    $pdo->prepare(
        'INSERT INTO survey_submissions (resident_id, submitted_by_resident_id, submitted_via, submitted_data, verification_status, date_added)
         VALUES (NULL, ?, ?, ?, ?, ?)'
    )->execute([$dup['submitted_by_resident_id'], $dup['submitted_via'], $dup['submitted_data'], VERIFICATION_PENDING, $dup['date_added']]);
    $new_id = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "UPDATE survey_duplicates SET status = 'Resolved', resolution = ?, resolved_by = ?, resolved_date = NOW(),
                released_submission_id = ?, submitted_data = '{}' WHERE id = ?"
    )->execute([$resolution, $staff_id, $new_id, $dup_id]);
    return $new_id;
}

/**
 * A resident's own census entries for one channel, newest first, as the resident should see them: an entry still waiting in
 * the duplicates table reads as Pending, like any entry waiting for review.
 *
 * @return array<int,array{id:int,verification_status:string,submitted_data:string,verified_date:?string,date_added:string}>
 */
function survey_resident_submissions(PDO $pdo, int $resident_id, string $via, int $limit): array
{
    $stmt = $pdo->prepare(
        "(SELECT id, verification_status, submitted_data, verified_date, date_added
            FROM survey_submissions WHERE submitted_by_resident_id = ? AND submitted_via = ?)
         UNION ALL
         (SELECT id, 'Pending', submitted_data, NULL, date_added
            FROM survey_duplicates WHERE submitted_by_resident_id = ? AND submitted_via = ? AND status = 'Waiting')
         ORDER BY date_added DESC, id DESC LIMIT " . (int) $limit
    );
    $stmt->execute([$resident_id, $via, $resident_id, $via]);
    return $stmt->fetchAll();
}

/** How many entries this resident has waiting through one channel (review queue and duplicates). */
function survey_resident_waiting_count(PDO $pdo, int $resident_id, string $via): int
{
    $stmt = $pdo->prepare(
        "SELECT (SELECT COUNT(*) FROM survey_submissions WHERE submitted_by_resident_id = ? AND submitted_via = ? AND verification_status = ?)
              + (SELECT COUNT(*) FROM survey_duplicates WHERE submitted_by_resident_id = ? AND submitted_via = ? AND status = 'Waiting')"
    );
    $stmt->execute([$resident_id, $via, VERIFICATION_PENDING, $resident_id, $via]);
    return (int) $stmt->fetchColumn();
}
/**
 * THE DUPLICATE/FRAUD CHECK (MODULE_SPEC.md 1.1.3): looks for an
 * existing, active resident_records row that plausibly IS the person
 * who just submitted this survey.
 *
 * Two independent signals, either one is enough to flag a match:
 *   1. firstname + lastname + dob all match exactly (case/whitespace
 *      insensitive on the names), the normal "is this an update to
 *      someone already on file" case.
 *   2. national_id_no matches exactly, when the submitter provided one
 *       catches a name typo/nickname AND the "same ID number, claims
 *      to be a different person" fraud pattern the spec calls out.
 * Neither signal fires on incomplete data (missing dob, or no ID
 * number given) rather than guessing from a partial match.
 *
 * Used BOTH at submission time (survey_duplicate_check() decides whether the
 * entry waits in survey_duplicates) and again in review.php and duplicate.php
 * (the candidate is re-derived from the same submitted_data each time: same
 * inputs, same result).
 *
 * @param array $data cleaned survey data, as returned by validate_survey_input()
 * @return array|null the first matching resident_records row, or null
 */
function find_matching_resident(PDO $pdo, array $data): ?array
{
    $conditions = [];
    $params = [];

    // Plain column comparisons so idx_resident_name_dob / idx_resident_natid can be used (wrapping a column in LOWER() or
    // TRIM() forces a read of every row). The collation already ignores case and trailing spaces; leading spaces in stored
    // values are trimmed by scripts/migrations/migrate-indexes.php, and every form trims on save.
    if (!empty($data['firstname']) && !empty($data['lastname']) && !empty($data['dob'])) {
        $conditions[] = '(lastname = ? AND firstname = ? AND dob = ?)';
        $params[] = trim($data['lastname']);
        $params[] = trim($data['firstname']);
        $params[] = $data['dob'];
    }

    if (!empty($data['national_id_no'])) {
        $conditions[] = '(national_id_no = ?)';
        $params[] = trim($data['national_id_no']);
    }

    if (empty($conditions)) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM resident_records
         WHERE archive IS NULL AND (' . implode(' OR ', $conditions) . ')
         ORDER BY id ASC
         LIMIT 1'
    );
    $stmt->execute($params);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * The portal account's own record, for an online submission about themselves (not a household report). It is
 * already in Resident Records from registration, so a merge must update it, never insert a second row.
 */
function survey_own_resident(PDO $pdo, array $submission, array $data): ?array
{
    $rid = (int) ($submission['submitted_by_resident_id'] ?? 0);
    if ($rid <= 0 || ($submission['submitted_via'] ?? '') !== SURVEY_VIA_ONLINE || survey_is_roster($data)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$rid]);
    return $stmt->fetch() ?: null;
}

/** Text the portal account that filed an online census submission the Secretary's decision. */
function survey_notify_submitter(PDO $pdo, array $submission, string $message): void
{
    if (($submission['submitted_via'] ?? '') === SURVEY_VIA_ONLINE && (int) ($submission['submitted_by_resident_id'] ?? 0) > 0) {
        require_once __DIR__ . '/sms-helper.php';
        sms_notify_resident($pdo, (int) $submission['submitted_by_resident_id'], $message);
    }
}

/**
 * Badge colour for survey_submissions.verification_status, same three
 * values and same palette intent as get docreq/resident badges
 * elsewhere (gray-ish while pending isn't used here since EVERY row in
 * the review queue is Pending by definition; this is really for
 * Verified/Rejected shown after the fact, e.g. on a future "all
 * submissions" view).
 */
function survey_status_badge_color(?string $status): string
{
    return match ($status) {
        VERIFICATION_PENDING  => 'var(--color-warning)',
        VERIFICATION_VERIFIED => 'var(--color-success)',
        VERIFICATION_REJECTED => 'var(--color-danger)',
        default                => 'var(--color-text-light)',
    };
}

/* ---------------------------------------------------------------------
 * ID PHOTO (2026-10)
 * ---------------------------------------------------------------------
 * A survey can carry an optional 1x1 / passport-style photo, uploaded by
 * the resident online or taken by the BHW at the house visit. It is NOT
 * trusted until a reviewer with survey_review.decide looks at it and
 * ticks "use as ID photo" when verifying: only then does it become the
 * resident's Resident Records photo, the one the Barangay ID card prints
 * (includes/document-print.php never uses an unreviewed photo).
 *
 * Until then it sits in uploads/survey-photos/ (deny-all .htaccess) and
 * is shown to staff only as an embedded data: URI. Its path is kept in
 * the submission's own submitted_data JSON under '_photo', so no schema
 * change. Deciding the submission (verify or reject) either moves a copy
 * into uploads/resident-ids/ or deletes it; the survey retention rule
 * also deletes any file still left.
 * ------------------------------------------------------------------- */

const SURVEY_PHOTO_DIR = 'survey-photos';
const SURVEY_PHOTO_MIME = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Store an uploaded survey photo (optional field: no file = ok + null).
 *
 * @return array{ok: bool, path: ?string, error: ?string}
 */
function survey_photo_store(array $file): array
{
    $result = handle_image_upload($file, SURVEY_PHOTO_DIR, SURVEY_PHOTO_MIME);
    if (!$result['ok'] && str_starts_with((string) $result['error'], 'Unsupported')) {
        $result['error'] = 'The photo must be a JPG, PNG, or WebP image.';
    }
    return $result;
}

/** Full path of a stored survey photo, or null if the value isn't one of ours. */
function survey_photo_file(?string $relativePath): ?string
{
    if (!$relativePath || str_contains($relativePath, '..') || !str_starts_with($relativePath, SURVEY_PHOTO_DIR . '/')) {
        return null;
    }
    $full = dirname(__DIR__) . '/uploads/' . $relativePath;
    return is_file($full) ? $full : null;
}

/** A stored survey photo as a data: URI for the reviewer, or null. */
function survey_photo_data_uri(?string $relativePath): ?string
{
    $full = survey_photo_file($relativePath);
    if (!$full) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
    return in_array($mime, SURVEY_PHOTO_MIME, true)
        ? 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($full))
        : null;
}

/** Delete a stored survey photo (no-op for anything that isn't one). */
function survey_photo_delete(?string $relativePath): void
{
    if ($full = survey_photo_file($relativePath)) {
        @unlink($full);
    }
}

/**
 * Copy an approved survey photo into uploads/resident-ids/ (where the
 * Resident Records photos live) under a new random name.
 *
 * @return ?string the new relative path, or null if it couldn't be copied
 */
function survey_photo_promote(?string $relativePath): ?string
{
    $full = survey_photo_file($relativePath);
    if (!$full) {
        return null;
    }
    $dir = dirname(__DIR__) . '/uploads/resident-ids/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo($full, PATHINFO_EXTENSION));
    return copy($full, $dir . $name) ? 'resident-ids/' . $name : null;
}

/** The optional photo field, shared by the resident survey and the BHW intake form. */
function render_survey_photo_field(string $who = 'your', bool $bare = false): void
{ ?>
    <<?= $bare ? 'div' : 'fieldset' ?> class="survey-photo<?= $bare ? ' survey-photo--bare' : '' ?>">
        <?php if (!$bare): ?><legend>ID photo (optional)</legend><?php endif; ?>
        <p class="text-muted" style="margin-top:0;">
            For <?= esc($who) ?> Barangay ID. A clear, recent face photo on a plain light background, no hat or filters.
            JPG, PNG or WebP, up to <?= (int) (MAX_UPLOAD_SIZE / 1024 / 1024) ?> MB.
        </p>
        <div class="survey-photo__row">
            <img class="survey-photo__preview" alt="" data-photo-preview hidden>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="user" data-photo-input>
        </div>
    </<?= $bare ? 'div' : 'fieldset' ?>>
    <style>
        .survey-photo--bare { border: 0; padding: 0; margin: 0 0 var(--spacing-16); }
        .survey-photo { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); padding: var(--spacing-12) var(--spacing-16); margin: 0 0 var(--spacing-16); }
        .survey-photo legend { font-weight: var(--font-weight-bold); padding: 0 var(--spacing-4); }
        .survey-photo__row { display: flex; gap: var(--spacing-16); align-items: center; flex-wrap: wrap; }
        .survey-photo__preview { width: 96px; height: 96px; object-fit: cover; border-radius: var(--border-radius-md); border: 1px solid var(--color-border); }
        .survey-photo__preview[hidden] { display: none; }
    </style>
    <script>
        (function () {
            var input = document.currentScript.parentElement.querySelector('[data-photo-input]');
            var img = document.currentScript.parentElement.querySelector('[data-photo-preview]');
            if (!input || !img) { return; }
            input.addEventListener('change', function () {
                var f = input.files && input.files[0];
                img.hidden = !f;
                if (f) { img.src = URL.createObjectURL(f); }
            });
        })();
    </script>
<?php }
