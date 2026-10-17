<?php
// Builds the flat Gane and Sarson DFDs in the style of the Capstone 1 paper (Figures 18 to 27): a context diagram plus one small
// diagram per feature (one external entity, 1 to 4 numbered processes that restart at 1, open-ended data stores without IDs).
// Usage: php dfd_flat.php check | build   (build writes the .drawio files next to this folder).
$mode = $argv[1] ?? 'check';
$outdir = dirname(__DIR__) . '/';
function x($t) { return htmlspecialchars($t, ENT_QUOTES | ENT_XML1); }

$ENT = ['RES' => 'Resident', 'SEC' => 'Barangay Secretary', 'CHA' => 'Barangay Chairman', 'BHW' => 'Barangay Health Worker', 'ADM' => 'System Administrator', 'VER' => 'Document Verifier'];
$STO = [
 'ACC' => 'Staff Accounts and Permissions', 'LOG' => 'Audit Trail and Backup Logs', 'RESREC' => 'Resident Records', 'HH' => 'Household Records',
 'OTP' => 'One-Time Codes', 'BLOT' => 'Blotter and Dispute Records', 'EMP' => 'Barangay Employee Records', 'DOC' => 'Document Requests',
 'PAY' => 'Payment Records', 'COURT' => 'Court Reservations', 'CENSUS' => 'Census Submissions', 'ROUND' => 'Census Rounds and CBMR Reports',
 'ANN' => 'Announcements', 'SET' => 'Barangay Settings',
];
function kind($k) { global $ENT, $STO; $k = (string) $k; if (isset($ENT[$k])) return 'E'; if (isset($STO[$k])) return 'S'; return 'P'; }

// [file slug, title, entity, processes (numbered from 1), flows [from, to, label]]
$F = [];
$F[] = ['Staff-Accounts', 'Managing Staff Accounts', 'ADM', ['Add or Edit Staff Account', 'Archive Staff Account', 'View Staff Accounts'], [
 ['ADM', '1', 'Account Details'], ['1', 'ACC', 'Account Record'], ['ADM', '2', 'Archive Request'], ['2', 'ACC', 'Archive Mark'], ['ACC', '3', 'Account Records'], ['3', 'ADM', 'Account List']]];
$F[] = ['Role-Permissions', 'Setting Role Permissions and E-Service Switches', 'ADM', ['Open Permission Matrix', 'Set Role Permissions', 'Set E-Service Switches'], [
 ['ACC', '1', 'Current Permissions'], ['1', 'ADM', 'Permission Matrix'], ['ADM', '2', 'Permission Changes'], ['2', 'ACC', 'Permission Records'], ['ADM', '3', 'Switch Settings'], ['3', 'ACC', 'E-Service Flags']]];
$F[] = ['Backup-and-Restore', 'Backing Up and Restoring the Database', 'ADM', ['Request Backup', 'Download Backup File', 'Restore Database'], [
 ['ADM', '1', 'Backup Request'], ['1', 'LOG', 'Backup Record'], ['LOG', '2', 'Backup Record'], ['2', 'ADM', 'Backup File'], ['ADM', '3', 'Backup File and Restore Request'], ['3', 'LOG', 'Restore Record']]];
$F[] = ['Resident-Registration', 'Registering as a Resident', 'RES', ['Confirm Email with Code', 'Submit Registration', 'Receive Registration Decision'], [
 ['RES', '1', 'Email Address'], ['1', 'RES', 'Verification Code'], ['RES', '1', 'Entered Code'], ['1', 'OTP', 'Code Record'], ['OTP', '1', 'Stored Code'], ['1', '2', 'Confirmed Email'],
 ['RES', '2', 'Registration Details, Location and ID'], ['2', 'RESREC', 'Pending Registration'], ['RESREC', '3', 'Verification Result'], ['3', 'RES', 'Registration Decision']]];
