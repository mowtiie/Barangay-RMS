<?php

require_once __DIR__ . '/../../../includes/init.php';

if (!has_permission('residents.view')) {
    require_permission('residents.detail');
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Missing resident id.');
}

$stmt = $pdo->prepare(
    'SELECT r.*, h.household_number
       FROM resident_records r
       LEFT JOIN households h ON h.id = r.household_id
      WHERE r.id = ? AND r.archive IS NULL'
);
$stmt->execute([$id]);
$r = $stmt->fetch();

// A role that can open a record only through a household roster (the Health Worker) cannot reach a resident with no household.
if (!$r || (!has_permission('residents.view') && $r['household_id'] === null)) {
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
        'Sitio' => $r['sitio'], 'House number' => $r['house_no'], 'Household' => $r['household_number'],
        'Role in the family' => $r['position_in_family'], 'Family in the house' => $r['family_no'],
    ]],
    ['Civic & Health Records', [
        'Government ID number' => $r['national_id_no'], 'Voter status' => $r['voter_status'],
        'Precinct number' => $r['precinct_no'], 'Vaccination status' => $r['vaccination_status'],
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
$sections[] = ['Record', ['Added' => record_view_date($r['date_added'], 'F j, Y g:i A'), 'Last updated' => record_view_date($r['date_modified'], 'F j, Y g:i A')]];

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
    'sub'        => 'Read-only record',
    'back_href'  => has_permission('residents.view') ? 'index.php' : '../households/index.php',
    'back_label' => has_permission('residents.view') ? 'Back to residents' : 'Back to households',
    'photo'      => $r['image'] ? BASE_URL . '/uploads/' . $r['image'] : '',
    'actions'    => $actions,
    'sections'   => $sections,
]);
