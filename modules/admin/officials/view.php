<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/census-fields.php';

require_permission('officials.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM officials_staffs WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$o = $stmt->fetch();
if ($id <= 0 || !$o) {
    http_response_code(404);
    die('Barangay employee not found or already archived.');
}

log_record_view('barangay employee', $id);

render_record_view([
    'title'      => 'Barangay Employee Record',
    'sidebar'    => 'officials',
    'heading'    => trim($o['firstname'] . ' ' . ($o['midname'] ? $o['midname'] . ' ' : '') . $o['lastname']),
    'sub'        => $o['position'] . ' (' . ($o['status'] ? 'Active' : 'Inactive') . ')',
    'back_href'  => 'index.php',
    'back_label' => 'Back to barangay employees',
    'photo'      => $o['image'] ? BASE_URL . '/uploads/' . $o['image'] : '',
    'actions'    => has_permission('officials.edit') ? [['label' => 'Edit', 'href' => 'form.php?id=' . $id, 'class' => 'btn-primary']] : [],
    'sections'   => [
        ['Position', [
            'Position' => $o['position'], 'Status' => $o['status'] ? 'Active' : 'Inactive',
            'Start of term' => $o['start_term'], 'End of term' => $o['end_term'],
        ]],
        ['Personal Information', [
            'First name' => $o['firstname'], 'Middle name' => $o['midname'], 'Last name' => $o['lastname'],
            'Date of birth' => record_view_date($o['dob']), 'Place of birth' => pob_format($o['pob_city'], $o['pob_province']),
            'Gender' => $o['gender'], 'Civil status' => $o['civil_status'], 'Religion' => $o['religion'],
            'Nationality' => $o['nationality'], 'Occupation' => $o['occupation'],
        ]],
        ['Contact & Address', ['Email' => $o['email'], 'Contact number' => $o['contact_no'], 'Sitio' => $o['sitio'], 'House number' => $o['house_no']]],
        ['Civic & Health Records', [
            'Government ID number' => $o['national_id_no'], 'Voter status' => $o['voter_status'],
            'Precinct number' => $o['precinct_no'], 'Vaccination status' => $o['vaccination_status'] !== null ? (VACCINATION_LABELS[(int)$o['vaccination_status']] ?? null) : null,
        ]],
        ['Record', ['Added' => record_view_date($o['date_added'], 'F j, Y g:i A'), 'Last updated' => record_view_date($o['date_modified'], 'F j, Y g:i A')]],
    ],
]);