$F[] = ['Registration-Review', 'Reviewing Resident Registrations', 'SEC', ['View Pending Registrations', 'Review ID and Location', 'Approve or Reject Registration'], [
 ['RESREC', '1', 'Pending Registrations'], ['1', 'SEC', 'Registration List'], ['SEC', '2', 'Selected Registration'], ['2', 'SEC', 'Registration Details and ID'], ['SEC', '3', 'Approve or Reject Decision'], ['3', 'RESREC', 'Verification Result']]];
$F[] = ['Resident-Login', 'Logging In to the Resident Portal', 'RES', ['Check Username and Password', 'Send One-Time Code', 'Check One-Time Code'], [
 ['RES', '1', 'Username and Password'], ['RESREC', '1', 'Account Details'], ['1', '2', 'Verified Account'], ['2', 'RES', 'One-Time Code'], ['2', 'OTP', 'Code Issued'],
 ['RES', '3', 'Entered One-Time Code'], ['OTP', '3', 'Code Check'], ['3', 'RES', 'Access to Resident Portal']]];
$F[] = ['Resident-Records', 'Maintaining Resident Records', 'SEC', ['Add or Edit Resident', 'Search and View Residents', 'Mark Deceased or Moved Out', 'Archive Resident'], [
 ['SEC', '1', 'Resident Details'], ['1', 'RESREC', 'Resident Record'], ['RESREC', '1', 'Existing Residents'], ['1', 'SEC', 'Look-alike Warning'],
 ['SEC', '2', 'Search Filter'], ['RESREC', '2', 'Matching Residents'], ['2', 'SEC', 'List of Residents'],
 ['SEC', '3', 'Status Details'], ['3', 'RESREC', 'Status Update'], ['SEC', '4', 'Archive Request'], ['4', 'RESREC', 'Archive Mark']]];
$F[] = ['Household-Records', 'Maintaining Household Records', 'SEC', ['Add or Edit Household', 'Add or Remove Household Member', 'View Households', 'Archive Household'], [
 ['SEC', '1', 'Household Details'], ['1', 'HH', 'Household Record'], ['SEC', '2', 'Member Changes'], ['RESREC', '2', 'Member Residents'], ['2', 'HH', 'Household Members'],
 ['HH', '3', 'Households and Members'], ['3', 'SEC', 'Household List'], ['SEC', '4', 'Archive Request'], ['4', 'HH', 'Archive Mark']]];
$F[] = ['Blotter-and-Dispute-Records', 'Maintaining Blotter and Dispute Records', 'SEC', ['Add or Edit Blotter', 'Add or Edit Dispute', 'Search Blotters and Disputes', 'Archive Blotter or Dispute'], [
 ['SEC', '1', 'Blotter Details and Reason'], ['1', 'BLOT', 'Blotter Record'], ['SEC', '2', 'Dispute Details'], ['2', 'BLOT', 'Dispute Record'],
 ['SEC', '3', 'Search Filter'], ['BLOT', '3', 'Matching Records'], ['3', 'SEC', 'List of Records'], ['SEC', '4', 'Archive Request'], ['4', 'BLOT', 'Archive Mark']]];
$F[] = ['Barangay-Employee-Records', 'Maintaining Barangay Employee Records', 'CHA', ['Add or Edit Employee', 'Search Employees', 'Archive Employee'], [
 ['CHA', '1', 'Employee Details'], ['1', 'EMP', 'Employee Record'], ['CHA', '2', 'Search Filter'], ['EMP', '2', 'Matching Employees'], ['2', 'CHA', 'Employee List'], ['CHA', '3', 'Archive Request'], ['3', 'EMP', 'Archive Mark']]];
