<?php
/**
 * JSON endpoint behind the name search on the blotter and dispute settlement forms (initPartySearch() in
 * assets/js/ui.js). GET,
 * read-only. ?q= returns up to 10 name matches (min 2 characters) as [{firstname, midname, lastname, name,
 * age, sitio}]: only enough to tell same-named people apart (RA 10173: no birthday, contact or address).
 * The blotter stores names only, so no resident id is returned or linked. Lookups are not logged (it would
 * flood the Audit Trail per keystroke); the blotter they lead to is.
 */

require_once __DIR__ . '/../../../includes/init.php';

if (!has_permission('blotters.add') && !has_permission('blotters.edit')
    && !has_permission('dispute_settlements.add') && !has_permission('dispute_settlements.edit')) {
    http_response_code(403);
    echo '[]';
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$q = trim(preg_replace('/\s+/', ' ', (string) ($_GET['q'] ?? '')));
if (mb_strlen($q) < 2) {
    echo '[]';
    exit;
}

$words = array_slice(explode(' ', $q), 0, 4);
$where = 'rr.archive IS NULL';
$params = [];
foreach ($words as $w) {
    $where .= ' AND (rr.firstname LIKE ? OR rr.lastname LIKE ? OR rr.midname LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w) . '%';
    array_push($params, $like, $like, $like);
}

$stmt = $pdo->prepare(
    "SELECT rr.firstname, rr.midname, rr.lastname, rr.dob, rr.sitio
       FROM resident_records rr
      WHERE $where
      ORDER BY rr.lastname, rr.firstname, rr.id
      LIMIT 10"
);
$stmt->execute($params);

$out = [];
foreach ($stmt as $r) {
    $age = null;
    if (!empty($r['dob'])) {
        try {
            $age = (new DateTime($r['dob']))->diff(new DateTime('today'))->y;
        } catch (Exception $e) {
            $age = null;
        }
    }
    $out[] = [
        'firstname' => (string) $r['firstname'],
        'midname'   => (string) $r['midname'],
        'lastname'  => (string) $r['lastname'],
        'name'      => trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname']),
        'age'       => $age,
        'sitio'     => (string) $r['sitio'],
    ];
}
echo json_encode($out);
