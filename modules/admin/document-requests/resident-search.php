<?php
/**
 * =====================================================================
 * WALK-IN RESIDENT SEARCH  modules/admin/document-requests/resident-search.php
 * =====================================================================
 * JSON endpoint behind Walk-in Issuance's autofill (2026-10 revision,
 * docs/plans/DOCREQ_REVISION_PLAN.md §5.2; initResidentSearch() in
 * assets/js/ui.js). Read-only, GET, same permission as the tab itself.
 *
 *   ?q=dela cr  up to 10 matches on first/last name (min 2 characters):
 *               [{id, name, age, sitio}]  only enough to tell people
 *               with the same name apart (RA 10173 data minimisation:
 *               no birthday, contact or address in the list)
 *   ?id=42      the picked resident's details for the form, plus their
 *               still-valid documents for the "already has this" warning
 *
 * Who can appear: DOCREQ_WALKIN_RESIDENT_WHERE (includes/document-walkin.php).
 * Not logged per lookup (it changes nothing, and would flood the Audit
 * Trail at every keystroke); the issuance it leads to is logged.
 * =====================================================================
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/document-requests.php';

require_permission('document_walkin.issue');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$id = (int) ($_GET['id'] ?? 0);

if ($id > 0) {
    $r = docreq_walkin_resident($pdo, $id);
    if (!$r) {
        http_response_code(404);
        echo json_encode(['error' => 'Resident not found or not eligible.']);
        exit;
    }
    echo json_encode([
        'id'           => (int) $r['id'],
        'firstname'    => $r['firstname'],
        'midname'      => (string) $r['midname'],
        'lastname'     => $r['lastname'],
        'dob'          => (string) $r['dob'],
        'pob_city'     => (string) $r['pob_city'],
        'pob_province' => (string) $r['pob_province'],
        'contactno'    => (string) $r['contact_no'],
        'email'        => (string) $r['email'],
        // Printed on the certificates / Barangay ID (2026-10).
        'house_no'     => (string) $r['house_no'],
        'sitio'        => (string) $r['sitio'],
        'sex'          => in_array($r['gender'], DOCREQ_SEX_OPTIONS, true) ? $r['gender'] : '',
        'civil_status' => in_array($r['civil_status'], DOCREQ_CIVIL_STATUS_OPTIONS, true) ? $r['civil_status'] : '',
        'valid_docs'   => docreq_valid_documents_for_resident($pdo, $id),
    ]);
    exit;
}

$q = trim(preg_replace('/\s+/', ' ', (string) ($_GET['q'] ?? '')));
if (mb_strlen($q) < 2) {
    echo '[]';
    exit;
}

// Every word must match the first OR last name, so "juan dela" finds
// Juan Dela Cruz. Words are capped so a pasted paragraph can't build a
// huge query; each one is a bound parameter.
$words = array_slice(explode(' ', $q), 0, 4);
$where = DOCREQ_WALKIN_RESIDENT_WHERE;
$params = [];
foreach ($words as $w) {
    $where .= ' AND (rr.firstname LIKE ? OR rr.lastname LIKE ? OR rr.midname LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w) . '%';
    array_push($params, $like, $like, $like);
}

$stmt = $pdo->prepare(
    "SELECT rr.id, rr.firstname, rr.midname, rr.lastname, rr.dob, rr.sitio
       FROM resident_records rr
      WHERE $where
      ORDER BY rr.lastname, rr.firstname, rr.id
      LIMIT 10"
);
$stmt->execute($params);

$out = [];
foreach ($stmt as $r) {
    $out[] = [
        'id'    => (int) $r['id'],
        'name'  => trim($r['firstname'] . ' ' . ($r['midname'] ? $r['midname'] . ' ' : '') . $r['lastname']),
        'age'   => docreq_age($r['dob']),
        'sitio' => (string) $r['sitio'],
    ];
}
echo json_encode($out);
