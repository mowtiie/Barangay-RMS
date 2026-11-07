<?php

require_once __DIR__ . '/../../../includes/init.php';

require_permission('households.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM households WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$h = $stmt->fetch();
if ($id <= 0 || !$h) {
    http_response_code(404);
    die('Household not found or already archived.');
}

$count = $pdo->prepare('SELECT COUNT(*) FROM resident_records WHERE household_id = ? AND archive IS NULL');
$count->execute([$id]);
$members = (int) $count->fetchColumn();

$actions = [['label' => 'Members', 'href' => 'view-members.php?id=' . $id]];
if (has_permission('households.edit')) {
    array_unshift($actions, ['label' => 'Edit', 'href' => 'form.php?id=' . $id, 'class' => 'btn-primary']);
}

render_record_view([
    'title'      => 'Household Record',
    'sidebar'    => 'households',
    'heading'    => 'Household ' . $h['household_number'],
    'sub'        => 'Read-only record',
    'back_href'  => 'index.php',
    'back_label' => 'Back to households',
    'actions'    => $actions,
    'sections'   => [
        ['Household', ['Household number' => $h['household_number'], 'Address' => $h['address'], 'Sitio' => $h['sitio'], 'Members listed' => (string) $members, 'People usually living here' => isset($h['usual_residents']) ? (string) $h['usual_residents'] : '']],
        ['Facilities', [
            'Toilet' => $h['toilet_type'], 'Water supply source' => $h['water_source'], 'Garbage disposal' => $h['garbage_disposal'],
            'Facilities updated' => record_view_date($h['facilities_updated_at']),
        ]],
        ['Record', ['Added' => record_view_date($h['date_added'], 'F j, Y g:i A'), 'Last updated' => record_view_date($h['date_modified'], 'F j, Y g:i A')]],
    ],
]);
