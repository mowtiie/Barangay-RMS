<?php
/**
 * Details printed on a document (address, sex, civil status, photo and, for the Barangay ID, the
 * emergency contact), saved on document_request when the request is made
 * (scripts/migrations/migrate-document-details.php): from Resident Records, or as typed for a walk-in
 * who is not in the census.
 * Blotter check for a Barangay Clearance: an open (not Settled, not archived) blotter whose respondent
 * has the same first and last name blocks an online request ("please visit the barangay hall"). At
 * Walk-in Issuance it blocks too unless staff confirm the applicant is a different person
 * (audit-logged with the case numbers). Rule from the Punong Barangay (2026-10-05): an unsettled case
 * blocks a Clearance, a Settled one does not. Blotter parties are stored by name only, so a match can
 * be a different person with the same name.
 */

const DOCREQ_DOCTYPE_CLEARANCE = 'Barangay Clearance';
const DOCREQ_DOCTYPE_INDIGENCY = 'Certificate of Indigency';
const DOCREQ_DOCTYPE_RESIDENCY = 'Certificate of Residency';
const DOCREQ_DOCTYPE_ID        = 'Barangay ID';

/** Documents that print the holder's sex (the Clearance says him/her, the ID card has a Sex line). */
const DOCREQ_SEX_DOCS = [DOCREQ_DOCTYPE_CLEARANCE, DOCREQ_DOCTYPE_ID];


/** "House No. 12, Sitio Ibaba", or '' if neither is known. */
function docreq_format_address(?string $houseNo, ?string $sitio): string
{
    $house = trim((string) $houseNo);
    $sitio = trim((string) $sitio);
    $parts = [];
    if ($house !== '') {
        $parts[] = preg_match('/^\d/', $house) ? 'House No. ' . $house : $house;
    }
    if ($sitio !== '') {
        $parts[] = $sitio;
    }
    return mb_substr(implode(', ', $parts), 0, 150);
}

/**
 * The details to save from a resident_records row (needs gender,
 * civil_status, house_no, sitio, image). The photo is kept only for a
 * Barangay ID, and only if it's a Resident Records photo (uploaded by
 * staff, or a survey photo a reviewer approved).
 *
 * @return array{address: ?string, postal_code: ?string, sex: ?string, civil_status: ?string, photo_path: ?string}
 */
function docreq_details_from_resident(array $res, string $docName): array
{
    $photo = (string) ($res['image'] ?? '');
    $photo_ok = $docName === DOCREQ_DOCTYPE_ID && str_starts_with($photo, 'resident-ids/') && !str_contains($photo, '..');
    return [
        'address'      => docreq_format_address($res['house_no'] ?? null, $res['sitio'] ?? null) ?: null,
        'postal_code'  => ($res['postal_code'] ?? '') !== '' ? $res['postal_code'] : null,
        'sex'          => in_array($docName, DOCREQ_SEX_DOCS, true) && in_array($res['gender'] ?? null, GENDERS, true) ? $res['gender'] : null,
        'civil_status' => in_array($res['civil_status'] ?? null, CIVIL_STATUSES, true) ? $res['civil_status'] : null,
        'photo_path'   => $photo_ok ? $photo : null,
    ];
}

/**
 * Emergency contact from a posted form. Required for a Barangay ID,
 * ignored (null) for anything else: it's a third person's details, so
 * it's only collected where it's printed (RA 10173).
 *
 * @return array{0: string[], 1: ?string, 2: ?string} [errors, name, number]
 */
function docreq_emergency_validate(array $post, string $docName): array
{
    if ($docName !== DOCREQ_DOCTYPE_ID) {
        return [[], null, null];
    }
    $name = trim(preg_replace('/\s+/', ' ', (string) ($post['emergency_name'] ?? '')));
    $number = preg_replace('/[\s\-]+/', '', trim((string) ($post['emergency_contact'] ?? '')));
    $errors = [];
    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Enter the emergency contact person\'s name (up to 100 characters).';
    }
    if (!preg_match('/^0\d{10}$/', $number)) {
        $errors[] = 'Enter the contact number as 11 digits, e.g. 09171234567.';
    }
    return [$errors, $name ?: null, $number ?: null];
}

/**
 * Open blotter cases whose respondent has this first + last name
 * (case- and space-insensitive). Clearance only.
 *
 * @return array<int, array{id: int, title: string, status: string}>
 */
function docreq_pending_blotters(PDO $pdo, string $firstname, string $lastname): array
{
    $first = mb_strtolower(trim(preg_replace('/\s+/', ' ', $firstname)));
    $last = mb_strtolower(trim(preg_replace('/\s+/', ' ', $lastname)));
    if ($first === '' || $last === '') {
        return [];
    }
    $stmt = $pdo->prepare(
        "SELECT id, blotter_title, status FROM blotters
          WHERE archive IS NULL AND (status IS NULL OR status <> 'Settled')
            AND REGEXP_REPLACE(LOWER(TRIM(blotter_to_firstname)), '[[:space:]]+', ' ') = ?
            AND REGEXP_REPLACE(LOWER(TRIM(blotter_to_lastname)), '[[:space:]]+', ' ') = ?
          ORDER BY id"
    );
    $stmt->execute([$first, $last]);
    $out = [];
    foreach ($stmt as $b) {
        $out[] = ['id' => (int) $b['id'], 'title' => (string) $b['blotter_title'], 'status' => (string) $b['status']];
    }
    return $out;
}

/**
 * A Barangay ID's saved photo (a Resident Records photo, uploads/
 * resident-ids/) as a data: URI, or null if there's none, the path isn't
 * one, or the file is gone; the card then prints a "paste photo" box.
 */
function docreq_photo_data_uri(?string $relativePath): ?string
{
    if (!$relativePath || str_contains($relativePath, '..') || !str_starts_with($relativePath, 'resident-ids/')) {
        return null;
    }
    $full = dirname(__DIR__) . '/uploads/' . $relativePath;
    if (!is_file($full)) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return null;
    }
    return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($full));
}

/** Age in whole years on $on (Y-m-d...), or null if the birth date is unknown. */
function docreq_age_on(?string $dob, ?string $on): ?int
{
    if (!$dob) {
        return null;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime($on ?: 'now'))->y;
    } catch (Exception $e) {
        return null;
    }
}