$F[] = ['Online-Document-Request', 'Requesting a Document Online', 'RES', ['Choose Document and Purpose', 'Confirm Payment', 'Issue Document with QR Code', 'View, Print and Acknowledge'], [
 ['RES', '1', 'Document Request'], ['1', '2', 'Request Details'], ['RES', '2', 'Payment'], ['2', 'PAY', 'Payment Record'], ['2', '3', 'Paid Request'], ['3', 'DOC', 'Request and Copy Records'],
 ['DOC', '4', 'Issued Document'], ['PAY', '4', 'Payment Details'], ['4', 'RES', 'Issued Document and Acknowledgement']]];
$F[] = ['Walk-In-Document', 'Issuing a Walk-in Document', 'SEC', ['Enter Request Details', 'Record Amount Collected', 'Issue and Print Document'], [
 ['SEC', '1', 'Walk-in Request Details'], ['1', '2', 'Request Details'], ['SEC', '2', 'Amount Collected'], ['2', 'PAY', 'Payment Record'], ['2', '3', 'Paid Request'], ['3', 'DOC', 'Request and Copy Records'], ['3', 'SEC', 'Printed Document']]];
$F[] = ['QR-Verification', 'Verifying a Document by QR Code', 'VER', ['Scan QR Code or Enter Reference', 'Look Up Document', 'Show Document Status'], [
 ['VER', '1', 'QR Code or Reference'], ['1', '2', 'Reference Number'], ['DOC', '2', 'Document and Copy Details'], ['2', '3', 'Document Record'], ['3', 'VER', 'Document Status']]];
$F[] = ['Issued-Documents-and-Revenue', 'Viewing and Revoking Issued Documents', 'SEC', ['View Issued Documents', 'View Revenue', 'Revoke Document'], [
 ['SEC', '1', 'Search Filter'], ['DOC', '1', 'Issued Documents'], ['1', 'SEC', 'Document List'], ['SEC', '2', 'Date Range'], ['PAY', '2', 'Transactions'], ['2', 'SEC', 'Revenue List'],
 ['SEC', '3', 'Revoke Request and Reason'], ['DOC', '3', 'Issued Document'], ['3', 'DOC', 'Revoked Mark']]];
$F[] = ['Court-Reservation', 'Reserving the Court', 'RES', ['View Court Calendar', 'Book and Pay for Reservation', 'View My Reservations'], [
 ['RES', '1', 'Preferred Date'], ['COURT', '1', 'Reservations and Closed Dates'], ['1', 'RES', 'Available Dates'],
 ['RES', '2', 'Reservation Request and Payment'], ['2', 'COURT', 'Confirmed Reservation'], ['2', 'PAY', 'Payment Record'], ['2', 'RES', 'Confirmation and Acknowledgement'],
 ['COURT', '3', 'Reservation Records'], ['3', 'RES', 'My Reservations']]];
$F[] = ['Court-Staff-Actions', 'Changing, Refunding and Closing Court Reservations', 'SEC', ['Reschedule or Cancel Reservation', 'Record Refund', 'Close Court Dates'], [
 ['SEC', '1', 'Change or Cancellation'], ['COURT', '1', 'Reservation Record'], ['1', 'COURT', 'Updated Reservation'], ['SEC', '2', 'Refund Details'], ['COURT', '2', 'Cancelled Reservation'], ['2', 'COURT', 'Refund Record'],
 ['SEC', '3', 'Dates to Close'], ['3', 'COURT', 'Closed Dates']]];
$F[] = ['Census-Submission', 'Submitting a Census Entry', 'RES', ['Fill in Census Entry', 'Validate and Check for Duplicates', 'Save to Review Queue or Hold', 'Report Status'], [
 ['RES', '1', 'Census Answers'], ['1', '2', 'Entered Answers'], ['RESREC', '2', 'Matching Residents'], ['2', '3', 'Checked Entry'], ['3', 'CENSUS', 'Pending or Held Entries'], ['3', '4', 'Saved Entry Status'], ['4', 'RES', 'Submission Status']]];
