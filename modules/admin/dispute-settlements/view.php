<?php

require_once __DIR__ . '/../../../includes/init.php';

require_permission('dispute_settlements.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM dispute_settlements WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$d = $stmt->fetch();
if ($id <= 0 || !$d) {
    http_response_code(404);
    die('Dispute settlement not found or already archived.');
}

log_record_view('dispute settlement', $id);

$full = static fn (?string $f, ?string $m, ?string $l): string => trim($f . ' ' . ($m ? $m . ' ' : '') . $l);

render_record_view([
    'title'      => 'Dispute Record',
    'sidebar'    => 'dispute_settlements',
    'heading'    => $d['dispute_title'],
    'sub'        => 'Read-only record',
    'back_href'  => 'index.php',
    'back_label' => 'Back to dispute records',
    'actions'    => has_permission('dispute_settlements.edit') ? [['label' => 'Edit', 'href' => 'form.php?id=' . $id, 'class' => 'btn-primary']] : [],
    'sections'   => [
        ['Parties', [
            'Complainant' => $full($d['complainant_firstname'], $d['complainant_midname'], $d['complainant_lastname']),
            'Complainee' => $full($d['complainee_firstname'], $d['complainee_midname'], $d['complainee_lastname']),
        ]],
        ['Dispute', [
            'Title' => $d['dispute_title'], 'Description' => $d['dispute_desc'], 'Status' => $d['status'],
            'Date filed' => record_view_date($d['date_filed']),
        ]],
        ['Record', ['Added' => record_view_date($d['date_added'], 'F j, Y g:i A'), 'Last updated' => record_view_date($d['date_modified'], 'F j, Y g:i A')]],
    ],
]);
