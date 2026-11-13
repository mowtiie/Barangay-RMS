<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php'; // CBMR household facility option lists (2026-10-09)

require_login();  // per-action gate is in the switch below (module 2.8.4)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/admin/households/index.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Your session expired or this form was submitted incorrectly. Please go back and try again.');
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        require_permission('households.add');
        handle_add();
        break;
    case 'edit':
        require_permission('households.edit');
        handle_edit();
        break;
    case 'archive':
        require_permission('households.archive');
        handle_archive();
        break;
    case 'bulk_archive':
        require_permission('households.archive');
        bulk_archive_records(
            'households',
            ['household_number'],
            static fn (array $r) => 'Archived household: ' . $r['household_number'] . ' (#' . $r['id'] . ')',
            'household',
            BASE_URL . '/modules/admin/households/index.php',
            undo_permission: 'households.archive'
        );
        break;
    default:
        http_response_code(400);
        die('Unknown action.');
}

function validate_household_input(array $post, ?string $current_sitio = null): array {
    global $pdo;
    $errors = [];
    $data = [];

    $data['household_number'] = trim($post['household_number'] ?? '');
    $data['address'] = trim($post['address'] ?? '') ?: null;
    [$data['sitio'], $sitio_error] = sitio_resolve($pdo, $post['sitio'] ?? '', $current_sitio);
    if ($sitio_error) {
        $errors[] = $sitio_error;
    }

    if ($data['household_number'] === '') {
        $errors[] = 'Household number is required.';
    }

    $usual = trim((string) ($post['usual_residents'] ?? ''));
    $data['usual_residents'] = null;
    if ($usual === '') {
        $errors[] = 'Enter how many people usually live in this household.';
    } else {
        if (!ctype_digit($usual) || (int) $usual < 1 || (int) $usual > HOUSEHOLD_USUAL_RESIDENTS_MAX) {
            $errors[] = 'People who usually live here must be a whole number from 1 to ' . HOUSEHOLD_USUAL_RESIDENTS_MAX . '.';
        } else {
            $data['usual_residents'] = (int) $usual;
        }
    }

    // CBMR household facts (includes/census-fields.php); each is optional.
    $data['toilet_type'] = household_facility_value($post['toilet_type'] ?? '', HOUSEHOLD_TOILET_TYPES, 'toilet type', $errors);
    $data['water_source'] = household_facility_value($post['water_source'] ?? '', HOUSEHOLD_WATER_SOURCES, 'water source', $errors);
    $data['garbage_disposal'] = household_facility_value($post['garbage_disposal'] ?? '', HOUSEHOLD_GARBAGE_DISPOSALS, 'garbage disposal', $errors);

    return [$errors, $data];
}

/** facilities_updated_at: now if any fact was entered and it differs from what is saved, else leave it as it was. */
function facilities_stamp(array $data, ?array $existing): ?string
{
    $facts = ['toilet_type', 'water_source', 'garbage_disposal'];
    $any = false;
    $changed = false;
    foreach ($facts as $f) {
        $any = $any || $data[$f] !== null;
        $changed = $changed || ($existing === null ? $data[$f] !== null : $data[$f] !== $existing[$f]);
    }
    if ($changed && $any) {
        return date('Y-m-d H:i:s');
    }
    return $existing['facilities_updated_at'] ?? null;
}

function handle_add(): void {
    global $pdo;

    [$errors, $data] = validate_household_input($_POST);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/households/form.php');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO households
                (household_number, address, sitio, usual_residents, toilet_type, water_source, garbage_disposal, facilities_updated_at, date_added)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['household_number'],
            $data['address'],
            $data['sitio'],
            $data['usual_residents'],
            $data['toilet_type'],
            $data['water_source'],
            $data['garbage_disposal'],
            facilities_stamp($data, null),
        ]);

        $new_id = $pdo->lastInsertId();

        log_activity(
            (int)$_SESSION['user_id'],
            'Added household: ' . $data['household_number'] . " (#$new_id)"
        );

        redirect(BASE_URL . '/modules/admin/households/index.php', 'Household added successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Add household failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/households/form.php');
    }
}

function handle_edit(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing household id.');
    }

    $stmt = $pdo->prepare('SELECT * FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        http_response_code(404);
        die('Household not found or already archived.');
    }

    [$errors, $data] = validate_household_input($_POST, $existing['sitio'] ?? null);

    if (!empty($errors)) {
        flash_form_errors($errors, $_POST);
        redirect(BASE_URL . '/modules/admin/households/form.php?id=' . $id);
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE households SET household_number = ?, address = ?, sitio = ?, usual_residents = ?,
                toilet_type = ?, water_source = ?, garbage_disposal = ?, facilities_updated_at = ?,
                date_modified = NOW() WHERE id = ?'
        );
        $stmt->execute([
            $data['household_number'],
            $data['address'],
            $data['sitio'],
            $data['usual_residents'],
            $data['toilet_type'],
            $data['water_source'],
            $data['garbage_disposal'],
            facilities_stamp($data, $existing),
            $id,
        ]);

        log_activity(
            (int)$_SESSION['user_id'],
            'Edited household: ' . $data['household_number'] . " (#$id)"
        );

        redirect(BASE_URL . '/modules/admin/households/index.php', 'Household updated successfully.', 'success');
    } catch (PDOException $e) {
        error_log('Edit household failed: ' . $e->getMessage());
        flash_form_errors(['Something went wrong while saving. Please try again.'], $_POST);
        redirect(BASE_URL . '/modules/admin/households/form.php?id=' . $id);
    }
}

function handle_archive(): void {
    global $pdo;

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        die('Missing household id.');
    }

    $stmt = $pdo->prepare('SELECT household_number FROM households WHERE id = ? AND archive IS NULL');
    $stmt->execute([$id]);
    $household = $stmt->fetch();

    if (!$household) {
        http_response_code(404);
        die('Household not found or already archived.');
    }

    $stmt = $pdo->prepare('UPDATE households SET archive = NOW() WHERE id = ?');
    $stmt->execute([$id]);

    log_activity(
        (int)$_SESSION['user_id'],
        'Archived household: ' . $household['household_number'] . " (#$id)"
    );

    redirect(BASE_URL . '/modules/admin/households/index.php', 'Household archived.', 'success');
}
