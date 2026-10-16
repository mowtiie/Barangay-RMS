<?php
// Writes docs/thesis/extracts/DFD-Descriptions-FLAT-DRAFT.docx: the paper text for the flat DFDs made by dfd_flat.php.
// Usage: php -d extension=zip build-descriptions.php   (uses DFD-Descriptions-FINAL.docx as the template for page setup and styles).
$ext = dirname(__DIR__, 2) . '/extracts/';
$diagrams = dirname(__DIR__) . '/';
function x($t) { return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES); }
function para($t, $kind) {
    $t = x($t);
    $run = '<w:r><w:rPr><w:b w:val="0"/><w:bCs w:val="0"/></w:rPr><w:t xml:space="preserve">' . $t . '</w:t></w:r>';
    switch ($kind) {
        case 'title': return '<w:p><w:pPr><w:spacing w:after="240" w:line="360" w:lineRule="auto"/><w:jc w:val="center"/></w:pPr><w:r><w:t xml:space="preserve">' . $t . '</w:t></w:r></w:p>';
        case 'note': return '<w:p><w:pPr><w:spacing w:after="240" w:line="360" w:lineRule="auto"/><w:jc w:val="both"/></w:pPr>' . $run . '</w:p>';
        case 'h2': return '<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>' . $t . '</w:t></w:r></w:p>';
        case 'break': return '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
        case 'pic': return '<w:p><w:pPr><w:keepNext/><w:spacing w:before="120" w:after="56" w:line="360" w:lineRule="auto"/><w:ind w:left="720" w:right="424"/><w:jc w:val="center"/></w:pPr>' . $run . '</w:p>';
        case 'cap': return '<w:p><w:pPr><w:spacing w:after="236" w:line="360" w:lineRule="auto"/><w:ind w:left="720" w:right="424"/><w:jc w:val="center"/></w:pPr><w:r><w:t xml:space="preserve">' . $t . '</w:t></w:r></w:p>';
        case 'desc': return '<w:p><w:pPr><w:spacing w:after="236" w:line="360" w:lineRule="auto"/><w:ind w:left="720" w:right="773"/><w:jc w:val="both"/></w:pPr>' . $run . '</w:p>';
        case 'cell': return '<w:p><w:pPr><w:spacing w:after="40"/></w:pPr>' . $run . '</w:p>';
        case 'cellh': return '<w:p><w:pPr><w:spacing w:after="40"/></w:pPr><w:r><w:t xml:space="preserve">' . $t . '</w:t></w:r></w:p>';
    }
}
function row($a, $b, $head = false) {
    $k = $head ? 'cellh' : 'cell';
    return '<w:tr><w:tc><w:tcPr><w:tcW w:w="3600" w:type="dxa"/></w:tcPr>' . para($a, $k) . '</w:tc><w:tc><w:tcPr><w:tcW w:w="5750" w:type="dxa"/></w:tcPr>' . para($b, $k) . '</w:tc></w:tr>';
}

$stores = [
 ['Staff Accounts and Permissions', 'users, user_access, role_permissions, feature_flags'], ['Audit Trail and Backup Logs', 'user_logs, backup_logs'],
 ['Resident Records', 'resident_records'], ['Household Records', 'households'], ['One-Time Codes', 'otp_codes, trusted_devices, login_attempts'],
 ['Blotter and Dispute Records', 'blotters, dispute_settlements'], ['Barangay Employee Records', 'officials_staffs'],
 ['Document Requests', 'document_request, document_request_status, document_copies, document_verify_attempts'],
 ['Payment Records', 'transactions, court_reservation_transactions, payment_type'], ['Court Reservations', 'court_reservations, court_reservation_reschedules, court_blocked_dates'],
 ['Census Submissions', 'survey_submissions, survey_duplicates'], ['Census Rounds and CBMR Reports', 'survey_rounds, survey_round_households, cbmr_reports'],
 ['Announcements', 'announcements, email_log, sms_log'], ['Barangay Settings', 'barangay_settings, sitios, document_type, document_purpose, document_signatories, blotter_reasons'],
];

