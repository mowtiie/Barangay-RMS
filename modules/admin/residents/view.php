<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/survey-rounds.php';
require_once __DIR__ . '/../../../includes/round-assignments.php';

if (!has_permission('residents.view')) {
    require_permission('residents.detail');
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing resident id.');
}

$stmt = $pdo->prepare(
    'SELECT r.*, h.household_number, h.sitio AS household_sitio
       FROM resident_records r
       LEFT JOIN households h ON h.id = r.household_id
      WHERE r.id = ? AND r.archive IS NULL'
);
$stmt->execute([$id]);
$r = $stmt->fetch();

// A role without the Residents list (the Health Worker) opens only a resident of a household it covers, and sees the roster
// fields only: no contact details, ID number, voter or health records.
$full_view = has_permission('residents.view');
if (!$r || (!$full_view && ($r['household_id'] === null
    || !staff_covers_household($pdo, (int) $_SESSION['user_id'], ['household_number' => $r['household_number'], 'sitio' => $r['household_sitio']])))) {
    http_response_code(404);
    die('Resident not found.');
}

log_record_view('resident', $id);

$sectors = array_keys(array_filter([
    'Person with disability' => $r['is_pwd'], 'Solo parent' => $r['is_solo_parent'],
    'Overseas Filipino worker' => $r['is_ofw'], 'Out-of-school youth' => $r['is_osy'],
]));

$sections = [
    ['Personal Information', [
        'First name' => $r['firstname'], 'Middle name' => $r['midname'], 'Last name' => $r['lastname'],
        'Date of birth' => record_view_date($r['dob']), 'Place of birth' => pob_format($r['pob_city'], $r['pob_province']),
        'Gender' => $r['gender'], 'Civil status' => $r['civil_status'], 'Religion' => $r['religion'],
        'Nationality' => $r['nationality'], 'Occupation' => $r['occupation'],
    ]],
    ['Contact Information', ['Email' => $r['email'], 'Contact number' => $r['contact_no']]],
    ['Address & Household', [
        'Sitio' => $r['sitio'], 'House number' => $r['house_no'], 'Postal code' => $r['postal_code'], 'Household' => $r['household_number'],
        'Role in the family' => $r['position_in_family'], 'Family in the house' => $r['family_no'],
    ]],
    ['Civic & Health Records', [
        'Government ID number' => $r['national_id_no'], 'Voter status' => $r['voter_status'],
        'Precinct number' => $r['precinct_no'], 'Vaccination status' => $r['vaccination_status'],
        'Latest dose' => record_view_date($r['vaccine_date']), 'Vaccine brand' => $r['vaccine_brand'],
    ]],
    ['Employment, Education & Sectors', [
        'Employment status' => $r['employment_status'], 'Highest education reached' => $r['educational_attainment'],
        'Sectors' => implode(', ', $sectors),
    ]],
    ['Record Status', [
        'Verification' => $r['verification_status'], 'Verified on' => record_view_date($r['verified_date']),
        'Residency' => $r['residency_status'],
    ]],
];
if ($r['residency_status'] === 'Deceased') {
    $sections[] = ['Deceased', [
        'Date of death' => record_view_date($r['date_of_death']), 'Place of death' => $r['place_of_death'],
        'Cause of death' => $r['cause_of_death'], 'Remarks' => $r['status_remarks'],
    ]];
} elseif ($r['residency_status'] === 'Moved Out') {
    $sections[] = ['Moved out', [
        'Date moved out' => record_view_date($r['moved_out_date']), 'Moved to' => $r['moved_out_to'],
        'Remarks' => $r['status_remarks'],
    ]];
}
$sections[] = ['Record', ['Added' => record_view_date($r['date_added'], 'F j, Y g:i A'), 'Agreed to the Terms and Privacy Policy' => !empty($r['consent_at']) ? 'Version ' . (int) $r['consent_version'] . ', ' . record_view_date($r['consent_at'], 'F j, Y g:i A') : ($r['username'] !== null ? 'Before consent tracking' : ''), 'Last updated' => record_view_date($r['date_modified'], 'F j, Y g:i A')]];

// The roster fields only for a role without the Residents list.
if (!$full_view) {
    $roster_rows = ['Personal Information' => ['First name', 'Middle name', 'Last name', 'Date of birth', 'Gender', 'Civil status', 'Occupation']];
    $whole_sections = ['Address & Household', 'Employment, Education & Sectors'];
    $sections = array_values(array_filter(array_map(function (array $section) use ($roster_rows, $whole_sections) {
        [$legend, $rows] = $section;
        if (isset($roster_rows[$legend])) {
            return [$legend, array_intersect_key($rows, array_flip($roster_rows[$legend]))];
        }
        return in_array($legend, $whole_sections, true) ? $section : null;
    }, $sections)));
}

$actions = [];
if (has_permission('residents.edit')) {
    $actions[] = ['label' => 'Edit', 'href' => 'form.php?id=' . $id, 'class' => 'btn-primary'];
}
if ($r['household_id'] !== null && has_permission('households.view')) {
    $actions[] = ['label' => 'Household members', 'href' => '../households/view-members.php?id=' . (int) $r['household_id']];
}

render_record_view([
    'title'      => 'Resident Record',
    'sidebar'    => 'residents',
    'heading'    => trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname']),
    'sub'        => $full_view ? 'Read-only record' : 'Read-only roster details',
    'back_href'  => has_permission('residents.view') ? 'index.php' : '../households/index.php',
    'back_label' => has_permission('residents.view') ? 'Back to residents' : 'Back to households',
    'photo'      => $full_view && $r['image'] ? BASE_URL . '/uploads/' . $r['image'] : '',
    'actions'    => $actions,
    'sections'   => $sections,
]);
