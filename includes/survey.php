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

/** survey_submissions.submitted_via values (schema comment + CHECK-by-convention). */
const SURVEY_VIA_ONLINE = 'Online';
const SURVEY_VIA_BHW    = 'BHW-Assisted';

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
    return [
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

    if ($d['firstname'] === '') {
        $errors[] = 'First name is required.';
    }
    if ($d['lastname'] === '') {
        $errors[] = 'Last name is required.';
    }

    if ($d['dob'] === null) {
        $errors[] = 'Date of birth is required.';
    } else {
        $dt = DateTime::createFromFormat('Y-m-d', $d['dob']);
        if (!$dt || $dt->format('Y-m-d') !== $d['dob']) {
            $errors[] = 'Date of birth is not a valid date.';
        } elseif ($dt > new DateTime()) {
            $errors[] = 'Date of birth cannot be in the future.';
        }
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

    return [$errors, $d];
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
