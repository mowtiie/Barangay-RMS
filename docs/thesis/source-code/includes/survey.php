<?php

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/place-of-birth.php';
require_once __DIR__ . '/input-validation.php';
require_once __DIR__ . '/census-fields.php';

const SURVEY_VIA_ONLINE = 'Online';
const SURVEY_VIA_BHW    = 'BHW-Assisted';

const SURVEY_GENDERS         = ['Male', 'Female'];
const SURVEY_CIVIL_STATUSES  = ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'];
const SURVEY_VOTER_STATUSES  = ['Registered', 'Not Registered'];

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

    return $labels + census_extra_labels();
}

function survey_save_value(array $data, string $f)
{
    if (array_key_exists($f, $data)) {
        return $data[$f];
    }
    return array_key_exists($f, census_extra_labels()) ? census_extra_default($f) : null;
}

function survey_update_fields(array $data): array
{
    $extras = census_extra_labels();
    return array_values(array_filter(
        array_keys(survey_field_labels()),
        static fn (string $f) => !array_key_exists($f, $extras) || array_key_exists($f, $data)
    ));
}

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

    [$census_errors, $census] = census_extra_validate($post);
    $errors = array_merge($errors, $census_errors);
    $d = array_merge($d, $census);

    return [$errors, $d];
}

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

function survey_status_badge_color(?string $status): string
{
    return match ($status) {
        VERIFICATION_PENDING  => 'var(--color-warning)',
        VERIFICATION_VERIFIED => 'var(--color-success)',
        VERIFICATION_REJECTED => 'var(--color-danger)',
        default                => 'var(--color-text-light)',
    };
}

const SURVEY_PHOTO_DIR = 'survey-photos';
const SURVEY_PHOTO_MIME = ['image/jpeg', 'image/png', 'image/webp'];

function survey_photo_store(array $file): array
{
    $result = handle_image_upload($file, SURVEY_PHOTO_DIR, SURVEY_PHOTO_MIME);
    if (!$result['ok'] && str_starts_with((string) $result['error'], 'Unsupported')) {
        $result['error'] = 'The photo must be a JPG, PNG, or WebP image.';
    }
    return $result;
}

function survey_photo_file(?string $relativePath): ?string
{
    if (!$relativePath || str_contains($relativePath, '..') || !str_starts_with($relativePath, SURVEY_PHOTO_DIR . '/')) {
        return null;
    }
    $full = dirname(__DIR__) . '/uploads/' . $relativePath;
    return is_file($full) ? $full : null;
}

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

function survey_photo_delete(?string $relativePath): void
{
    if ($full = survey_photo_file($relativePath)) {
        @unlink($full);
    }
}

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
