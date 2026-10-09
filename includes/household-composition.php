<?php
/**
 * =====================================================================
 * HOUSEHOLD COMPOSITION  includes/household-composition.php
 * =====================================================================
 * The numbers behind the Household Composition report (page 2 of the
 * barangay's "Data of Household" form, docs/plans/CENSUS_FIELDS_PLAN.md 7.3):
 * households WITHOUT a mother or female guardian, split by the children
 * living there and by a male companion. They are COUNTED from the roster
 * (resident_records.position_in_family, gender, household_id), never typed,
 * so they cannot disagree with the household records.
 *
 * The six columns on the paper form are all about households without a
 * mother / female guardian:
 *
 *   households                                   every household with an active member
 *   no_female_guardian                           no mother / female guardian
 *   no_female_guardian_girls                     ... with female children
 *   no_female_guardian_girls_companion           ... with female children, with a male companion
 *   no_female_guardian_boys                      ... with male children
 *   no_female_guardian_boys_companion            ... with male children, with a male companion
 *
 * DEFINITIONS (provisional, settle with the barangay):
 *   - A "mother or female guardian" is a female member whose position is
 *     Head, Spouse or Partner. A grandmother (position Parent) is not.
 *   - "Female / male children" are the Daughter / Son members.
 *   - A "male companion" is a male member whose position is Partner.
 *   - Only ACTIVE residents count: archived, deceased and moved-out
 *     residents are left out, so a household where the mother died shows up.
 *
 * GUARD: a household where nobody has a position recorded yet cannot be
 * classified (it would wrongly look like it has no mother). Such households
 * count in "households" but in none of the other columns, and are reported
 * in `unclassified` instead.
 *
 * Counts are per household, so a household with both daughters and sons is
 * counted in both the "girls" and the "boys" columns, as the form implies.
 * =====================================================================
 */

/** Position values that make a female member the household's mother / female guardian. */
const HOUSEHOLD_GUARDIAN_POSITIONS = ['Head', 'Spouse', 'Partner'];

/**
 * One row per household that has at least one active member, with the facts
 * the classification needs. $where / $params are the report's own filter
 * fragment (compile-time SQL on `h.`, values as placeholders).
 *
 * @return array<int,array<string,mixed>>
 */
function household_composition_households(PDO $pdo, string $where = '', array $params = []): array
{
    $guardians = "'" . implode("','", HOUSEHOLD_GUARDIAN_POSITIONS) . "'";   // compile-time constants, never user input
    $stmt = $pdo->prepare(
        "SELECT h.id, h.household_number, h.sitio, h.address,
                COUNT(r.id) AS members,
                COUNT(DISTINCT r.family_no) AS families,
                SUM(r.position_in_family IS NOT NULL) AS positioned,
                SUM(r.position_in_family = 'Head') AS heads,
                SUM(r.gender = 'Female' AND r.position_in_family IN ($guardians)) AS female_guardians,
                SUM(r.position_in_family = 'Daughter') AS daughters,
                SUM(r.position_in_family = 'Son') AS sons,
                SUM(r.gender = 'Male' AND r.position_in_family = 'Partner') AS male_companions
         FROM households h
         JOIN resident_records r ON r.household_id = h.id AND r.archive IS NULL AND r.residency_status = 'Active'
         WHERE h.archive IS NULL $where
         GROUP BY h.id, h.household_number, h.sitio, h.address
         ORDER BY h.sitio IS NULL, h.sitio, h.household_number"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * 1 / 0 for each form column, or null for the columns when the household
 * cannot be classified yet (nobody has a position recorded).
 *
 * @param array $h one row from household_composition_households()
 * @return array{classified: bool, no_female_guardian: int, no_female_guardian_girls: int, no_female_guardian_girls_companion: int, no_female_guardian_boys: int, no_female_guardian_boys_companion: int}
 */
function household_composition_flags(array $h): array
{
    $flags = [
        'classified' => (int) $h['positioned'] > 0,
        'no_female_guardian' => 0,
        'no_female_guardian_girls' => 0,
        'no_female_guardian_girls_companion' => 0,
        'no_female_guardian_boys' => 0,
        'no_female_guardian_boys_companion' => 0,
    ];
    if (!$flags['classified'] || (int) $h['female_guardians'] > 0) {
        return $flags;
    }
    $companion = (int) $h['male_companions'] > 0;
    $girls = (int) $h['daughters'] > 0;
    $boys = (int) $h['sons'] > 0;

    $flags['no_female_guardian'] = 1;
    $flags['no_female_guardian_girls'] = $girls ? 1 : 0;
    $flags['no_female_guardian_girls_companion'] = $girls && $companion ? 1 : 0;
    $flags['no_female_guardian_boys'] = $boys ? 1 : 0;
    $flags['no_female_guardian_boys_companion'] = $boys && $companion ? 1 : 0;
    return $flags;
}

/** The form's six column headings plus the two our roster adds, in display order: key => label. */
function household_composition_columns(): array
{
    return [
        'households'                         => 'Total Number of Households',
        'no_female_guardian'                 => 'Households Without Mother or Female Guardian',
        'no_female_guardian_girls'           => '... With Female Children',
        'no_female_guardian_girls_companion' => '... With Female Children, With Male Companion',
        'no_female_guardian_boys'            => '... With Male Children',
        'no_female_guardian_boys_companion'  => '... With Male Children, With Male Companion',
        'families'                           => 'Families',
        'unclassified'                       => 'Not Yet Classified (no positions recorded)',
    ];
}

/**
 * Add one household's contribution into a running tally (a sitio or the barangay).
 *
 * @param array<string,int> $tally
 * @return array<string,int>
 */
function household_composition_add(array $tally, array $h): array
{
    $flags = household_composition_flags($h);
    $tally['households'] = ($tally['households'] ?? 0) + 1;
    $tally['families'] = ($tally['families'] ?? 0) + (int) $h['families'];
    $tally['unclassified'] = ($tally['unclassified'] ?? 0) + ($flags['classified'] ? 0 : 1);
    foreach (['no_female_guardian', 'no_female_guardian_girls', 'no_female_guardian_girls_companion', 'no_female_guardian_boys', 'no_female_guardian_boys_companion'] as $k) {
        $tally[$k] = ($tally[$k] ?? 0) + $flags[$k];
    }
    return $tally;
}

/** A tally with every column present (0), so an empty report still has a total row. */
function household_composition_empty_tally(): array
{
    return array_fill_keys(array_keys(household_composition_columns()), 0);
}
