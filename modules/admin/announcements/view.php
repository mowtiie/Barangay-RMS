<?php

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/announcement-images.php';

require_permission('announcements.view');

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT a.*, u.fname, u.mname, u.lname FROM announcements a LEFT JOIN users u ON a.posted_by = u.id
      WHERE a.id = ? AND a.archive IS NULL'
);
$stmt->execute([$id]);
$a = $stmt->fetch();
if ($id <= 0 || !$a) {
    http_response_code(404);
    die('Announcement not found or already archived.');
}

$images = '';
foreach (announcement_image_paths($a['file_name']) as $path) {
    $images .= '<img src="' . esc(announcement_image_url($path)) . '" alt="Announcement image" style="max-width:240px;margin:0 var(--spacing-8) var(--spacing-8) 0;">';
}

render_record_view([
    'title'      => 'Announcement',
    'sidebar'    => 'announcements',
    'heading'    => $a['announcement_title'],
    'sub'        => 'Read-only record',
    'back_href'  => 'index.php',
    'back_label' => 'Back to announcements',
    'actions'    => has_permission('announcements.edit') ? [['label' => 'Edit', 'href' => 'form.php?id=' . $id, 'class' => 'btn-primary']] : [],
    'sections'   => [
        ['Announcement', ['Title' => $a['announcement_title'], 'Description' => $a['announcement_desc'], 'Images' => ['html' => $images !== '' ? $images : '<span class="text-muted">No images</span>']]],
        ['Posting', [
            'Posted by' => trim(($a['fname'] ?? '') . ' ' . ($a['mname'] ? $a['mname'] . ' ' : '') . ($a['lname'] ?? '')),
            'Posted' => record_view_date($a['date_added'], 'F j, Y g:i A'), 'Last edited' => record_view_date($a['date_modified'], 'F j, Y g:i A'),
        ]],
    ],
]);