$F[] = ['Census-Review', 'Reviewing Census Entries', 'SEC', ['View Pending Entries', 'Compare with Existing Resident', 'Verify and Merge or Reject'], [
 ['CENSUS', '1', 'Pending Entries and Duplicates'], ['1', 'SEC', 'Entry List'], ['SEC', '2', 'Selected Entry'], ['RESREC', '2', 'Existing Resident'], ['2', 'SEC', 'Side-by-side Comparison'],
 ['SEC', '3', 'Review Decisions'], ['3', 'RESREC', 'Verified Resident'], ['3', 'CENSUS', 'Decision Result']]];
$F[] = ['Census-Round', 'Running a Census Round', 'CHA', ['Schedule Round', 'View Round Progress', 'Close Round'], [
 ['CHA', '1', 'Round Schedule'], ['1', 'ROUND', 'Round Record'], ['CHA', '2', 'Progress Request'], ['ROUND', '2', 'Counted Households'], ['2', 'CHA', 'Round Progress and Totals'],
 ['CHA', '3', 'Closing Request'], ['ROUND', '3', 'Round Progress'], ['3', 'ROUND', 'Frozen Totals']]];
$F[] = ['Household-Visit', 'Visiting Households During a Census Round', 'BHW', ['View Households to Visit', 'Enter Household Visit Entries', 'Mark Household Counted'], [
 ['ROUND', '1', 'Open Round'], ['HH', '1', 'Households and Facilities'], ['1', 'BHW', 'Households to Visit'], ['BHW', '2', 'Household Visit Entries'], ['2', 'HH', 'Facility Updates'],
 ['2', '3', 'Visited Household'], ['BHW', '3', 'Counted Confirmation'], ['3', 'ROUND', 'Counted Households']]];
$F[] = ['Sitio-Assignment', 'Assigning Sitio Health Workers', 'BHW', ['Assign Sitio to Health Worker', 'View Assigned Sitios'], [
 ['BHW', '1', 'Sitio Assignment'], ['SET', '1', 'Sitio List'], ['1', 'SET', 'Sitio Assignment Record'], ['SET', '2', 'Assigned Sitios'], ['2', 'BHW', 'Assigned Sitios']]];
$F[] = ['Head-BHW', 'Naming the Head Health Worker', 'CHA', ['Choose Head Health Worker', 'View Head Health Worker'], [
 ['CHA', '1', 'Head BHW Choice'], ['ACC', '1', 'Health Worker Accounts'], ['1', 'ACC', 'Head BHW Flag'], ['ACC', '2', 'Head BHW'], ['2', 'CHA', 'Head Health Worker']]];
$F[] = ['Announcements', 'Posting an Announcement', 'SEC', ['Compose Announcement', 'Choose Alert Channels', 'Publish and Notify Residents', 'Archive Announcement'], [
 ['SEC', '1', 'Announcement Details'], ['1', '2', 'Announcement Draft'], ['SEC', '2', 'Selected Channels'], ['2', '3', 'Announcement and Channels'], ['3', 'ANN', 'Posted Announcement'], ['3', 'SEC', 'Publish Confirmation'],
 ['SEC', '4', 'Archive Request'], ['4', 'ANN', 'Archive Mark']]];
$F[] = ['Browse-Announcements', 'Browsing Announcements', 'RES', ['Browse Announcements', 'View Announcement'], [
 ['RES', '1', 'Browse Request'], ['ANN', '1', 'Posted Announcements'], ['1', 'RES', 'Announcement List'], ['RES', '2', 'Selected Announcement'], ['ANN', '2', 'Announcement Details'], ['2', 'RES', 'Announcement']]];
$F[] = ['Chatbot', 'Asking the Chatbot', 'RES', ['Enter Question', 'Match Question', 'Show Answer and Links'], [
 ['RES', '1', 'Question'], ['1', '2', 'Question Text'], ['SET', '2', 'Contact Details'], ['2', '3', 'Matched Answer'], ['3', 'RES', 'Answer and Links']]];
