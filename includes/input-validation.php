<?php
/**
 * Shared server-side checks for census personal details, so the survey, BHW intake, Resident Records
 * and registration apply the same rules. The limits mirror the column sizes (names and email
 * VARCHAR(50), contact number VARCHAR(20), ...): the survey keeps answers as JSON until verified, so
 * an over-long value would otherwise break, or be silently truncated, at the merge.
 * Each helper returns an error string (or null / [] when fine). Browser maxlength and pattern
 * attributes are only a convenience; these are the real checks.
 */

const INPUT_NAME_MAX = 50;       // resident_records.firstname / midname / lastname
const INPUT_TEXT_MAX = 50;       // religion, nationality, sitio, house_no, precinct_no, national_id_no
const INPUT_OCCUPATION_MAX = 255; // the column is LONGTEXT; no reason to accept more than a line
const INPUT_EMAIL_MAX = 50;      // resident_records.email is VARCHAR(50)
const INPUT_CONTACT_MAX = 20;    // resident_records.contact_no is VARCHAR(20)
const INPUT_MIN_BIRTH_YEAR = 1900;

/** A person's name: letters (any language), spaces, periods, hyphens, apostrophes. */
function input_name_error(string $label, ?string $value, bool $required = true): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return $required ? "{$label} is required." : null;
    }
    if (mb_strlen($value) > INPUT_NAME_MAX) {
        return "{$label} must be at most " . INPUT_NAME_MAX . ' characters.';
    }
    if (!preg_match('/^\p{L}[\p{L}\p{M} .\'’\-]*$/u', $value)) {
        return "{$label} can only contain letters, spaces, periods, hyphens and apostrophes.";
    }
    return null;
}

/** A plain text field with a length cap and no control characters. */
function input_text_error(string $label, ?string $value, int $max = INPUT_TEXT_MAX): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    if (mb_strlen($value) > $max) {
        return "{$label} must be at most {$max} characters.";
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
        return "{$label} contains characters that aren't allowed.";
    }
    return null;
}

/** A government ID number: letters, digits, spaces, hyphens, slashes. */
function input_id_number_error(?string $value): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    if (mb_strlen($value) > INPUT_TEXT_MAX) {
        return 'Government ID number must be at most ' . INPUT_TEXT_MAX . ' characters.';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/', $value)) {
        return 'Government ID number can only contain letters, digits, spaces, hyphens and slashes.';
    }
    return null;
}

/**
 * Normalize a Philippine contact number.
 *   mobile   09171234567 / +63 917 123 4567 / 63917... -> 09171234567
 *   landline 0 + area code + number (043 123 4567)      -> digits only, as typed
 * Returns null when it is neither (typos, letters, too short).
 */
function input_normalize_ph_contact(?string $raw): ?string
{
    $s = preg_replace('/[\s\-().]/', '', trim((string) $raw));
    if (preg_match('/^(?:\+?63|0)(9\d{9})$/', $s, $m)) {
        return '0' . $m[1];
    }
    if (preg_match('/^0(?!9)\d{8,10}$/', $s)) {
        return $s;
    }
    return null;
}

/**
 * Validate and normalize a contact number.
 *
 * @return array{0: ?string, 1: ?string} [error, normalized value or null]
 */
function input_contact_check(?string $raw, bool $required = false): array
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return [$required ? 'Contact number is required.' : null, null];
    }
    $n = input_normalize_ph_contact($raw);
    if ($n === null) {
        return ['Contact number must be a Philippine mobile number like 09123456789 (or a landline with its area code).', null];
    }
    return [null, $n];
}

/** Email: valid and short enough for resident_records.email. */
function input_email_error(?string $value, bool $required = true): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return $required ? 'Please enter a valid email address.' : null;
    }
    if (mb_strlen($value) > INPUT_EMAIL_MAX) {
        return 'Email address must be at most ' . INPUT_EMAIL_MAX . ' characters.';
    }
    return is_valid_email($value) ? null : 'Please enter a valid email address.';
}

/** Date of birth: a real date, not in the future, not before 1900. */
function input_dob_error(?string $dob, bool $required = true): ?string
{
    $dob = trim((string) $dob);
    if ($dob === '') {
        return $required ? 'Date of birth is required.' : null;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $dob);
    if (!$dt || $dt->format('Y-m-d') !== $dob) {
        return 'Date of birth is not a valid date.';
    }
    if ($dt > new DateTime()) {
        return 'Date of birth cannot be in the future.';
    }
    if ((int) $dt->format('Y') < INPUT_MIN_BIRTH_YEAR) {
        return 'Date of birth must be in ' . INPUT_MIN_BIRTH_YEAR . ' or later.';
    }
    return null;
}

/** A Philippine postal code is 4 digits. Optional. */
function input_postal_error(?string $postal): ?string
{
    $postal = trim((string) $postal);
    return $postal === '' || preg_match('/^\d{4}$/', $postal) ? null : 'Postal code must be 4 digits, for example ' . DEFAULT_POSTAL_CODE . '.';
}

const VOTING_AGE = 18;

/**
 * Voter details: the status is required from voting age (18), and a registered voter needs a precinct number.
 * A younger person can't be a voter, so the status stays blank for them.
 *
 * @return string[]
 */
function input_voter_errors(?string $dob, ?string $voter_status, ?string $precinct_no): array
{
    $errors = [];
    $birth = DateTime::createFromFormat('Y-m-d', trim((string) $dob));
    $adult = $birth && $birth->format('Y-m-d') === trim((string) $dob) && $birth->diff(new DateTime())->y >= VOTING_AGE;
    if ($adult && $voter_status === null) {
        $errors[] = 'Voter status is required for a person aged ' . VOTING_AGE . ' or older.';
    }
    if ($voter_status === 'Registered' && $precinct_no === null) {
        $errors[] = 'Precinct number is required for a registered voter.';
    }
    return $errors;
}

const INPUT_PASSWORD_MIN = 8;
const INPUT_PASSWORD_MAX = 64;

/** Why a chosen password is not acceptable, or null. Same rules as the checklist in assets/js/ui.js (bindFieldRule). */
function input_password_error(string $password, string $username = ''): ?string
{
    $len = mb_strlen($password);
    if ($len < INPUT_PASSWORD_MIN || $len > INPUT_PASSWORD_MAX) {
        return 'Password must be ' . INPUT_PASSWORD_MIN . ' to ' . INPUT_PASSWORD_MAX . ' characters.';
    }
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9\s]/', $password)) {
        return 'Password must include a lowercase letter, an uppercase letter, a number and a symbol.';
    }
    if (mb_strlen($username) >= 3 && stripos($password, $username) !== false) {
        return 'Password must not contain your username.';
    }
    return null;
}

/** Username: 4 to 30 letters, digits, dots, hyphens, underscores; starts and ends with a letter or digit. */
function input_username_error(string $username): ?string
{
    if (!preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9._-]{2,28}[A-Za-z0-9])$/', $username)) {
        return 'Username must be 4 to 30 characters: letters, digits, periods, hyphens and underscores, starting and ending with a letter or digit.';
    }
    return null;
}
