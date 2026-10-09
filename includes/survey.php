<?php
/**
 * =====================================================================
 * SURVEY DOMAIN HELPERS  includes/survey.php
 * =====================================================================
 * Shared logic for Module 1.1.3 (MODULE_SPEC.md)  the survey a
 * resident fills out online, or a BHW fills out on their behalf during
 * a house visit  and its duplicate-check/verification workflow before
 * anything touches `resident_records`. Used by:
 *   - modules/resident/survey/controller.php   (Online submissions)
 *   - modules/admin/survey-review/controller.php (BHW intake + verify/reject)
 *   - modules/admin/survey-review/index.php + review.php (display)
 *
 * NOT auto-loaded by includes/init.php  require_once this only on the
 * pages that deal with surveys.
 *
 * STATUS VALUES: survey_submissions.verification_status is seeded with
 * the exact same three strings as resident_records.verification_status
 * (docs/DATABASE_SCHEMA.sql: DEFAULT 'Pending', values Pending/Verified/
 * Rejected)  so this reuses the VERIFICATION_PENDING/VERIFIED/REJECTED
 * constants already defined in includes/constants.php for that column,
 * rather than inventing a second set of the same three strings.
 * (includes/constants.php also has SURVEY_STATUS_* constants left over
 * from an earlier draft  'Pending Verification' etc.  that do NOT
 * match what's actually seeded in the DB; those are unused here.)
 * =====================================================================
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

/** Option lists shared by both survey forms (resident + BHW intake) and
 *  by residents/_form.php's equivalents  kept here rather than
 *  duplicated across three files. */
const SURVEY_GENDERS         = ['Male', 'Female'];
const SURVEY_CIVIL_STATUSES  = ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'];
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
        'pob_city'       => 'City/municipality of birth',
        'pob_province'   => 'Province of birth',
        'contact_no'     => 'Contact number',
        'national_id_no' => 'Government ID number',
        'sitio'          => 'Sitio',
        'occupation'     => 'Occupation',
        'house_no'       => 'House number',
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
        static fn (string $f) => !array_key_exists($f, $extras) || array_key_exists($f, $data)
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
 * (BHW-Assisted)  both collect the exact same fields, so this is the
 * ONE place the rules live rather than two copies that could drift.
 *
 * firstname/lastname/dob are required: firstname+lastname because
 * resident_records itself requires them (NOT NULL columns), dob because
 * it's half of the duplicate-check signal below  a survey with no dob
 * can't be meaningfully checked against existing records.
 *
 * @return array{0: string[], 1: array} [errors, cleaned data]
 */
