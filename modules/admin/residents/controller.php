<?php
/**
 * Reference pattern for the CRUD modules (Officials, Households and Blotters copy it): index.php /
 * form.php / _form.php only render, and this controller is the ONLY writer, dispatched by ?action=
 * (add, edit, archive, set_status, ...).
 * - POST-only and CSRF-checked first. Each case calls require_permission('residents.<action>') before
 *   any query; require_login() at the top only proves someone is signed in. Hiding a menu link is never
 *   enough, since a request can POST straight here.
 * - Prepared statements only (CLAUDE.md).
 * - Archive is a soft delete (`archive` = NOW(); active means archive IS NULL): past documents,
 *   blotters and transactions still point at the resident, and an accidental archive can be undone.
 * - Every case logs with log_activity() AFTER the write succeeds, so a failed save never leaves a
 *   misleading entry.
 * - validate_resident_input() repeats the browser's checks on purpose: client-side JS can be bypassed,
 *   so the server is the only enforcement.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php'; // shared name / contact / length rules (2026-10)
require_once __DIR__ . '/../../../includes/census-fields.php'; // employment, education and sector flags (2026-10)

// Any logged-in staff member gets past this line; the actual gate is
// per-action, below (require_permission in each case), module 2.8.4.
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/residents/index.php');
    exit;
}

// CSRF check happens before ANYTHING else touches $_POST or the
// database, a request without a valid, session-matched token is
// rejected outright, no matter which action it claims to be.
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('residents.add');
        handle_add();
        break;
    case 'edit':
        require_permission('residents.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('residents.archive');
        handle_archive();
        break;
    case 'revoke_devices':
        require_permission('residents.edit');
        handle_revoke_devices();
        break;
    case 'set_status':
        require_permission('residents.weed');
        handle_set_status();
        break;
    case 'bulk_archive':
        require_permission('residents.archive');
        bulk_archive_records(
            'resident_records',
            [],
            static fn (array $r) => 'Archived resident #' . $r['id'],
            'resident',
            BASE_URL . '/modules/admin/residents/index.php'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

/**
 * Re-checks every rule _form.php's JS already checked client-side, plus
 * a couple only the server can verify (does this household_id actually
 * exist right now). Shared by both handle_add() and handle_edit() so
 * the two actions can never validate slightly differently by accident.
 *
 * @return array{0: string[], 1: array} [errors, cleaned $data]
 */