// file number => paper text. Process numbers match the numbers drawn in each figure.
$D = [
 36 => 'The System Administrator adds or edits a staff account (1), archives a staff account (2) and views the list of staff accounts (3). The accounts are kept in Staff Accounts and Permissions. The Administrator manages the accounts only and cannot open resident or other operational records.',
 37 => 'The System Administrator opens a table that shows what each staff role may do in each module (1), sets the permissions of each role (2), and switches the resident e-services on or off (3). The permissions and switches are kept in Staff Accounts and Permissions, and every module checks them before it opens.',
 38 => 'The System Administrator requests a backup of the database, and the backup is recorded (1). The Administrator downloads the backup file (2) and can restore the database from a backup file, which is recorded as well (3). The records are kept in Audit Trail and Backup Logs.',
 39 => 'A resident enters an email address, receives a verification code and enters it to confirm the email (1). The resident then submits the registration with the personal details, the location confirmed on the map and a photo of a government-issued ID (2), which is saved as a pending registration in Resident Records. Once the Barangay Secretary or the Barangay Chairman decides, the resident sees whether the registration was approved or rejected (3). The codes are kept in One-Time Codes.',
 40 => 'The Barangay Secretary opens the list of pending registrations (1), reviews the submitted ID and the location of the resident (2), and approves or rejects the registration (3). The result is saved in Resident Records and shown to the resident. The Barangay Chairman can review registrations as well.',
 41 => 'A resident enters the username or email and the password, which are checked against Resident Records (1). The system sends a one-time code (2), and when the resident enters the code correctly, the resident gets into the Residents Portal (3). The codes are kept in One-Time Codes.',
 42 => 'The Barangay Secretary adds or edits a resident, and the system warns when the new record looks like one already on file (1). The Secretary searches, filters and views the residents (2), marks a resident as deceased or moved out (3), and archives a resident (4). The Barangay Chairman has the same access as the Barangay Secretary. The records are kept in Resident Records.',
 43 => 'The Barangay Secretary adds or edits a household (1), adds or removes the residents who belong to it (2), views the households and their members (3), and archives a household (4). The Barangay Health Worker can also view, add and edit the households of the sitio, but cannot archive them. The Barangay Chairman has the same access as the Barangay Secretary. The households are kept in Household Records, and the members are linked from Resident Records.',
 44 => 'The Barangay Secretary adds or edits a blotter, choosing its reason from the list kept in the barangay settings (1), adds or edits a dispute that does not become a full blotter case (2), searches the blotters and disputes (3), and archives them (4). The Barangay Chairman has the same access. The records are kept in Blotter and Dispute Records.',
 45 => 'The Barangay Chairman adds or edits an official or staff member of the barangay (1), searches the employees (2), and archives an employee (3). The employees, past and present, are kept in Barangay Employee Records. The Barangay Secretary cannot open this module.',
 46 => 'A resident chooses a document and its purpose, and the form is filled in from the resident\'s own record (1). If the document has a fee, the resident pays through PayMongo and the system confirms and records the payment, and a free document skips this step (2). The system then issues the document with its QR code and validity period (3). The resident views and prints numbered copies and receives the payment acknowledgement (4). For a Barangay Clearance, the system also checks the blotter records before it issues. There is no staff review. The requests are kept in Document Requests and the payments in Payment Records.',
 47 => 'The Barangay Secretary enters the details of a walk-in request, which can be filled in from the resident\'s record (1). The amount collected is recorded (2), and the document is issued and printed on the spot with a QR code on each numbered copy (3). For a Barangay Clearance, the Secretary can continue only after the blotter check and after confirming that the applicant is a different person from the respondent of an unsettled case. The Barangay Chairman has the same access. The requests are kept in Document Requests and the payments in Payment Records.',
 48 => 'Anyone holding a barangay document, called the Document Verifier, scans the QR code or types the reference number (1). The system looks up the document and the numbered copy in Document Requests (2) and shows whether the document is valid, expired or revoked (3). The verifier does not log in, and the page shows only what is needed to confirm the document.',
 49 => 'The Barangay Secretary searches and views the issued documents (1) and the revenue records of the document fees (2). The Secretary can also revoke an issued document with a reason (3), and the resident is told. The Barangay Chairman has the same access. The documents are kept in Document Requests and the payments in Payment Records.',
 50 => 'A resident views the court calendar to see the dates that are free (1). The resident books a date after accepting the reservation policy and paying, and the payment confirms the reservation (2). The resident can view the reservations already made (3). There is no staff approval. The reservations are kept in Court Reservations and the payments in Payment Records.',
 51 => 'After talking with the resident, the Barangay Secretary reschedules or cancels a reservation (1), records a refund once it has been paid back outside the system (2), and closes the court on dates set for events and holidays (3). The Barangay Chairman has the same access. The changes are kept in Court Reservations.',
 52 => 'A resident, or a Barangay Health Worker on behalf of a resident, fills in the census entry (1). The system validates the answers and checks them against Resident Records for a possible duplicate (2). The entry is saved to the review queue, or held when it looks like a resident already on file (3), and the submitter is told its status (4). The entries are kept in Census Submissions.',
 53 => 'The Barangay Secretary opens the pending census entries and their possible duplicates (1), compares an entry side by side with the resident already on file (2), and verifies and merges the entry into the resident record, or rejects it with a reason (3). The decision is saved in Census Submissions, and the verified resident is saved in Resident Records.',
 54 => 'The Barangay Chairman schedules a census round (1), views the progress of the round, which shows how many households are counted (2), and closes the round, which fixes its totals (3). The Head BHW can close the round as well. The rounds are kept in Census Rounds and CBMR Reports.',
 55 => 'A Barangay Health Worker sees the households to visit in the open round (1). During the visit, the Health Worker saves the household facilities directly and sends changes to the members as pending entries for the Secretary (2), then marks the household as counted (3). The households are kept in Household Records and the counts in Census Rounds and CBMR Reports.',
 56 => 'The Head BHW assigns a Barangay Health Worker to each sitio (1), and each Health Worker views the sitios assigned (2). A household belongs to the Health Worker of its sitio. The assignments are kept in Barangay Settings together with the list of sitios.',
 57 => 'The Barangay Chairman chooses which Barangay Health Worker is the Head BHW (1) and views who the Head BHW is (2). There is one Head BHW at a time. The choice is kept in Staff Accounts and Permissions.',
 58 => 'The Barangay Secretary composes an announcement with its images (1), chooses whether residents are alerted by email, SMS or both (2), and publishes it, and the alert reaches the residents who turned that channel on (3). The Secretary can archive an announcement (4). The Barangay Chairman has the same access. The announcements are kept in Announcements.',
 59 => 'A resident browses the posted announcements (1) and opens one to read its full text and images (2). The announcements are read from Announcements, and a resident can do this whether or not the resident is logged in.',
 60 => 'A resident types a question (1). The chatbot matches the keywords of the question to its prepared answers (2) and shows the answer with links to the pages that help (3). The only data it reads are the contact details of the barangay, kept in Barangay Settings.',
 61 => 'The Barangay Secretary, or the Barangay Health Worker for the two reports that the Health Worker can open, selects a report and its filters (1). The system generates the report from the stored records (2), and the report is printed or exported, which is recorded in the audit trail (3). The Barangay Chairman has the same access as the Barangay Secretary.',
 62 => 'The Barangay Chairman sets the filters of the audit trail, such as the user, the date and the kind of action (1), reads the matching entries (2), and prints the audit trail report (3). The System Administrator can read the audit trail as well. The entries are kept in Audit Trail and Backup Logs.',
 63 => 'A Barangay Health Worker views the quarterly report draft, in which the counts come from the household records (1), types the totals that are not counted by the system (2), and submits the report (3). The report holds totals only and no health data of any person. The Barangay Secretary can reopen a submitted report with a reason. The reports are kept in Census Rounds and CBMR Reports.',
 64 => 'The Barangay Chairman sets the fee and the validity period of each document (1), sets the fee of a court reservation (2), and sets the name and the uploaded signature of the Punong Barangay, which are printed on the documents (3). The settings are kept in Barangay Settings.',
 65 => 'The Barangay Secretary edits the contact details and other information of the barangay (1), manages the list of sitios (2), the document purposes (3) and the blotter reasons (4). The Barangay Chairman has the same access. The lists are kept in Barangay Settings.',
 66 => 'The Barangay Chairman sees a preview of the records that a shorter retention period would erase (1) and confirms the new retention period of each kind of personal data (2). A daily job then erases the expired personal data, keeping the fact of who did what and when, and writes each erasure to the audit trail (3). The periods are kept in Barangay Settings and the erasure records in Audit Trail and Backup Logs.',
];
$CTX = 'The context diagram shows the whole system as a single process and the people it exchanges data with: the Resident, the Barangay Secretary, the Barangay Chairman, the Barangay Health Worker, the System Administrator, and the Document Verifier, who is anyone holding a barangay document and checking its QR code. The residents send their details, requests, payments and questions and receive decisions, documents, acknowledgements and announcements. The staff send record details, decisions, settings and requests and receive lists, reports, printed documents and notices.';