$F[] = ['Reports', 'Generating Reports', 'SEC', ['Select Report and Filters', 'Generate Report', 'Export or Print Report'], [
 ['SEC', '1', 'Report Type and Filters'], ['1', '2', 'Report Request'], ['RESREC', '2', 'Resident Data'], ['2', '3', 'Report'], ['3', 'SEC', 'Printed or Exported Report'], ['3', 'LOG', 'Export Record']]];
$F[] = ['Audit-Trail', 'Reading the Audit Trail', 'CHA', ['Set Audit Filters', 'Read Audit Entries', 'Print Audit Trail Report'], [
 ['CHA', '1', 'Audit Filters'], ['1', '2', 'Filter Request'], ['LOG', '2', 'Audit Entries'], ['2', '3', 'Audit Trail Report'], ['3', 'CHA', 'Printed Audit Trail Report']]];
$F[] = ['CBMR', 'Preparing the Quarterly CBMR', 'BHW', ['View Report Draft', 'Enter Quarterly Totals', 'Submit CBMR Report'], [
 ['HH', '1', 'Household Counts'], ['ROUND', '1', 'Report Draft'], ['1', 'BHW', 'Report Draft'], ['BHW', '2', 'Typed Totals'], ['2', 'ROUND', 'Saved Totals'], ['BHW', '3', 'Submit Request'], ['3', 'ROUND', 'CBMR Report'], ['3', 'BHW', 'Submission Status']]];
$F[] = ['Fees-and-Signatory', 'Setting Fees, Validity and the Punong Barangay Signature', 'CHA', ['Set Document Fees and Validity', 'Set Court Reservation Fee', 'Set Punong Barangay Name and Signature'], [
 ['CHA', '1', 'Fees and Validity'], ['1', 'SET', 'Fee and Validity Settings'], ['CHA', '2', 'Court Fee'], ['2', 'SET', 'Court Fee Setting'], ['CHA', '3', 'Punong Barangay Name and Signature'], ['3', 'SET', 'Signatory Record']]];
$F[] = ['Barangay-Information', 'Editing Barangay Information and Lists', 'SEC', ['Edit Barangay Information', 'Manage Sitios', 'Manage Document Purposes', 'Manage Blotter Reasons'], [
 ['SEC', '1', 'Barangay Information'], ['1', 'SET', 'Information Record'], ['SEC', '2', 'Sitio Changes'], ['2', 'SET', 'Sitio List'], ['SEC', '3', 'Purpose Changes'], ['3', 'SET', 'Purpose List'], ['SEC', '4', 'Reason Changes'], ['4', 'SET', 'Reason List']]];
$F[] = ['Data-Retention', 'Setting Data Retention Periods and Erasing Expired Data', 'CHA', ['Preview Records to Erase', 'Confirm Retention Periods', 'Erase Expired Personal Data'], [
 ['SET', '1', 'Current Periods'], ['1', 'CHA', 'Preview of Records to Erase'], ['CHA', '2', 'New Retention Periods and Confirmation'], ['2', 'SET', 'Retention Periods'], ['SET', '3', 'Retention Periods'], ['3', 'LOG', 'Erasure Record']]];

$CTX = [['RES', '0', 'Resident Details, Requests, Payments and Questions'], ['0', 'RES', 'Decisions, Documents, Acknowledgements and Announcements'],
 ['SEC', '0', 'Record Details, Review Decisions and Announcements'], ['0', 'SEC', 'Lists, Reports and Printed Documents'],
 ['CHA', '0', 'Employee Details, Settings and Round Schedule'], ['0', 'CHA', 'Employee List, Audit Trail and Round Progress'],
 ['BHW', '0', 'Household, Census and CBMR Entries'], ['0', 'BHW', 'Households to Visit and Report Status'],
 ['ADM', '0', 'Account Details, Permissions and Backup Requests'], ['0', 'ADM', 'Account List, Permission Matrix and Backup File'],
 ['VER', '0', 'QR Code or Reference'], ['0', 'VER', 'Document Status']];

