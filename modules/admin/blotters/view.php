<?php

require_once __DIR__ . '/../../../includes/init.php';

require_permission('blotters.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM blotters WHERE id = ? AND archive IS NULL');
$stmt->execute([$id]);
$b = $stmt->fetch();
if ($id <= 0 || !$b) {
    http_response_code(404);
    die('Blotter not found or already archived.');
}

log_record_view('blotter', $id);

$full = static fn (?string $f, ?string $m, ?string $l): string => trim($f . ' ' . ($m ? $m . ' ' : '') . $l);

render_record_view([
    'title'      => 'Blotter Record',
    'sidebar'    => 'blotters',
    'heading'    => $b['blotter_title'],
    'sub'        => 'Read-only record',
    'back_href'  => 'index.php',
    'back_label' => 'Back to blotter records',
    'actions'    => has_permission('blotters.edit') ? [['label' => 'Edit', 'href' => 'form.php?id=' . $id, 'class' => 'btn-primary']] : [],
    'sections'   => [
        ['Parties', [
            'Complainant' => $full($b['blotter_owner_firstname'], $b['blotter_owner_midname'], $b['blotter_owner_lastname']),
            'Complainee' => $full($b['blotter_to_firstname'], $b['blotter_to_midname'], $b['blotter_to_lastname']),
        ]],
        ['Case', [
            'Title' => $b['blotter_title'], 'Description' => $b['blotter_desc'], 'Status' => $b['status'],
            'Date filed' => record_view_date($b['date_filed']),
            'Filing fee' => isset($b['fee_amount']) ? 'Paid, ' . peso($b['fee_amount']) . ', ' . record_view_date($b['fee_paid_at']) : 'Not collected',
        ]],
        ['Record', ['Added' => record_view_date($b['date_added'], 'F j, Y g:i A'), 'Last updated' => record_view_date($b['date_modified'], 'F j, Y g:i A')]],
    ],
]);