$files = [];
foreach (glob($diagrams . 'Fig[3-6][0-9]-DFD-*.drawio') as $f) { preg_match('/Fig(\d+)-DFD-/', $f, $m); $files[(int) $m[1]] = basename($f, '.drawio'); }
ksort($files);

$b = para('DATA FLOW DIAGRAMS', 'title');
$b .= para('Reviewer note (not part of the paper). Drafted 2026-10-17 from the diagrams in docs/thesis/diagrams (generated with dfd-generator/dfd_flat.php).', 'note');
$b .= para('How to use. The section that follows replaces the data flow diagrams of the paper with a flat Gane and Sarson set in the style of the Capstone 1 paper: the context diagram and 31 small diagrams, one for each feature. Each figure has a placeholder where the picture goes; the pictures come from the draw.io files named in the placeholders, exported at 200%. Paste with tracked changes on. The earlier leveled set (Level 0 to Level 3) is kept in docs/thesis/diagrams/archive/leveled if the adviser prefers it.', 'note');
$b .= para('Notation. External entities are rectangles with a shadow, processes are rounded rectangles with their number above the line, data stores are open-ended rectangles, and each arrow carries a label. Each feature diagram has one external entity and up to four processes, and the process numbers start at 1 in every diagram. PayMongo, the email server and the SMS gateway are not drawn, because they are not entities of the system; the paper text can still say that payments go through PayMongo and that codes and alerts are sent by email or SMS. Where the Barangay Chairman has the same access as the Barangay Secretary, the diagram shows the Barangay Secretary and the paragraph says that the Chairman can do the same.', 'note');
$b .= para('Figure numbers. The figures now run in this order: hierarchy diagrams 1 to 6, the Rapid Application Development picture 7, entity diagrams 8 to 23, entity relationship diagrams 24 to 36, and data flow diagrams 37 to 68. Every figure after Figure 68 in the paper moves up by nineteen (the interface figures start at Figure 69), and the List of Figures needs the same change.', 'note');
$b .= para('', 'break');
$b .= para('Data Flow Diagram', 'h2');
$b .= para('Data stores used in the diagrams', 'title');
$tbl = '<w:tbl><w:tblPr><w:tblW w:w="9350" w:type="dxa"/><w:tblBorders>';
foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $s) $tbl .= '<w:' . $s . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
$tbl .= '</w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid><w:gridCol w:w="3600"/><w:gridCol w:w="5750"/></w:tblGrid>' . row('Data store', 'Database tables', true);
foreach ($stores as [$n, $t]) $tbl .= row($n, $t);
$b .= $tbl . '</w:tbl>';
$b .= para('All 38 tables of the database belong to one of the 14 data stores.', 'note');
$b .= para('', 'break');
$b .= para('[Insert the exported picture of ' . $files[35] . ' here]', 'pic');
$b .= para('Figure 37: Context Diagram of the Web Based Census Record Management System and E-Services Portal', 'cap');
$b .= para($CTX, 'desc');
foreach ($D as $n => $text) {
    $src = file_get_contents($diagrams . $files[$n] . '.drawio');
    preg_match('/name="Figure \d+: ([^"]*)"/', $src, $m);
    $cap = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1);
    $b .= para('[Insert the exported picture of ' . $files[$n] . ' here]', 'pic');
    $b .= para('Figure ' . ($n + 2) . ': ' . $cap, 'cap');
    $b .= para($text, 'desc');
}
if (count($D) !== count($files) - 1) { fwrite(STDERR, "descriptions (" . count($D) . ") and diagrams (" . (count($files) - 1) . ") differ\n"); exit(1); }

$tmp = sys_get_temp_dir() . '/dfd-desc-' . getmypid() . '.docx';
copy($ext . 'DFD-Descriptions-FINAL.docx', $tmp);
$z = new ZipArchive(); $z->open($tmp);
$xml = $z->getFromName('word/document.xml');
$start = strpos($xml, '<w:body>') + 8; $end = strrpos($xml, '<w:sectPr');
$z->addFromString('word/document.xml', substr($xml, 0, $start) . $b . substr($xml, $end));
$z->close();
copy($tmp, $ext . 'DFD-Descriptions-FLAT-DRAFT.docx'); unlink($tmp);
echo "wrote DFD-Descriptions-FLAT-DRAFT.docx (" . (count($files)) . " figures)\n";