// ---------- diagrams (fig numbers continue the leveled set: 35 is the context diagram)
$DG = [];
$DG['35'] = ['file' => 'Fig35-DFD-Context', 'fig' => '35', 'title' => 'Context Diagram of the Web Based Census Record Management System and E-Services Portal',
 'procs' => ['0' => 'Web Based Census Record Management System and E-Services Portal'], 'flows' => $CTX,
 'pos' => ['RES' => [0, 0.2], 'SEC' => [0, 2.2], 'BHW' => [0, 4.2], '0' => [2.2, 2.2], 'CHA' => [4.4, 0.2], 'ADM' => [4.4, 2.2], 'VER' => [4.4, 4.2]]];
foreach ($F as $i => [$slug, $title, $ent, $procs, $flows]) {
    $fig = (string) (36 + $i);
    $pp = []; foreach ($procs as $j => $n) $pp[(string) ($j + 1)] = $n;
    $prow = []; foreach ($pp as $id => $_) $prow[$id] = ((int) $id - 1) * 1.7;
    $mean = function ($rows) { return array_sum($rows) / max(1, count($rows)); };
    $pos = []; foreach ($pp as $id => $_) $pos[$id] = [2, $prow[$id]];
    $er = []; $sr = [];
    foreach ($flows as [$a, $b, $l]) {
        foreach ([[$a, $b], [$b, $a]] as [$n, $o]) if (isset($prow[(string) $o])) { if ($n === $ent) $er[(string) $o] = $prow[(string) $o]; elseif (kind($n) === 'S') $sr[$n][(string) $o] = $prow[(string) $o]; }
    }
    $pos[$ent] = [0, $mean($er ?: [0])];
    $srows = []; foreach ($sr as $s => $rows) $srows[$s] = $mean($rows);
    asort($srows); $last = null;
    foreach ($srows as $s => $r) { if ($last !== null && $r < $last + 1.0) $r = $last + 1.0; $srows[$s] = $r; $last = $r; }
    foreach ($srows as $s => $r) $pos[$s] = [4, $r];
    $DG[$fig] = ['file' => 'Fig' . $fig . '-DFD-' . $slug, 'fig' => $fig, 'title' => 'Data Flow Diagram for ' . $title, 'procs' => $pp, 'flows' => $flows, 'pos' => $pos, 'entity' => $ent];
}

// ---------- validate
$errors = [];
function err($m) { global $errors; $errors[] = $m; }
foreach ($DG as $fig => $d) {
    $seen = []; $in = []; $out = []; $touch = []; $stores = [];
    foreach ($d['flows'] as [$a, $b, $l]) {
        $a = (string) $a; $b = (string) $b; $ka = kind($a); $kb = kind($b);
        if ($l === '') err("$fig: flow $a>$b needs a label");
        if ($ka !== 'P' && $kb !== 'P') err("$fig: $a>$b joins two non-processes");
        if (isset($seen["$a>$b>$l"])) err("$fig: duplicate flow $a>$b '$l'"); $seen["$a>$b>$l"] = 1;
        $out[$a] = 1; $in[$b] = 1; $touch[$a] = 1; $touch[$b] = 1;
        foreach ([$a, $b] as $n) { if (!isset($d['pos'][$n])) err("$fig: node $n has no position"); if (kind($n) === 'S') $stores[$n] = 1; }
        if ($ka === 'P' && $kb === 'P' && abs((int) $a - (int) $b) !== 1) err("$fig: flow $a>$b skips a process");
    }
    foreach ($d['procs'] as $pid => $pn) {
        if (empty($in[(string) $pid])) err("$fig: process $pid has no input");
        if (empty($out[(string) $pid])) err("$fig: process $pid has no output");
    }
    foreach ($d['pos'] as $n => $_) if (empty($touch[(string) $n])) err("$fig: node $n has no flows");
    if ((string) $fig !== '35') {
        if (count($d['procs']) > 4) err("$fig: more than 4 processes");
        if (count($stores) > 2) err("$fig: more than 2 stores");
        foreach ($d['flows'] as [$a, $b, $l]) foreach ([$a, $b] as $n) if (kind($n) === 'E' && $n !== $d['entity']) err("$fig: second entity $n");
    }
}