function validate_survey_input(array $post): array
{
    $errors = [];
    $d = [];

    $d['firstname'] = trim($post['firstname'] ?? '');
    $d['midname'] = trim($post['midname'] ?? '') ?: null;
    $d['lastname'] = trim($post['lastname'] ?? '');
    $d['dob'] = trim($post['dob'] ?? '') ?: null;
    $d['gender'] = trim($post['gender'] ?? '') ?: null;
    $d['civil_status'] = trim($post['civil_status'] ?? '') ?: null;
    $d['religion'] = trim($post['religion'] ?? '') ?: null;
    $d['nationality'] = trim($post['nationality'] ?? '') ?: null;
    [$pob_errors, $d['pob_city'], $d['pob_province']] = pob_validate($post);
    $errors = array_merge($errors, $pob_errors);
    $d['contact_no'] = trim($post['contact_no'] ?? '') ?: null;
    $d['national_id_no'] = trim($post['national_id_no'] ?? '') ?: null;
    $d['sitio'] = trim($post['sitio'] ?? '') ?: null;
    $d['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $d['house_no'] = trim($post['house_no'] ?? '') ?: null;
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
    if ($d['gender'] !== null && !in_array($d['gender'], SURVEY_GENDERS, true)) {
        $errors[] = 'Invalid gender selected.';
    }
    if ($d['civil_status'] !== null && !in_array($d['civil_status'], SURVEY_CIVIL_STATUSES, true)) {
        $errors[] = 'Invalid civil status selected.';
    }
    if ($d['voter_status'] !== null && !in_array($d['voter_status'], SURVEY_VOTER_STATUSES, true)) {
        $errors[] = 'Invalid voter status selected.';
    }

    // Employment, education and sector flags (includes/census-fields.php).
    [$census_errors, $census] = census_extra_validate($post);
    $errors = array_merge($errors, $census_errors);
    $d = array_merge($d, $census);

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
 * @return array|null the waiting submission's id + date_added, or null
 */
function find_pending_survey_duplicate(PDO $pdo, array $data, ?int $ignore_submitter_resident_id = null): ?array
{
    if (empty($data['firstname']) || empty($data['lastname']) || empty($data['dob'])) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT id, date_added FROM survey_submissions
         WHERE verification_status = 'Pending'
           AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.firstname')))) = ?
           AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.lastname')))) = ?
           AND JSON_UNQUOTE(JSON_EXTRACT(submitted_data, '$.dob')) = ?
           AND (? IS NULL OR submitted_by_resident_id IS NULL OR submitted_by_resident_id <> ?)
         ORDER BY id LIMIT 1"
    );
    $stmt->execute([
        mb_strtolower(trim($data['firstname'])),
        mb_strtolower(trim($data['lastname'])),
        $data['dob'],
        $ignore_submitter_resident_id,
        $ignore_submitter_resident_id,
    ]);
    return $stmt->fetch() ?: null;
}
/**
 * THE DUPLICATE/FRAUD CHECK (MODULE_SPEC.md 1.1.3): looks for an
 * existing, active resident_records row that plausibly IS the person
 * who just submitted this survey.
 *
 * Two independent signals, either one is enough to flag a match:
 *   1. firstname + lastname + dob all match exactly (case/whitespace
 *      insensitive on the names)  the normal "is this an update to
 *      someone already on file" case.
 *   2. national_id_no matches exactly, when the submitter provided one
 *       catches a name typo/nickname AND the "same ID number, claims
 *      to be a different person" fraud pattern the spec calls out.
 * Neither signal fires on incomplete data (missing dob, or no ID
 * number given) rather than guessing from a partial match.
 *
 * Used BOTH at submission time (to set duplicate_flag) and again in
 * review.php (survey_submissions doesn't store which resident it
 * matched until a reviewer actually merges it, so the candidate is
 * re-derived from the same submitted_data each time  same inputs,
 * same result).
 *
 * @param array $data cleaned survey data, as returned by validate_survey_input()
 * @return array|null the first matching resident_records row, or null
 */
function find_matching_resident(PDO $pdo, array $data): ?array
{
    $conditions = [];
    $params = [];

    if (!empty($data['firstname']) && !empty($data['lastname']) && !empty($data['dob'])) {
        $conditions[] = '(LOWER(TRIM(firstname)) = ? AND LOWER(TRIM(lastname)) = ? AND dob = ?)';
        $params[] = mb_strtolower(trim($data['firstname']));
        $params[] = mb_strtolower(trim($data['lastname']));
        $params[] = $data['dob'];
    }

    if (!empty($data['national_id_no'])) {
        $conditions[] = "(national_id_no IS NOT NULL AND national_id_no <> '' AND UPPER(TRIM(national_id_no)) = ?)";
        $params[] = mb_strtoupper(trim($data['national_id_no']));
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
 * Badge colour for survey_submissions.verification_status  same three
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
function render_survey_photo_field(string $who = 'your'): void
{ ?>
    <fieldset class="survey-photo">
        <legend>ID photo (optional)</legend>
        <p class="text-muted" style="margin-top:0;">
            Used for <?= esc($who) ?> Barangay ID once barangay staff have checked it. A clear, recent photo of
            the face only: plain light background, facing the camera, no hat or sunglasses, no filters.
            JPG, PNG, or WebP, up to <?= (int) (MAX_UPLOAD_SIZE / 1024 / 1024) ?> MB.
        </p>
        <div class="survey-photo__row">
            <img class="survey-photo__preview" alt="" data-photo-preview hidden>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="user" data-photo-input>
        </div>
    </fieldset>
    <style>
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
