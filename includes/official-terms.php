<?php
/**
 * Longest allowed term (in years) per Barangay Employee position. Patterns have no delimiters so the
 * form's script can build the same RegExp. First match wins. Elected positions: 5 years (RA 12326);
 * the appointed Secretary and Treasurer: 4 years.
 */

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