if ($mode === 'check') { echo count($errors) ? "ERRORS:\n" . implode("\n", $errors) . "\n" : "valid (" . count($DG) . " diagrams)\n"; exit; }
if ($errors) { echo "ERRORS:\n" . implode("\n", $errors) . "\n"; exit(1); }

// ---------- layout and drawio
$SZ = ['E' => [170, 56], 'P' => [220, 92], 'S' => [250, 44]];
function build($d) {
    global $ENT, $STO, $SZ;
    $nodes = [];
    foreach ($d['pos'] as $k => [$c, $r]) { $k = (string) $k;
        $kd = kind($k); $sz = $SZ[$kd]; if ($k === '0') $sz = [340, 130];
        $nodes[$k] = ['k' => $k, 'kind' => $kd, 'w' => $sz[0], 'h' => $sz[1], 'cx' => 90 + $c * 300, 'cy' => 90 + $r * 170];
    }
    $minx = PHP_INT_MAX; $miny = PHP_INT_MAX;
    foreach ($nodes as $n) { $minx = min($minx, $n['cx'] - $n['w'] / 2); $miny = min($miny, $n['cy'] - $n['h'] / 2); }
    foreach ($nodes as &$n) { $n['x'] = (int) ($n['cx'] - $n['w'] / 2 - $minx + 50); $n['y'] = (int) ($n['cy'] - $n['h'] / 2 - $miny + 50); $n['cx'] = $n['x'] + $n['w'] / 2; $n['cy'] = $n['y'] + $n['h'] / 2; } unset($n);
    $sideUse = []; $fl = [];
    foreach ($d['flows'] as $i => $f) {
        $A = $nodes[(string) $f[0]]; $B = $nodes[(string) $f[1]]; $dx = $B['cx'] - $A['cx']; $dy = $B['cy'] - $A['cy'];
        if (abs($dx) * 0.55 >= abs($dy)) { $sa = $dx >= 0 ? 'R' : 'L'; $sb = $dx >= 0 ? 'L' : 'R'; } else { $sa = $dy >= 0 ? 'B' : 'T'; $sb = $dy >= 0 ? 'T' : 'B'; }
        $fl[$i] = ['f' => $f, 'sa' => $sa, 'sb' => $sb];
        $sideUse[$f[0] . $sa][] = [$i, 'a', ($sa === 'L' || $sa === 'R') ? $B['cy'] : $B['cx']];
        $sideUse[$f[1] . $sb][] = [$i, 'b', ($sb === 'L' || $sb === 'R') ? $A['cy'] : $A['cx']];
    }
    foreach ($sideUse as $list) {
        usort($list, fn($p, $q) => $p[2] <=> $q[2]); $n = count($list);
        foreach ($list as $j => [$i, $end, $_]) $fl[$i]['fr' . $end] = ($j + 1) / ($n + 1);
    }
    $cells = []; $id = 2; $ids = [];
    foreach ($nodes as $k => $n) {
        $ids[$k] = 'n' . $id++;
        $geo = '<mxGeometry x="' . $n['x'] . '" y="' . $n['y'] . '" width="' . $n['w'] . '" height="' . $n['h'] . '" as="geometry"/></mxCell>';
        if ($n['kind'] === 'E') $cells[] = '<mxCell id="' . $ids[$k] . '" value="' . x($ENT[$k]) . '" style="rounded=0;whiteSpace=wrap;html=1;shadow=1;strokeWidth=1.5;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1">' . $geo;
        elseif ($n['kind'] === 'P') {
            $cells[] = '<mxCell id="' . $ids[$k] . '" value="' . x($d['procs'][$k] ?? $k) . '" style="rounded=1;whiteSpace=wrap;html=1;arcSize=22;strokeWidth=1.5;spacingTop=30;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1">' . $geo;
            $cells[] = '<mxCell id="' . $ids[$k] . 'n" value="' . x('<b>' . $k . '</b>') . '" style="text;html=1;align=center;verticalAlign=middle;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1"><mxGeometry x="' . $n['x'] . '" y="' . ($n['y'] + 4) . '" width="' . $n['w'] . '" height="24" as="geometry"/></mxCell>';
            $cells[] = '<mxCell id="' . $ids[$k] . 'l" value="" style="endArrow=none;html=1;strokeColor=#000000;strokeWidth=1.5;" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="' . $n['x'] . '" y="' . ($n['y'] + 30) . '" as="sourcePoint"/><mxPoint x="' . ($n['x'] + $n['w']) . '" y="' . ($n['y'] + 30) . '" as="targetPoint"/></mxGeometry></mxCell>';
        }
        else {
            $cells[] = '<mxCell id="' . $ids[$k] . '" value="' . x($STO[$k]) . '" style="shape=partialRectangle;whiteSpace=wrap;html=1;left=1;right=0;top=1;bottom=1;align=left;spacingLeft=52;strokeWidth=1.5;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1">' . $geo;
            $cells[] = '<mxCell id="' . $ids[$k] . 'l" value="" style="endArrow=none;html=1;strokeColor=#000000;strokeWidth=1.5;" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="' . ($n['x'] + 44) . '" y="' . $n['y'] . '" as="sourcePoint"/><mxPoint x="' . ($n['x'] + 44) . '" y="' . ($n['y'] + $n['h']) . '" as="targetPoint"/></mxGeometry></mxCell>';
        }
    }
    foreach ($fl as $i => $e) {
        $xy = function ($side, $fr) { return in_array($side, ['L', 'R'], true) ? ['x' => $side === 'R' ? 1 : 0, 'y' => $fr] : ['x' => $fr, 'y' => $side === 'B' ? 1 : 0]; };
        $a = $xy($e['sa'], $e['fra']); $b = $xy($e['sb'], $e['frb']);
        $cells[] = '<mxCell id="f' . $i . '" value="' . x($e['f'][2]) . '" style="html=1;fontFamily=Times New Roman;fontSize=11;labelBackgroundColor=#ffffff;edgeStyle=orthogonalEdgeStyle;rounded=0;endArrow=classic;endFill=1;strokeColor=#000000;exitX=' . round($a['x'], 3) . ';exitY=' . round($a['y'], 3) . ';exitDx=0;exitDy=0;entryX=' . round($b['x'], 3) . ';entryY=' . round($b['y'], 3) . ';entryDx=0;entryDy=0;" edge="1" parent="1" source="' . $ids[(string) $e['f'][0]] . '" target="' . $ids[(string) $e['f'][1]] . '"><mxGeometry relative="1" as="geometry"/></mxCell>';
    }
    $W = 0; $H = 0; foreach ($nodes as $n) { $W = max($W, $n['x'] + $n['w']); $H = max($H, $n['y'] + $n['h']); }
    return '<mxfile host="app.diagrams.net"><diagram id="d1" name="' . x('Figure ' . $d['fig'] . ': ' . $d['title']) . '"><mxGraphModel dx="' . ($W + 80) . '" dy="' . ($H + 80) . '" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="' . ($W + 80) . '" pageHeight="' . ($H + 80) . '" math="0" shadow="0"><root><mxCell id="0"/><mxCell id="1" parent="0"/>' . implode('', $cells) . '</root></mxGraphModel></diagram></mxfile>';
}
foreach ($DG as $d) {
    file_put_contents($outdir . $d['file'] . '.drawio', build($d));
}
echo "built " . count($DG) . " diagrams\n";
