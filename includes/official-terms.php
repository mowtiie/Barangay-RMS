<?php
/** Longest allowed term (in years) per Barangay Employee position, first match wins. Elected: 5 years (RA 12326); the appointed Secretary and Treasurer: 4. */

/** Positions offered in the Position drop-down; anything else is typed under "Other". */
const OFFICIAL_POSITIONS = [
    'Punong Barangay', 'Barangay Kagawad', 'Barangay Secretary', 'Barangay Treasurer',
    'SK Chairperson', 'SK Kagawad', 'Barangay Tanod',
];
const OFFICIAL_POSITION_OTHER = 'other';

/** Position from the drop-down (position_choice) plus the typed text when Other was chosen. */
function official_position_from_post(array $post): string
{
    $choice = trim((string) ($post['position_choice'] ?? ''));
    if ($choice === OFFICIAL_POSITION_OTHER) {
        return trim((string) ($post['position_other'] ?? ''));
    }
    return in_array($choice, OFFICIAL_POSITIONS, true) ? $choice : '';
}

const OFFICIAL_TERM_DEFAULT_YEARS = 5;
const OFFICIAL_TERM_RULES = [
    ['\b(sk|sangguniang kabataan)\b', 5],
    ['\b(secretary|treasurer)\b', 4],
];

function official_term_max_years(string $position): int
{
    foreach (OFFICIAL_TERM_RULES as [$pattern, $years]) {
        if (preg_match('/' . $pattern . '/i', $position)) {
            return $years;
        }
    }
    return OFFICIAL_TERM_DEFAULT_YEARS;
}

/** Offices with exactly one holder at a time. */
function official_is_single_seat(string $position): bool
{
    return in_array(mb_strtolower(trim($position)), ['punong barangay', 'barangay secretary', 'barangay treasurer', 'sk chairperson'], true);
}