function validate_resident_input(array $post, ?string $current_sitio = null): array {
    global $pdo;
    [$post, $errors] = census_resolve_other_choices($post);
    $data = [];

    $data['firstname'] = trim($post['firstname'] ?? '');
    $data['midname'] = trim($post['midname'] ?? '') ?: null;
    $data['lastname'] = trim($post['lastname'] ?? '');
    $data['dob'] = trim($post['dob'] ?? '') ?: null;
    $data['gender'] = trim($post['gender'] ?? '') ?: null;
    $data['civil_status'] = trim($post['civil_status'] ?? '') ?: null;
    $data['religion'] = trim($post['religion'] ?? '') ?: null;
    $data['nationality'] = trim($post['nationality'] ?? '') ?: null;
    [$pob_errors, $data['pob_city'], $data['pob_province']] = pob_validate($post);
    $errors = array_merge($errors, $pob_errors);
    $data['email'] = trim($post['email'] ?? '') ?: null;
    $data['contact_no'] = trim($post['contact_no'] ?? '') ?: null;
    $data['national_id_no'] = trim($post['national_id_no'] ?? '') ?: null;
    [$data['sitio'], $sitio_error] = sitio_resolve($pdo, $post['sitio'] ?? '', $current_sitio);
    if ($sitio_error) {
        $errors[] = $sitio_error;
    } elseif ($data['sitio'] === null) {
        $errors[] = 'Please choose a sitio.';
    }
    $data['vaccination_status'] = ($post['vaccination_status'] ?? '') !== '' ? (int)$post['vaccination_status'] : null;
    $data['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $data['house_no'] = trim($post['house_no'] ?? '') ?: null;
    $data['postal_code'] = trim($post['postal_code'] ?? '') ?: null;
    $data['voter_status'] = trim($post['voter_status'] ?? '') ?: null;
    $data['precinct_no'] = trim($post['precinct_no'] ?? '') ?: null;
    $data['household_id'] = ($post['household_id'] ?? '') !== '' ? (int)$post['household_id'] : null;

    // Shared rules (includes/input-validation.php), the same ones the
    // survey and registration use: name characters and the database's
    // length limits, email length, a real date of birth, a Philippine
    // contact number (normalized), and caps on the free-text fields.
    foreach ([
        input_name_error('First name', $data['firstname']),
        input_name_error('Middle name', $data['midname'], false),
        input_name_error('Last name', $data['lastname']),
        input_email_error($data['email'], false),
        input_dob_error($data['dob']),
        input_id_number_error($data['national_id_no']),
        input_text_error('Religion', $data['religion']),
        input_text_error('Nationality', $data['nationality']),
        input_text_error('Sitio', $data['sitio']),
        input_text_error('House number', $data['house_no']),
        input_postal_error($data['postal_code']),
        input_text_error('Precinct number', $data['precinct_no']),
        input_text_error('Occupation', $data['occupation'], INPUT_OCCUPATION_MAX),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
    }
    if (!in_array($data['gender'], GENDERS, true)) {
        $errors[] = 'Please choose a gender.';
    }
    if (!in_array($data['civil_status'], CIVIL_STATUSES, true)) {
        $errors[] = 'Please choose a civil status.';
    }
    $errors = array_merge($errors, input_voter_errors($data['dob'], $data['voter_status'], $data['precinct_no']));
    if ($data['religion'] === null) {
        $errors[] = 'Religion is required. Enter "' . RELIGION_NONE . '" if the person has no religion (for example a newborn).';
    }
    if ($data['nationality'] === null) {
        $errors[] = 'Nationality is required.';
    }
    [$contact_error, $contact] = input_contact_check($data['contact_no']);
    if ($contact_error !== null) {
        $errors[] = $contact_error;
    } else {
        $data['contact_no'] = $contact;
    }
    if ($data['vaccination_status'] !== null && ($data['vaccination_status'] < 0 || $data['vaccination_status'] > 3)) {
        $errors[] = 'Please choose a vaccination status from the list.';
    }
    [$vaccine_errors, $data['vaccine_date'], $data['vaccine_brand']] = vaccine_details_validate($data['vaccination_status'], $post);
    $errors = array_merge($errors, $vaccine_errors);
    if ($data['household_id'] !== null) {
        $stmt = $pdo->prepare('SELECT id FROM households WHERE id = ? AND archive IS NULL');
        $stmt->execute([$data['household_id']]);
        if (!$stmt->fetch()) {
            $errors[] = 'Selected household does not exist.';
        }
    }

    // Census extras (2026-10): employment, education, sector flags, includes/census-fields.php.
    [$census_errors, $census] = census_extra_validate($post);
    $errors = array_merge($errors, $census_errors);
    $data = array_merge($data, $census);

    return [$errors, $data];
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_resident_input($_POST);

    // A person who looks like someone already on file: say so, and let the Secretary confirm it is a different person.
    if (empty($errors) && empty($_POST['confirm_new'])) {
        $like = find_similar_residents($pdo, $data, null, true);
        if ($like) {
            $names = implode('; ', array_map('dup_person_label', $like));
            flash_form_errors(['This person looks like someone already on file: ' . $names . '. If it is a different person, tick "This is a different person" and save again.'], $_POST + ['dup_found' => 1]);
            redirect(BASE_URL . '/modules/admin/residents/form.php');
        }
    }

    $image_path = null;
    if (!empty($_FILES['image']['name'])) {
        // Only JPG/PNG for resident ID photos (spec is explicitly
        // narrower here than the general ALLOWED_IMAGE_TYPES constant,
        // which also allows GIF for other upload contexts).
        $upload = handle_image_upload($_FILES['image'], 'resident-ids', ['image/jpeg', 'image/png']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image_path = $upload['path'];
        }
    }

    // One Head per household (includes/census-fields.php).
    if (($head_error = household_head_conflict($pdo, $data['household_id'], $data['position_in_family'])) !== null) {
        $errors[] = $head_error;
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php');
    }

    // Note for Phase 10 (PayMongo): resident_records has no payment
    // fields of its own, nothing to hash here. If a future module
    // ever stores a resident-facing secret (it doesn't today; the
    // resident portal password added in Phase 2 already goes through
    // hash_password()), route it through hash_password() the same way,
    // never store it as-is.
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO resident_records
                (household_id, firstname, midname, lastname, dob, gender, civil_status, religion,
                 nationality, pob_city, pob_province, email, contact_no, national_id_no, sitio, vaccination_status, vaccine_date, vaccine_brand,
                 occupation, house_no, postal_code, image, voter_status, precinct_no,
                 employment_status, educational_attainment, position_in_family, family_no,
                 is_pwd, is_solo_parent, is_ofw, is_osy, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['household_id'], $data['firstname'], $data['midname'], $data['lastname'],
            $data['dob'], $data['gender'], $data['civil_status'], $data['religion'],
            $data['nationality'], $data['pob_city'], $data['pob_province'], $data['email'], $data['contact_no'],
            $data['national_id_no'], $data['sitio'], $data['vaccination_status'], $data['vaccine_date'], $data['vaccine_brand'],
            $data['occupation'], $data['house_no'], $data['postal_code'], $image_path, $data['voter_status'], $data['precinct_no'],
            $data['employment_status'], $data['educational_attainment'],
            $data['position_in_family'], $data['family_no'],
            $data['is_pwd'], $data['is_solo_parent'], $data['is_ofw'], $data['is_osy'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            "Added resident record #$new_id"
        );

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident added successfully.', 'success');
    } catch (PDOException $e) {
        // Never show the user a raw database error (it can leak schema
        // details, e.g. column/table names), log it server-side for
        // whoever's debugging, show the user a generic message instead.
        error_log('Add resident failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing resident id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }

    [$errors, $data] = validate_resident_input($_POST, $existing['sitio'] ?? null);

    $image_path = $existing['image']; // keep the current image unless a new one is uploaded
    if (!empty($_FILES['image']['name'])) {
        $upload = handle_image_upload($_FILES['image'], 'resident-ids', ['image/jpeg', 'image/png']);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image_path = $upload['path'];
            // NOTE: the previous image file (if there was one) is left
            // on disk, orphaned. Cleaning up old uploads on replace is
            // a reasonable future improvement but out of scope here 
            // flag it if disk usage ever becomes a real concern.
        }
    }

    // One Head per household; this resident is not a conflict with themself.
    if (($head_error = household_head_conflict($pdo, $data['household_id'], $data['position_in_family'], $id)) !== null) {
        $errors[] = $head_error;
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE resident_records SET
                household_id = ?, firstname = ?, midname = ?, lastname = ?, dob = ?, gender = ?,
                civil_status = ?, religion = ?, nationality = ?, pob_city = ?, pob_province = ?, email = ?, contact_no = ?,
                national_id_no = ?, sitio = ?, vaccination_status = ?, vaccine_date = ?, vaccine_brand = ?, occupation = ?, house_no = ?, postal_code = ?,
                image = ?, voter_status = ?, precinct_no = ?,
                employment_status = ?, educational_attainment = ?, position_in_family = ?, family_no = ?,
                is_pwd = ?, is_solo_parent = ?, is_ofw = ?, is_osy = ?,
                date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $data['household_id'], $data['firstname'], $data['midname'], $data['lastname'],
            $data['dob'], $data['gender'], $data['civil_status'], $data['religion'],
            $data['nationality'], $data['pob_city'], $data['pob_province'], $data['email'], $data['contact_no'],
            $data['national_id_no'], $data['sitio'], $data['vaccination_status'], $data['vaccine_date'], $data['vaccine_brand'],
            $data['occupation'], $data['house_no'], $data['postal_code'], $image_path, $data['voter_status'], $data['precinct_no'],
            $data['employment_status'], $data['educational_attainment'],
            $data['position_in_family'], $data['family_no'],
            $data['is_pwd'], $data['is_solo_parent'], $data['is_ofw'], $data['is_osy'],
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            "Edited resident record #$id"
        );

        // Portal account's login details (docs/plans/OTP_PLAN.md): an email or
        // mobile number corrected by staff (e.g. the resident lost access
        // to the old one) signs out their remembered devices, needs the
        // new email confirmed by the next login code, and tells the old
        // email address.
        if ($existing['username'] !== null) {
            $email_changed = strcasecmp((string) $existing['email'], (string) $data['email']) !== 0;
            $changed = array_keys(array_filter([
                'email address' => $email_changed,
                'mobile number' => (string) $existing['contact_no'] !== (string) $data['contact_no'],
            ]));
            if ($changed) {
                otp_login_details_changed($pdo, 'resident', $id, $existing['email'], $email_changed, $changed, 'barangay staff');
                log_activity(
                    (int)$_SESSION['user_id'],
                    'Changed portal login details (' . implode(', ', $changed) . ") of resident #$id; remembered devices signed out"
                );
            }
        }

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit resident failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/form.php?id=' . $id);
    }
}

/** Sign out every remembered device of a resident's portal account (docs/plans/OTP_PLAN.md). */
function handle_revoke_devices(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT id FROM resident_records WHERE id = ? AND username IS NOT NULL AND archive IS NULL');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        die('Resident portal account not found.');
    }

    $n = trusted_devices_revoke_all($pdo, 'resident', $id);
    log_activity((int)$_SESSION['user_id'], "Logged out {$n} remembered device(s) of resident #$id");
    redirect(BASE_URL . '/modules/admin/residents/index.php', "Signed out {$n} remembered device" . ($n === 1 ? '' : 's') . '.', 'success');
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing resident id.');
    }

    $stmt = $pdo->prepare('SELECT firstname, lastname FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();

    if (!$resident) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }

    // Soft delete: set archive to NOW() instead of DELETE-ing the row.
    // See the top-of-file comment for why.
    $stmt = $pdo->prepare('UPDATE resident_records SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        "Archived resident record #$id"
    );

    redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident archived.', 'success');
}

