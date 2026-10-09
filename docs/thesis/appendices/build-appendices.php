<?php
// Builds Word-ready appendix files (B census code, C test documents, D samples) into this folder.
// Usage: php build-appendices.php   (then zip.ps1 turns each staged folder into a .docx)

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$root = dirname(__DIR__, 3);
$out = __DIR__ . '/stage';

function x(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

class Doc
{
    public string $body = '';
    public array $images = [];

    public function h(string $t, int $lvl = 1): void
    {
        $this->body .= '<w:p><w:pPr><w:pStyle w:val="Heading' . $lvl . '"/></w:pPr><w:r><w:t>' . x($t) . '</w:t></w:r></w:p>';
    }

    public function p(string $t, bool $bold = false, bool $center = false): void
    {
        $this->body .= '<w:p><w:pPr>' . ($center ? '<w:jc w:val="center"/>' : '<w:jc w:val="both"/>') . '</w:pPr><w:r>' . ($bold ? '<w:rPr><w:b/></w:rPr>' : '') . '<w:t xml:space="preserve">' . x($t) . '</w:t></w:r></w:p>';
    }

    public function code(string $t): void
    {
        $runs = '';
        foreach (preg_split('/\R/', rtrim($t)) as $i => $line) {
            $runs .= ($i ? '<w:br/>' : '') . '<w:t xml:space="preserve">' . x($line) . '</w:t>';
        }
        $this->body .= '<w:p><w:pPr><w:spacing w:before="60" w:after="120" w:line="200" w:lineRule="auto"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Courier New" w:hAnsi="Courier New" w:cs="Courier New"/><w:sz w:val="15"/></w:rPr>' . $runs . '</w:r></w:p>';
    }

    public function table(array $rows, array $widths, bool $header = true): void
    {
        $t = '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($widths) . '" w:type="dxa"/><w:tblBorders>';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $b) {
            $t .= '<w:' . $b . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
        }
        $t .= '</w:tblBorders></w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $t .= '<w:gridCol w:w="' . $w . '"/>';
        }
        $t .= '</w:tblGrid>';
        foreach ($rows as $ri => $row) {
            $t .= '<w:tr>' . ($ri === 0 && $header ? '<w:trPr><w:tblHeader/></w:trPr>' : '');
            foreach ($row as $ci => $cell) {
                $bold = ($ri === 0 && $header) || (is_array($cell) && !empty($cell['b']));
                $txt = is_array($cell) ? $cell['t'] : $cell;
                $span = is_array($cell) && isset($cell['span']) ? '<w:gridSpan w:val="' . $cell['span'] . '"/>' : '';
                $shade = is_array($cell) && !empty($cell['b']) ? '<w:shd w:val="clear" w:color="auto" w:fill="E7E6E6"/>' : '';
                $t .= '<w:tc><w:tcPr><w:tcW w:w="' . $widths[min($ci, count($widths) - 1)] . '" w:type="dxa"/>' . $span . $shade . '</w:tcPr><w:p><w:pPr><w:spacing w:after="40"/></w:pPr><w:r>' . ($bold ? '<w:rPr><w:b/><w:sz w:val="20"/></w:rPr>' : '<w:rPr><w:sz w:val="20"/></w:rPr>') . '<w:t xml:space="preserve">' . x($txt) . '</w:t></w:r></w:p></w:tc>';
            }
            $t .= '</w:tr>';
        }
        $this->body .= $t . '</w:tbl><w:p/>';
    }

    public function img(string $file, string $caption, float $widthIn = 6.0): void
    {
        [$w, $h] = getimagesize($file);
        $n = count($this->images) + 1;
        $this->images[$n] = $file;
        $cx = (int) ($widthIn * 914400);
        $cy = (int) ($cx * $h / $w);
        $this->body .= '<w:p><w:pPr><w:keepNext/><w:jc w:val="center"/></w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:docPr id="' . $n . '" name="Picture ' . $n . '" descr="' . x($caption) . '"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="' . $n . '" name="image' . $n . '.jpg"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rImg' . $n . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
        $this->p($caption, false, true);
    }

    public function pagebreak(): void
    {
        $this->body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
    }

    public function save(string $dir): void
    {
        @mkdir("$dir/_rels", 0777, true);
        @mkdir("$dir/word/_rels", 0777, true);
        @mkdir("$dir/word/media", 0777, true);
        file_put_contents("$dir/[Content_Types].xml", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpg" ContentType="image/jpeg"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
        file_put_contents("$dir/_rels/.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $rels = '<Relationship Id="rSty" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        foreach ($this->images as $n => $f) {
            copy($f, "$dir/word/media/image$n.jpg");
            $rels .= '<Relationship Id="rImg' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image' . $n . '.jpg"/>';
        }
        file_put_contents("$dir/word/_rels/document.xml.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        file_put_contents("$dir/word/styles.xml", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/><w:sz w:val="24"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style><w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="120"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="28"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="200" w:after="80"/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="24"/></w:rPr></w:style></w:styles>');
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"';
        file_put_contents("$dir/word/document.xml", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $this->body . '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="720" w:footer="720" w:gutter="0"/></w:sectPr></w:body></w:document>');
    }
}

function strip(string $rel): string
{
    return file_get_contents(dirname(__DIR__) . "/source-code/$rel");
}

// ---------- Appendix B: census code ----------
$b = new Doc();
$b->h('Appendix B. Relevant Source Code (census module, B.13 to B.17)');
$b->p('These sections continue Appendix B after B.12. The census module lets the barangay run a survey round of the household roster visit, record each visit in the field, and prepare the quarterly Community-Based Monitoring System (CBMR) report. The listings contain the code only; the comments were removed.');
$sections = [
    ['B.13 Survey rounds and household ranges', 'A survey round lists the households to visit. Each Barangay Health Worker is given a range of household numbers, with an optional sitio, so that two workers do not visit the same house.', ['includes/survey-rounds.php', 'includes/round-assignments.php']],
    ['B.14 Field Work house visit', 'The checklist of a visit, the saving of the facilities of the household, and the changes to the members that are sent to the Secretary for review instead of being written to the records directly.', ['includes/field-work.php']],
    ['B.15 Near-duplicate check', 'Compares names (spelling distance, sound and abbreviations) and birth dates to warn when a new person looks like a resident who is already recorded.', ['includes/duplicate-check.php']],
    ['B.16 Quarterly CBMR', 'Counts the totals of the report from the household and resident records, and merges what two people typed so that neither overwrites the other.', ['includes/cbmr.php']],
    ['B.17 Sitios list', 'The managed list of the sitios of the barangay, shown as a drop-down on every form, and the check that a submitted sitio is on the list.', ['includes/sitios.php']],
];
foreach ($sections as [$title, $desc, $files]) {
    $b->h($title, 2);
    $b->p($desc);
    foreach ($files as $f) {
        $b->p($f, true);
        $b->code(strip($f));
    }
}
$b->save("$out/B");

// ---------- Appendix C: evaluation tool and test documents ----------
$c = new Doc();
$c->h('APPENDIX C. EVALUATION TOOL/TEST DOCUMENTS');
$c->h('C.1 User Acceptance Questionnaire (ISO/IEC 25010)', 2);
$c->p('Name (optional): ______________________   Role: [ ] Barangay official or staff   [ ] Barangay Health Worker   [ ] Resident   Date: ____________');
$c->p('Directions: Please try the system. Then rate each statement from 5 to 1: 5 = strongly agree, 4 = agree, 3 = neutral, 2 = disagree, 1 = strongly disagree.');
$q = [
    'Functional suitability' => ['The system has all the functions I need for my work.', 'The functions give correct results (records, reports, documents, payments).', 'The system does what the barangay needs it to do.'],
    'Performance efficiency' => ['The pages open quickly.', 'Searching and making reports does not take long.', 'The system works well when many records are stored.'],
    'Compatibility' => ['The system works on the browser and the device I use.', 'The printed documents and reports look right.', 'The emails and text messages from the system arrive.'],
    'Usability' => ['The system is easy to learn.', 'The menus and buttons are easy to understand.', 'The messages tell me clearly what to do when something is wrong.'],
    'Reliability' => ['The system works every time I use it.', 'The system keeps my work when something goes wrong.', 'I can get the backup back when needed.'],
    'Security' => ['I can see only the pages that my role should see.', 'I feel that the personal information of residents is protected.', 'The login with a code makes me feel that my account is safe.'],
    'Maintainability' => ['Settings such as fees, contact details and permissions are easy to change.', 'The audit trail makes it easy to see who changed what.', 'The system can be corrected or improved without losing the records.'],
    'Portability' => ['The system can be opened from a computer or a phone.', 'The system can be moved to another host.', 'I can use it without installing anything.'],
];
$rows = [['No.', 'Statement', '5', '4', '3', '2', '1']];
$n = 0;
foreach ($q as $char => $stmts) {
    $rows[] = [['t' => $char, 'b' => true, 'span' => 7]];
    foreach ($stmts as $s) {
        $rows[] = [(string) ++$n, $s, '', '', '', '', ''];
    }
}
$c->table($rows, [600, 6240, 504, 504, 504, 504, 504]);
$c->p('Comments and suggestions: ______________________________________________________________');
$c->pagebreak();
$c->h('C.2 User Task Checklist', 2);
$c->p('Each tester performs the tasks for their role while the developers observe, then marks Pass or Fail and writes any problem seen. S1 to S16 are for the barangay officials, staff and Health Workers (each role does the tasks of its modules), and R1 to R8 are for the residents.');
$tasks = [
    ['S1', 'Log in with the password and the one-time code', 'The first page of the role opens'],
    ['S2', 'Add a resident, search for it, edit it and archive it', 'Each step is saved and shown'],
    ['S3', 'Add a household and see its members', 'The household and its members are listed'],
    ['S4', 'Record a blotter and search for it', 'The blotter is saved and found'],
    ['S5', 'Issue a walk-in Barangay Clearance and print it', 'The document is printed with a QR code'],
    ['S6', 'Scan the QR code of an issued document', 'The page says the document is genuine'],
    ['S7', 'Approve or reject a resident registration', 'The decision is saved'],
    ['S8', 'Review a survey submission and verify it', 'The resident record is created or updated'],
    ['S9', 'Generate the Population Report and export it', 'The report and the CSV file are correct'],
    ['S10', 'Post an announcement', 'It appears on the resident page'],
    ['S11', 'Reschedule or cancel a paid court reservation', 'The change is saved and the refund is tracked'],
    ['S12', 'Make a backup and download it', 'The backup file is made and downloaded'],
    ['S13', 'Give a range of households to a Health Worker in a survey round', 'The range is saved and the worker sees only those households under My households'],
    ['S14', 'Do a house visit in Field Work and save it as surveyed', 'The household is marked surveyed and the visit is saved'],
    ['S15', 'Approve the changes from a house visit', 'The member changes appear in the resident records'],
    ['S16', 'Fill in and submit the quarterly CBMR', 'The totals are saved and the report is marked submitted'],
    ['R1', 'Register an account with the email code, an ID photo and the location', 'The account is created and waits for the Secretary'],
    ['R2', 'Log in with the password and the one-time code', 'The portal opens'],
    ['R3', 'Request a document and pay', 'The document is issued after the payment'],
    ['R4', 'Print a copy of the document', 'The copy is numbered and has a QR code'],
    ['R5', 'Reserve the court and pay', 'The reservation is confirmed'],
    ['R6', 'Take the survey', 'The answers are saved for review'],
    ['R7', 'Read the announcements', 'The announcements are shown'],
    ['R8', 'Ask the chatbot a question', 'The chatbot answers'],
];
$rows = [['No.', 'Task', 'Expected result', 'Pass', 'Fail', 'Remarks']];
foreach ($tasks as $t) {
    $rows[] = [$t[0], $t[1], $t[2], '', '', ''];
}
$c->table($rows, [560, 2900, 2800, 560, 560, 1980]);
$c->h('C.3 Test Documents', 2);
$c->p('The automated test script and its full log of every run are kept with the project in the folder docs/thesis/testing. The manual click-through steps of the census functions (M4a to M4d) are in docs/testing/REGRESSION_CHECKLIST.md. The user acceptance letter, signed by the Punong Barangay after the demonstration, is added after this page.');
$c->save("$out/C");

// ---------- Appendix D: sample input/output/reports ----------
$f = dirname(__DIR__) . '/figures';
$d = new Doc();
$d->h('APPENDIX D. SAMPLE INPUT/OUTPUT/REPORTS');
$d->p('The samples below were made with the demonstration data of the system. The names are made up and do not belong to real residents.');
$d->h('D.1 Sample Input', 2);
$inputs = [
    ['fig-43-registration.jpg', 'Figure D.1. Resident registration form'],
    ['fig-45-document-request.jpg', 'Figure D.2. Document request form'],
    ['fig-54-walkin-issuance.jpg', 'Figure D.3. Walk-in issuance form'],
    ['fig-59a-field-work-visit-checklist.jpg', 'Figure D.4. House visit checklist (Field Work)'],
    ['fig-59b-field-work-visit-members.jpg', 'Figure D.5. House visit: household members'],
    ['fig-61b-household-form.jpg', 'Figure D.6. Household form'],
    ['fig-60b-cbmr-form.jpg', 'Figure D.7. Quarterly CBMR form'],
    ['fig-ug-blotter-form.jpg', 'Figure D.8. Blotter record form'],
];
foreach ($inputs as [$file, $cap]) {
    $d->img("$f/$file", $cap);
}
$d->h('D.2 Sample Output', 2);
$outputs = [
    ['fig-58-field-work-list.jpg', 'Figure D.9. Households to visit in a survey round'],
    ['fig-60a-cbmr-list.jpg', 'Figure D.10. Quarterly CBMR list'],
    ['fig-52-resident-records.jpg', 'Figure D.11. Resident records list'],
    ['fig-46-my-documents.jpg', 'Figure D.12. Issued documents of a resident'],
    ['fig-ug-printed-certificate.jpg', 'Figure D.13. Printed Certificate of Indigency with its QR code'],
];
foreach ($outputs as [$file, $cap]) {
    $d->img("$f/$file", $cap, $file === 'fig-ug-printed-certificate.jpg' ? 5.2 : 6.0);
}
$d->h('D.3 Sample Reports', 2);
$reports = [
    ['fig-62a-household-composition-report.jpg', 'Figure D.14. Household Composition report'],
    ['fig-62b-educational-attainment-report.jpg', 'Figure D.15. Educational Attainment report (list for the ALS)'],
    ['fig-ug-population-report-print.jpg', 'Figure D.16. Population Report as printed'],
    ['fig-ug-revenue.jpg', 'Figure D.17. Revenue Records'],
    ['fig-66-audit-trail.jpg', 'Figure D.18. Audit Trail report'],
];
foreach ($reports as [$file, $cap]) {
    $d->img("$f/$file", $cap);
}
$d->save("$out/D");

echo "Staged in $out\n";
