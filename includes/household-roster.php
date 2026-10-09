<?php
/**
 * =====================================================================
 * HOUSEHOLD ROSTER (portal)  includes/household-roster.php
 * =====================================================================
 * A verified resident reports the people in THEIR OWN household from the
 * resident portal (docs/plans/CENSUS_FIELDS_PLAN.md 7.6, "Portal roster"), so the
 * barangay's roster stays current between survey rounds.
 *
 * Rules, all enforced here or in the controller, never only in the page:
 *   - the reporter is a VERIFIED resident whose record is linked to a
 *     household; the household is taken from THEIR record, never from the
 *     form, so nobody can report into someone else's household
 *   - if the household already has a recorded Head, only that Head may
 *     report; if no Head is recorded yet, any verified member may (the
 *     reviewer settles it)
 *   - NOTHING goes live: each report is a Pending survey submission
 *     (submitted_via 'Household') that staff review and merge; a report about
 *     someone already on file is therefore a PROPOSED edit, merged only on
 *     approval, and only the fields that were filled in (survey_update_fields)
 *   - minimal fields for another person: name, date of birth, sex, civil
 *     status, position, family number, occupation, employment, education,
 *     optional contact. No ID number, photo, voter details or sector flags
 *     (disability, solo parent, ...): those stay with the person or staff
 *   - an adult with their own portal account registers themself; the head
 *     does not enter their details
 * =====================================================================
 */

require_once __DIR__ . '/survey.php';

/** Most household reports one resident may have waiting at a time (stops a flood; staff can still add more). */
const HOUSEHOLD_ROSTER_PENDING_MAX = 20;

/**
 * May this resident report their household, and as what?
 *
 * @param array $resident the reporter's own resident_records row
 * @return array{ok:bool, message:string, household:?array, reported_by:string} reported_by is 'Head' or 'Member'
 */
function household_reporter_check(PDO $pdo, array $resident): array
{
    $no = static fn (string $m): array => ['ok' => false, 'message' => $m, 'household' => null, 'reported_by' => ''];

    if (($resident['verification_status'] ?? null) !== VERIFICATION_VERIFIED) {
        return $no('Your account has to be verified by the barangay before you can add household members.');
    }
    $household_id = (int) ($resident['household_id'] ?? 0);
    if ($household_id <= 0) {
        return $no('Your record is not linked to a household yet. Please visit the barangay hall or ask a health worker to link it first.');
    }

    $stmt = $pdo->prepare('SELECT id, household_number, address, sitio FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$household_id]);
    $household = $stmt->fetch();
    if (!$household) {
        return $no('Your household record could not be found. Please visit the barangay hall.');
    }

    // The recorded Head, if any (a deceased, moved-out or archived head does not count).
    $stmt = $pdo->prepare(
        "SELECT id FROM resident_records
         WHERE household_id = ? AND position_in_family = 'Head' AND archive IS NULL AND residency_status = 'Active'
         LIMIT 1"
    );
    $stmt->execute([$household_id]);
    $head_id = (int) $stmt->fetchColumn();

    if ($head_id > 0 && $head_id !== (int) $resident['id']) {
        return $no('Only the head of your household can add household members. Please ask them, or visit the barangay hall.');
    }

    return ['ok' => true, 'message' => '', 'household' => $household, 'reported_by' => $head_id === (int) $resident['id'] ? 'Head' : 'Member'];
}

/**
 * Validate the "add a household member" form. Returns only the household-report
 * fields (SURVEY_ROSTER_FIELDS), cleaned by the same rules as the survey.
 * sitio and house_no are NOT read from the form: the controller sets them from
 * the household.
 *
 * @return array{0: string[], 1: array<string,mixed>} [errors, cleaned data]
 */
function validate_household_member(array $post): array
{
    [$errors, $d] = validate_survey_input($post);

    if (($d['dob'] ?? null) === null) {
        $errors[] = 'Date of birth is required.';
    }
    if (($d['gender'] ?? null) === null) {
        $errors[] = 'Please choose a gender.';
    }
    if (($d['position_in_family'] ?? null) === null) {
        $errors[] = 'Please choose this person\'s position in the family.';
    }
    $errors = array_values(array_unique($errors));

    $out = [];
    foreach (SURVEY_ROSTER_FIELDS as $f) {
        if ($f !== 'sitio' && $f !== 'house_no') {
            $out[$f] = $d[$f] ?? null;
        }
    }
    return [$errors, $out];
}
