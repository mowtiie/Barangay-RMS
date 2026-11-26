<?php
/**
 * What each ID type should say and how its number looks, plus the word matching the text checks use.
 * Keywords and number formats are from published descriptions of the cards, not yet checked against real
 * samples (docs/plans/ID_VALIDATION_PLAN.md phase 5). A type with no stable format has no number rule.
 */

const ID_SCREEN_RULES = [
    'PhilSys ID' => [
        'keywords' => ['REPUBLIKA NG PILIPINAS', 'PHILIPPINE IDENTIFICATION', 'PAMBANSANG PAGKAKAKILANLAN', 'PHILSYS'],
        'number' => '/\b\d{4}[ -]?\d{4}[ -]?\d{4}[ -]?\d{4}\b/',
    ],
    "Driver's License" => [
        'keywords' => ['LAND TRANSPORTATION OFFICE', 'DRIVER S LICENSE', 'DRIVERS LICENSE', 'DEPARTMENT OF TRANSPORTATION', 'LTO'],
        'number' => '/\b[A-Z]\d{2}[ -]?\d{2}[ -]?\d{6}\b/',
    ],
    'Passport' => [
        'keywords' => ['PASSPORT', 'PASAPORTE', 'REPUBLIC OF THE PHILIPPINES'],
        'number' => '/\b[A-Z]{1,2}\d{6,7}[A-Z]?\b/',
    ],
    'UMID' => [
        'keywords' => ['UNIFIED MULTI PURPOSE', 'UMID', 'SOCIAL SECURITY SYSTEM', 'GSIS', 'PHILHEALTH', 'PAG IBIG'],
        'number' => '/\b\d{4}[ -]?\d{7}[ -]?\d\b/',
    ],
    'Postal ID' => [
        'keywords' => ['PHILIPPINE POSTAL CORPORATION', 'POSTAL IDENTITY CARD', 'POSTAL ID', 'PHLPOST'],
        'number' => null,
    ],
    "Voter's ID/Certification" => [
        'keywords' => ['COMMISSION ON ELECTIONS', 'COMELEC', 'VOTER', 'PRECINCT'],
        'number' => null,
    ],
    'Senior Citizen ID' => [
        'keywords' => ['SENIOR CITIZEN', 'OFFICE OF THE SENIOR CITIZENS AFFAIRS', 'OSCA', 'NSCID', 'EGOV'],
        'number' => null,
    ],
    'Other' => [
        'keywords' => [],
        'number' => null,
    ],
];

/** 'Other: Pag-IBIG ID' is stored for the Other type; every rule lookup uses the base name. */
function id_screen_base_type(string $type): string
{
    return str_starts_with($type, 'Other') ? 'Other' : $type;
}

/** Upper-case words made of A-Z and 0-9 only. */
function id_screen_words(string $text): array
{
    $text = strtr(mb_strtoupper($text), ['Ñ' => 'N', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    return preg_split('/[^A-Z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
}

/** A word is found if it is in the list, allowing a one or two letter misread on longer words. */
function id_screen_word_in(string $word, array $words): bool
{
    $len = strlen($word);
    $allow = $len >= 9 ? 2 : ($len >= 6 ? 1 : 0);
    foreach ($words as $w) {
        if ($w === $word || ($allow > 0 && abs(strlen($w) - $len) <= $allow && levenshtein($w, $word) <= $allow)) {
            return true;
        }
    }
    return false;
}

/** Every word of the phrase (words under 3 letters are ignored) is in the text. */
function id_screen_phrase_in(string $phrase, array $words): bool
{
    $need = array_filter(id_screen_words($phrase), fn($w) => strlen($w) >= 3 || ctype_digit($w));
    if (!$need) {
        return false;
    }
    foreach ($need as $w) {
        if (!id_screen_word_in($w, $words)) {
            return false;
        }
    }
    return true;
}

/** The type whose keywords the text matches, other than $except; null if none. */
function id_screen_other_type(array $words, string $except): ?string
{
    foreach (ID_SCREEN_RULES as $type => $rule) {
        if ($type === $except) {
            continue;
        }
        foreach ($rule['keywords'] as $k) {
            if (id_screen_phrase_in($k, $words)) {
                return $type;
            }
        }
    }
    return null;
}

/** The ID number found in the text for this type, digits and letters only, or null. */
function id_screen_find_number(string $text, string $type): ?string
{
    $pattern = ID_SCREEN_RULES[$type]['number'] ?? null;
    if ($pattern === null) {
        return null;
    }
    $upper = strtr(mb_strtoupper($text), ["\n" => ' ']);
    foreach ([$upper, preg_replace('/(?<=\d) (?=\d)/', '', $upper)] as $candidate) {
        if (preg_match($pattern, $candidate, $m)) {
            return preg_replace('/[^A-Z0-9]/', '', $m[0]);
        }
    }
    return null;
}

/** Ways a birth date is printed on Philippine IDs, as space-separated upper-case words. */
function id_screen_date_forms(string $dob): array
{
    $t = strtotime($dob);
    if (!$t) {
        return [];
    }
    [$y, $m, $d] = [date('Y', $t), date('m', $t), date('d', $t)];
    $dn = (string) (int) $d;
    $full = strtoupper(date('F', $t));
    $short = strtoupper(date('M', $t));
    $forms = ["$y $m $d", "$d $m $y", "$m $d $y", $y . $m . $d, substr($y, 2) . $m . $d];
    foreach ([$d, $dn] as $day) {
        foreach ([$full, $short] as $mon) {
            array_push($forms, "$mon $day $y", "$day $mon $y");
        }
    }
    return array_values(array_unique($forms));
}

/** IDs that have an official online check a person must do by hand (no public interface for a program). */
const ID_SCREEN_STAFF_STEPS = [
    'PhilSys ID' => [
        'button' => 'I checked the PhilSys QR code',
        'text' => 'Scan the QR code on the card (or in the uploaded photo) with PhilSys Check. It should report the ID as valid, and the name it shows should match the registration. A photo or screenshot may not scan; if so, say so in the reason when you reject.',
        'url' => 'https://verify.philsys.gov.ph',
        'link' => 'Open PhilSys Check',
    ],
    "Voter's ID/Certification" => [
        'button' => 'I checked the voter record',
        'text' => "Look the person up in COMELEC's online Precinct Finder and compare the name and place of registration. A voter who is not found is not proof of anything, because the record may be under another spelling or place.",
        'url' => null,
        'link' => null,
    ],
    'Senior Citizen ID' => [
        'button' => 'I checked the senior citizen ID',
        'text' => "The resident may upload the OSCA card or a screenshot of the Digital NSCID from the eGov PH app; NCSC accepts both. NCSC has no public lookup, so check that the name and birth date match the registration and the holder is 60 or older. If in doubt, ask the resident to show the live Digital ID screen in the eGov PH app at the hall, or confirm with the OSCA.",
        'url' => 'https://www.ncsc.gov.ph/ncsid',
        'link' => 'Open the NCSC Digital NSCID page',
    ],
];