/**
 * "Weeding", records a real-world life event on a resident WITHOUT
 * archiving them: Deceased or Moved Out (or a restore back to Active).
 *
 * This is deliberately its own audited action rather than a field on the
 * normal edit form (same reasoning as handle_archive(), see the
 * soft-delete note at the top of this file). `residency_status` is
 * orthogonal to `archive`: a weeded resident stays a first-class record
 * (searchable, still linked to their household and past documents) but
 * drops out of the current population, every resident report, and
 * household member counts. Fully reversible.
 *
 * Only the columns relevant to the chosen status are written; the other
 * branch (and everything, on a restore to Active) is nulled so a
 * re-weed can't inherit stale detail from a previous one.
 */
function handle_set_status(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing resident id.');
    }

    $stmt = $pdo->prepare('SELECT id, firstname, lastname, dob, residency_status FROM resident_records WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $resident = $stmt->fetch();

    if (!$resident) {
        http_response_code(404);
        die('Resident not found or already archived.');
    }

    $new_status = trim($_POST['new_status'] ?? '');
    $valid = ['Active', 'Deceased', 'Moved Out'];
    if (!in_array($new_status, $valid, true)) {
        flash_form_errors(['Please choose a valid residency status.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/status.php?id=' . $id);
    }

    $remarks = trim($_POST['status_remarks'] ?? '') ?: null;

    // Detail columns, default everything to NULL, then fill the branch
    // that applies. A restore to Active leaves them all NULL.
    $date_of_death  = null;
    $place_of_death = null;
    $cause_of_death = null;
    $moved_out_date = null;
    $moved_out_to   = null;

    $errors = [];

    if ($new_status === 'Deceased') {
        $date_of_death = trim($_POST['date_of_death'] ?? '');
        $errors = array_merge($errors, validate_past_date($date_of_death, 'Date of death', $resident['dob']));
        $place_of_death = trim($_POST['place_of_death'] ?? '') ?: null;
        $cause_of_death = trim($_POST['cause_of_death'] ?? '') ?: null;
    } elseif ($new_status === 'Moved Out') {
        $moved_out_date = trim($_POST['moved_out_date'] ?? '');
        $errors = array_merge($errors, validate_past_date($moved_out_date, 'Date moved out', $resident['dob']));
        $moved_out_to = trim($_POST['moved_out_to'] ?? '') ?: null;
    }

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/residents/status.php?id=' . $id);
    }

    // Empty-string dates become NULL for the query.
    $date_of_death  = $date_of_death  ?: null;
    $moved_out_date = $moved_out_date ?: null;

    try {
        $stmt = $pdo->prepare(
            'UPDATE resident_records SET
                residency_status = ?, date_of_death = ?, place_of_death = ?, cause_of_death = ?,
                moved_out_date = ?, moved_out_to = ?, status_remarks = ?,
                status_updated_by = ?, status_updated_at = NOW(), date_modified = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $new_status, $date_of_death, $place_of_death, $cause_of_death,
            $moved_out_date, $moved_out_to, $remarks,
            (int)$_SESSION['user_id'], $id,
        ]);

        // A weeded resident can no longer sign in: forget their remembered devices and unused login codes too, so nothing is left over.
        if ($new_status !== 'Active') {
            $devices = trusted_devices_revoke_all($pdo, 'resident', $id);
            $codes = $pdo->prepare('DELETE FROM otp_codes WHERE resident_id = ? AND consumed_at IS NULL');
            $codes->execute([$id]);
            if ($devices + $codes->rowCount() > 0) {
                log_activity((int)$_SESSION['user_id'], "Logged out {$devices} remembered device(s) and cleared {$codes->rowCount()} login code(s) of weeded resident #$id");
            }
        }

        if ($new_status === 'Active') {
            $log = "Restored resident #$id to Active";
        } elseif ($new_status === 'Deceased') {
            $log = "Marked resident #$id as Deceased, date of death " . $date_of_death;
        } else {
            $log = "Marked resident #$id as Moved Out, date " . $moved_out_date;
        }
        log_activity((int)$_SESSION['user_id'], $log);

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Residency status updated.', 'success');
    } catch (PDOException $e) {
        error_log('Set resident status failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/residents/status.php?id=' . $id);
    }
}

/**
 * Shared date check for the weeding form: required, real calendar date,
 * not in the future, and not before the resident's date of birth.
 *
 * @return string[] error messages (empty if the date is fine)
 */
function validate_past_date(string $value, string $label, ?string $dob): array {
    if ($value === '') {
        return ["$label is required."];
    }
    $d = DateTime::createFromFormat('Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value) {
        return ["$label is not a valid date."];
    }
    if ($d > new DateTime()) {
        return ["$label cannot be in the future."];
    }
    if ($dob) {
        $birth = DateTime::createFromFormat('Y-m-d', $dob);
        if ($birth && $d < $birth) {
            return ["$label cannot be before the resident's date of birth."];
        }
    }
    return [];
}
