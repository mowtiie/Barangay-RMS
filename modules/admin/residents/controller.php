<?php
/**
 * =====================================================================
 * RESIDENT RECORDS CONTROLLER  modules/admin/residents/controller.php
 * =====================================================================
 * THIS IS THE REFERENCE PATTERN. Officials & Staff, Household Records,
 * and Blotter Records (built next) copy this exact file structure and
 * logic: index.php / form.php / controller.php, with controller.php as
 * the ONLY file that ever writes to the database for that module. Read
 * this whole comment block before replicating it.
 *
 * -----------------------------------------------------------------
 * WHY A SEPARATE CONTROLLER FILE, INSTEAD OF EACH FORM HANDLING ITS
 * OWN POST?
 * -----------------------------------------------------------------
 * form.php only ever RENDERS a form (GET) or bounces straight back here
 * (its <form action="controller.php?..."> points here, not at itself).
 * Every actual database write for this module goes through this one
 * file, dispatched by a `?action=` query param (add / edit / archive).
 * That means:
 *   - There's exactly ONE place to check "is this method POST", "is
 *     the CSRF token valid", and "is this role allowed" for every
 *     write this module can make  not one copy per form.
 *   - form.php stays pure display logic, easy to read top to bottom
 *     without hunting for where the INSERT happens.
 *   - When something goes wrong, "check controller.php" is always the
 *     right first move, for any module built this way.
 *
 * -----------------------------------------------------------------
 * WHY PREPARED STATEMENTS FOR EVERY QUERY BELOW
 * -----------------------------------------------------------------
 * Every SQL statement here uses $pdo->prepare(...) with `?`
 * placeholders, then passes actual values separately via ->execute([...]).
 * The placeholder and the value are sent to MySQL as two independent
 * things  MySQL is told "here is the query SHAPE" first, then
 * separately "here are the values to plug in," so a value can never be
 * reinterpreted as SQL syntax no matter what a user types into a form
 * field (e.g. a lastname of `'; DROP TABLE resident_records; --`
 * is just treated as a literal, harmless string). Building a query by
 * concatenating strings together  "...WHERE id = " . $_GET['id']  is
 * exactly what makes SQL injection possible, and CLAUDE.md requires
 * prepared statements everywhere in this project with no exceptions.
 *
 * -----------------------------------------------------------------
 * WHY SOFT-DELETE (archive) INSTEAD OF ACTUALLY DELETING THE ROW
 * -----------------------------------------------------------------
 * "Archiving" a resident sets the `archive` column to the current
 * timestamp instead of running DELETE FROM resident_records. A row is
 * considered active when `archive IS NULL`; every SELECT elsewhere in
 * this module filters on that. We never hard-delete a record table row
 * because:
 *   - Census/resident data has real legal and record-keeping weight 
 *     a resident record referenced by past document requests, blotter
 *     entries, or transactions shouldn't just vanish, or those other
 *     records would point at nothing.
 *   - Mistakes happen. Soft-delete means an accidental archive can be
 *     undone (by setting archive back to NULL)  a real DELETE cannot.
 *   - The archive TIMESTAMP itself is useful data: it tells you WHEN a
 *     record was retired, not just that it was.
 *
 * -----------------------------------------------------------------
 * HOW THE ACCESS CHECK WORKS HERE (module 2.8.4)
 * -----------------------------------------------------------------
 * require_login() at the top only proves "some staff member is signed
 * in" (and runs the H3 session revalidation). The REAL gate is
 * per-action: each switch case below calls
 * require_permission('residents.<action>') before doing anything, and
 * the System Administrator can turn those on/off per role in the Role
 * Permissions matrix. The seeded default is Chairman + Secretary for
 * every residents.* action; the Administrator is never granted any of
 * them (an IT role has no reason to touch resident PII  2026-09
 * adviser revision); a BHW encodes residents through the survey path,
 * not here. A failed check 403s (and logs to the audit trail) before
 * any query runs. "Hide the menu link" is never enough  a disallowed
 * request can still POST straight to this URL.
 *
 * -----------------------------------------------------------------
 * WHY WE LOG EVERY ACTION
 * -----------------------------------------------------------------
 * Every branch below calls log_activity() after a successful write.
 * That feeds the Audit Trail report (2.7)  CLAUDE.md requires every
 * state-changing action to leave a trail, and the Barangay Chairman's
 * role exists partly to review that trail. Logging
 * happens AFTER the write succeeds (not before), so a failed save
 * never produces a misleading "Added resident" log entry for a
 * resident that isn't actually in the database.
 *
 * -----------------------------------------------------------------
 * WHY VALIDATE ON BOTH THE CLIENT AND THE SERVER
 * -----------------------------------------------------------------
 * _form.php's <script> checks required fields/email format/date
 * validity in the browser, for instant feedback without a round trip.
 * validate_resident_input() below checks the EXACT SAME rules again,
 * because client-side JS can always be bypassed  disabled JS, a
 * hand-crafted POST via curl, or the browser's dev tools editing the
 * DOM before submit. The server is the only copy of this logic we
 * actually control, so it's the only copy that can be trusted; the
 * client-side check exists purely for a nicer user experience, not as
 * real enforcement.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/input-validation.php'; // shared name / contact / length rules (2026-10)
require_once __DIR__ . '/../../../includes/census-fields.php'; // employment, education and sector flags (2026-10)

// Any logged-in staff member gets past this line; the actual gate is
// per-action, below (require_permission in each case)  module 2.8.4.
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/residents/index.php');
    exit;
}

// CSRF check happens before ANYTHING else touches $_POST or the
// database  a request without a valid, session-matched token is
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
function validate_resident_input(array $post): array {
    global $pdo;
    $errors = [];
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
    $data['sitio'] = trim($post['sitio'] ?? '') ?: null;
    $data['vaccination_status'] = ($post['vaccination_status'] ?? '') !== '' ? (int)$post['vaccination_status'] : null;
    $data['occupation'] = trim($post['occupation'] ?? '') ?: null;
    $data['house_no'] = trim($post['house_no'] ?? '') ?: null;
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
        input_dob_error($data['dob'], false),
        input_id_number_error($data['national_id_no']),
        input_text_error('Religion', $data['religion']),
        input_text_error('Nationality', $data['nationality']),
        input_text_error('Sitio', $data['sitio']),
        input_text_error('House number', $data['house_no']),
        input_text_error('Precinct number', $data['precinct_no']),
        input_text_error('Occupation', $data['occupation'], INPUT_OCCUPATION_MAX),
    ] as $problem) {
        if ($problem !== null) {
            $errors[] = $problem;
        }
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
    if ($data['household_id'] !== null) {
        $stmt = $pdo->prepare('SELECT id FROM households WHERE id = ? AND archive IS NULL');
        $stmt->execute([$data['household_id']]);
        if (!$stmt->fetch()) {
            $errors[] = 'Selected household does not exist.';
        }
    }

    // Census extras (2026-10): employment, education, sector flags  includes/census-fields.php.
    [$census_errors, $census] = census_extra_validate($post);
    $errors = array_merge($errors, $census_errors);
    $data = array_merge($data, $census);

    return [$errors, $data];
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_resident_input($_POST);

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
    // fields of its own  nothing to hash here. If a future module
    // ever stores a resident-facing secret (it doesn't today; the
    // resident portal password added in Phase 2 already goes through
    // hash_password()), route it through hash_password() the same way,
    // never store it as-is.
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO resident_records
                (household_id, firstname, midname, lastname, dob, gender, civil_status, religion,
                 nationality, pob_city, pob_province, email, contact_no, national_id_no, sitio, vaccination_status,
                 occupation, house_no, image, voter_status, precinct_no,
                 employment_status, educational_attainment, position_in_family, family_no,
                 is_pwd, is_solo_parent, is_ofw, is_osy, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['household_id'], $data['firstname'], $data['midname'], $data['lastname'],
            $data['dob'], $data['gender'], $data['civil_status'], $data['religion'],
            $data['nationality'], $data['pob_city'], $data['pob_province'], $data['email'], $data['contact_no'],
            $data['national_id_no'], $data['sitio'], $data['vaccination_status'],
            $data['occupation'], $data['house_no'], $image_path, $data['voter_status'], $data['precinct_no'],
            $data['employment_status'], $data['educational_attainment'],
            $data['position_in_family'], $data['family_no'],
            $data['is_pwd'], $data['is_solo_parent'], $data['is_ofw'], $data['is_osy'],
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            "Added resident #$new_id"
        );

        redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident added successfully.', 'success');
    } catch (PDOException $e) {
        // Never show the user a raw database error (it can leak schema
        // details, e.g. column/table names)  log it server-side for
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

    [$errors, $data] = validate_resident_input($_POST);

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
                national_id_no = ?, sitio = ?, vaccination_status = ?, occupation = ?, house_no = ?,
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
            $data['national_id_no'], $data['sitio'], $data['vaccination_status'],
            $data['occupation'], $data['house_no'], $image_path, $data['voter_status'], $data['precinct_no'],
            $data['employment_status'], $data['educational_attainment'],
            $data['position_in_family'], $data['family_no'],
            $data['is_pwd'], $data['is_solo_parent'], $data['is_ofw'], $data['is_osy'],
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            "Edited resident #$id"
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
    log_activity((int)$_SESSION['user_id'], "Signed out {$n} remembered device(s) of resident #$id");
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
        "Archived resident #$id"
    );

    redirect(BASE_URL . '/modules/admin/residents/index.php', 'Resident archived.', 'success');
}

/**
 * "Weeding"  records a real-world life event on a resident WITHOUT
 * archiving them: Deceased or Moved Out (or a restore back to Active).
 *
 * This is deliberately its own audited action rather than a field on the
 * normal edit form (same reasoning as handle_archive()  see the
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

    // Detail columns  default everything to NULL, then fill the branch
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

        if ($new_status === 'Active') {
            $log = "Restored resident #$id to Active";
        } elseif ($new_status === 'Deceased') {
            $log = "Marked resident #$id as Deceased  date of death " . $date_of_death;
        } else {
            $log = "Marked resident #$id as Moved Out  date " . $moved_out_date;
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
