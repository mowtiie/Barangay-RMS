<?php
// Builds extracts/Evidence-Kit.docx: the printable forms for the interviews and the pilot evaluation
// (facilitator sheet, consent notice, interview guides, task checklists with the observer sheet, questionnaire).
// English with a Filipino line under each question. Usage: php build-evidence-kit.php [output .docx]

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$out = $argv[1] ?? (__DIR__ . '/extracts/Evidence-Kit.docx');

function x(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

class Doc
{
    public string $body = '';

    public function h(string $t, int $lvl = 1): void
    {
        $this->body .= '<w:p><w:pPr><w:pStyle w:val="Heading' . $lvl . '"/></w:pPr><w:r><w:t>' . x($t) . '</w:t></w:r></w:p>';
    }

    public function p(string $t, bool $bold = false, bool $italic = false): void
    {
        $this->body .= '<w:p><w:pPr><w:spacing w:after="80"/></w:pPr><w:r><w:rPr>' . ($bold ? '<w:b/>' : '') . ($italic ? '<w:i/>' : '') . '</w:rPr><w:t xml:space="preserve">' . x($t) . '</w:t></w:r></w:p>';
    }

    public function bullets(array $items): void
    {
        foreach ($items as $i) {
            $this->body .= '<w:p><w:pPr><w:spacing w:after="40"/><w:ind w:left="360" w:hanging="260"/></w:pPr><w:r><w:t xml:space="preserve">&#8226; ' . x($i) . '</w:t></w:r></w:p>';
        }
    }

    // a cell is a string, or [text, filipino] (two lines), or ['t' => text, 'b' => bold, 'span' => n]
    public function table(array $rows, array $widths, int $rowTwips = 0): void
    {
        $t = '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($widths) . '" w:type="dxa"/><w:tblBorders>';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $b) {
            $t .= '<w:' . $b . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
        }
        $t .= '</w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $t .= '<w:gridCol w:w="' . $w . '"/>';
        }
        $t .= '</w:tblGrid>';
        foreach ($rows as $ri => $row) {
            $t .= '<w:tr><w:trPr><w:cantSplit/>' . ($rowTwips && $ri > 0 ? '<w:trHeight w:val="' . $rowTwips . '" w:hRule="atLeast"/>' : '') . ($ri === 0 ? '<w:tblHeader/>' : '') . '</w:trPr>';
            $ci = 0;
            $cols = 0;
            foreach ($row as $cell) {
                $cols += is_array($cell) && isset($cell['span']) ? (int) $cell['span'] : 1;
            }
            if ($cols !== count($widths)) {
                fwrite(STDERR, "Row $ri has $cols columns, the table has " . count($widths) . "
");
                exit(1);
            }
            foreach ($row as $cell) {
                $span = is_array($cell) && isset($cell['span']) ? (int) $cell['span'] : 1;
                $w = 0;
                for ($k = 0; $k < $span; $k++) {
                    $w += $widths[$ci + $k] ?? 0;
                }
                $bold = $ri === 0 || (is_array($cell) && !empty($cell['b']));
                $shade = $ri === 0 || (is_array($cell) && !empty($cell['b'])) ? '<w:shd w:val="clear" w:color="auto" w:fill="E7E6E6"/>' : '';
                $lines = is_array($cell) ? (isset($cell['t']) ? [$cell['t']] : $cell) : [$cell];
                $paras = '';
                foreach ($lines as $li => $line) {
                    $paras .= '<w:p><w:pPr><w:spacing w:after="30"/></w:pPr><w:r><w:rPr>' . ($bold ? '<w:b/>' : '') . ($li > 0 ? '<w:i/>' : '') . '</w:rPr><w:t xml:space="preserve">' . x((string) $line) . '</w:t></w:r></w:p>';
                }
                $t .= '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/>' . ($span > 1 ? '<w:gridSpan w:val="' . $span . '"/>' : '') . $shade . '</w:tcPr>' . $paras . '</w:tc>';
                $ci += $span;
            }
            $t .= '</w:tr>';
        }
        $this->body .= $t . '</w:tbl><w:p><w:pPr><w:spacing w:after="60"/></w:pPr></w:p>';
    }

    public function pb(): void
    {
        $this->body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
    }
}

$d = new Doc();

// ---------------------------------------------------------------- 1. facilitator sheet
$d->h('Evidence Kit: interviews and pilot evaluation', 1);
$d->p('Web-Based Census Record Management System with E-Services Portal, Barangay Balibago, Lian, Batangas. For the facilitator. Do not hand this page to the participants.', false, true);
$d->h('Targets', 2);
$d->bullets([
    'Interviews: 5 to 8 people (the Secretary, the Treasurer if there, 1 or 2 Health Workers, 3 to 5 residents).',
    'Pilot evaluation: 10 to 12 people (5 or 6 officials, staff and Health Workers, and 6 to 8 residents). Many people do both, in one sitting.',
]);
$d->h('Bring', 2);
$d->bullets([
    'This kit, printed: 1 consent sheet per person, 1 interview guide per interviewer, 1 observer sheet and 1 questionnaire per evaluator, plus 5 spares of each.',
    'A laptop and a phone with a hotspot (the live site is https://balibago-rms.online). Charger and extension cord.',
    'A card with the demonstration logins (Secretary, Chairman, Health Worker and Resident accounts of the defense data). Never use a real resident\'s account, ID photo or details.',
    'A sample ID photo on the phone for the registration task. Payments use PayMongo test mode (test card 4343 4343 4343 4345, any future expiry, any three digits; check the PayMongo test cards page if it is refused).',
    'Pens, a clipboard, and a folder for the signed consent sheets (kept apart from the answer sheets).',
]);
$d->h('Flow for one person (about 25 minutes)', 2);
$d->table([
    ['Min', 'Step', 'Who'],
    ['3', 'Greet, explain, read the consent notice. The person signs the consent sheet and gets a code (P01, P02, ...). Write the code on every sheet of that person.', 'Facilitator'],
    ['8', 'Short interview (staff guide or resident guide). Take notes; record the voice only if the person agrees.', 'Interviewer'],
    ['10', 'Tasks for their role on the live site. The person does them; the observer marks Pass, Help or Fail on the observer sheet.', 'Observer'],
    ['4', 'Questionnaire. The person circles a number for each statement. A statement they cannot judge is left blank.', 'Facilitator'],
], [700, 7000, 1660]);
$d->h('Rules', 2);
$d->bullets([
    'Stay neutral. Do not coach, do not defend the system, and do not hint at the "right" rating.',
    'If the person asks for help during a task, give the smallest hint and mark Help. If they cannot finish, mark Fail. Note what went wrong.',
    'Read a statement aloud in Filipino if the person asks. Do not explain what the answer should be.',
    'Keep every rating as given, including low ones. Never fill in or change a sheet afterwards.',
    'Use a code, never a name, on the answer sheets. The signed consent sheets stay in the folder.',
]);
$d->h('After the visit', 2);
$d->bullets([
    'Type each questionnaire into ratings.csv (one row per person: code, group, then q1 to q24; leave a blank for a skipped statement) and each observer sheet into tasks.csv (code, task, pass, fail or help).',
    'Run: php docs/thesis/uat/uat-tabulate.php ratings.csv tasks.csv --separate-bhw. The tool prints Tables 90, 92 and 93 and the numbers for the paper.',
    'Group is staff (officials and staff), bhw (Health Worker) or resident. A person with 16 or more answered statements counts.',
]);
$d->pb();

// ---------------------------------------------------------------- 2. consent
$d->h('Consent and privacy notice / Pahintulot at abiso sa privacy', 1);
$d->p('English', true);
$d->p('We are BSIT students of STI College Balayan (Group 2). Our capstone project is the Web-Based Census Record Management System with E-Services Portal for Barangay Balibago, Lian. We would like to ask you a few questions, and to ask you to try the system and rate it. Taking part is voluntary and you may stop at any time without any problem. We will not write your name in our paper; we use a code (P01, P02, ...). We keep only your answers and ratings. Under the Data Privacy Act of 2012 (RA 10173) they are used only for this study and are kept by the proponents.');
$d->p('Filipino', true);
$d->p('Kami ay mga mag-aaral ng BSIT sa STI College Balayan (Group 2). Ang aming capstone project ay ang Web-Based Census Record Management System with E-Services Portal para sa Barangay Balibago, Lian. Nais po naming magtanong sa inyo, at hilingin na subukan at i-rate ang sistema. Boluntaryo po ang pagsali at maaari kayong huminto anumang oras nang walang problema. Hindi po namin isusulat ang inyong pangalan sa aming papel; gagamit kami ng code (P01, P02, ...). Mga sagot at rating lamang ang aming iingatan. Alinsunod sa Data Privacy Act of 2012 (RA 10173), gagamitin lamang ang mga ito sa pag-aaral na ito at iingatan ng mga proponent.');
$d->table([
    ['Consent / Pahintulot', 'Recording / Pag-record (optional / opsyonal)'],
    ['[ ]  I agree to take part. / Pumapayag akong sumali.', '[ ]  You may record my voice during the interview (optional). / Maaaring i-record ang boses ko sa interview (opsyonal).'],
    [['span' => 2, 't' => 'Name and signature (this sheet stays in the folder, apart from the answers) / Pangalan at lagda (mananatili ang sheet na ito sa folder, hiwalay sa mga sagot):']],
    ['Role / Tungkulin:  [ ] Official or staff   [ ] Health Worker   [ ] Resident', 'Date / Petsa:                    Participant code / Code:  P____'],
], [4680, 4680], 700);
$d->pb();

// ---------------------------------------------------------------- 3. interview guides
$d->h('Interview guide A: officials, staff and Health Workers', 1);
$d->p('Ask in Filipino or English. 8 minutes. Write short notes under each question. Code: P____   Role: ______________   Date: __________');
$a = [
    ['How do residents request a barangay clearance or certificate today? About how many requests a week, and how long does one take?', 'Paano po ngayon humihingi ng clearance o certificate ang mga residente? Ilan po ang request kada linggo at gaano katagal ang isa?'],
    ['How are records searched when someone asks for them (a resident, DILG, PNP, DSWD)? How long does it take?', 'Paano po hinahanap ang mga record kapag may humihingi (residente, DILG, PNP, DSWD)? Gaano katagal?'],
    ['How is the court reservation handled now? Has there been a double booking or a quarrel over the schedule?', 'Paano po ang reservation ng court ngayon? Nagkaroon na po ba ng double booking o alitan sa schedule?'],
    ['How is the house-to-house census done now, and how long does it take?', 'Paano po ginagawa ang house-to-house na census at gaano katagal?'],
    ['Which reports are asked of the barangay (vaccinated, senior citizens, unemployed, ...) and how are they prepared?', 'Anong mga report ang hinihingi sa barangay (bakunado, senior citizen, walang trabaho, ...) at paano ginagawa?'],
    ['How are fees paid and recorded now (cash, check)? If residents pay online, where should the money go and who should check it?', 'Paano po binabayaran at itinatala ang bayad ngayon (cash, tseke)? Kung online magbabayad, saan dapat mapunta ang pera at sino ang magche-check?'],
    ['Who may see blotter records, especially cases of minors or violence against women and children?', 'Sino po ang puwedeng makakita ng blotter, lalo na ang kaso ng menor de edad o karahasan laban sa kababaihan at bata?'],
    ['What is the biggest problem in your work now, and what would help most?', 'Ano po ang pinakamalaking problema sa trabaho ninyo ngayon at ano ang pinakamakakatulong?'],
    ['Do most residents have a smartphone and mobile data? Who will need help to use the portal?', 'May smartphone at mobile data po ba ang karamihan ng residente? Sino po ang mangangailangan ng tulong sa portal?'],
];
$rows = [['No.', 'Question / Tanong', 'Notes']];
foreach ($a as $i => $q) {
    $rows[] = [(string) ($i + 1), $q, ''];
}
$d->table($rows, [500, 5160, 3700], 900);
$d->pb();

$d->h('Interview guide B: residents', 1);
$d->p('Ask in Filipino. 5 minutes. Code: P____   Age group: [ ] under 30  [ ] 30 to 59  [ ] 60 or older   Date: __________');
$b = [
    ['How often do you go to the barangay hall for a document or the court, and how long does it take?', 'Gaano po kayo kadalas pumunta sa barangay hall para sa dokumento o sa court, at gaano katagal?'],
    ['Do you have a smartphone and internet?', 'May smartphone at internet po ba kayo?'],
    ['Would you request documents online? What would make it hard for you?', 'Gagamit po ba kayo ng online na paghingi ng dokumento? Ano po ang magiging mahirap?'],
    ['Is paying online (GCash, bank) fine for you, or do you prefer to pay at the hall?', 'Okay po ba sa inyo ang online payment (GCash, bank) o mas gusto ninyong magbayad sa hall?'],
    ['What would you like us to improve?', 'Ano po ang gusto ninyong ma-improve namin?'],
];
$rows = [['No.', 'Question / Tanong', 'Notes']];
foreach ($b as $i => $q) {
    $rows[] = [(string) ($i + 1), $q, ''];
}
$d->table($rows, [500, 5160, 3700], 1000);
$d->pb();

// ---------------------------------------------------------------- 4. tasks and observer sheet
$d->h('Task checklists and observer sheet', 1);
$d->p('One sheet per person, filled in by the observer while the person works. Mark P (Pass: done without help), H (Help: needed a hint) or F (Fail: could not finish). Code: P____   Role: [ ] Official or staff  [ ] Health Worker  [ ] Resident   Date: ________   Observer: ______________');
$d->p('Officials and staff (Secretary or Chairman)', true);
$staff = [
    ['S1', 'Log in (password, and the one-time code if asked)'],
    ['S2', 'Add a resident, search for it, edit it and archive it'],
    ['S5', 'Issue a walk-in Barangay Clearance and print it'],
    ['S6', 'Scan or type the QR reference of an issued document on the public verify page'],
    ['S7', 'Approve or reject a resident registration'],
    ['S8', 'Review a census submission and verify it'],
    ['S9', 'Open the Population Report and export it'],
    ['S10', 'Post an announcement'],
];
$rows = [['No.', 'Task', 'P', 'H', 'F', 'What went wrong']];
foreach ($staff as $t) {
    $rows[] = [$t[0], $t[1], '', '', '', ''];
}
$d->table($rows, [600, 4560, 500, 500, 500, 2700], 520);
$d->p('Health Workers', true);
$bhw = [
    ['S1', 'Log in (password, and the one-time code if asked)'],
    ['S3', 'Add a household and see its members'],
    ['S14', 'Do a house visit in Field Work and mark the household counted'],
    ['S16', 'Fill in and submit the quarterly CBMR'],
];
$rows = [['No.', 'Task', 'P', 'H', 'F', 'What went wrong']];
foreach ($bhw as $t) {
    $rows[] = [$t[0], $t[1], '', '', '', ''];
}
$d->table($rows, [600, 4560, 500, 500, 500, 2700], 520);
$d->p('Residents (use a demonstration resident account)', true);
$res = [
    ['R2', 'Log in (password, and the one-time code if asked)'],
    ['R3', 'Request a document and pay (PayMongo test mode)'],
    ['R4', 'Open My Documents and print a numbered copy'],
    ['R5', 'Reserve the court for a free date and pay (test mode)'],
    ['R7', 'Read the announcements'],
    ['R8', 'Ask the chatbot a question'],
];
$rows = [['No.', 'Task', 'P', 'H', 'F', 'What went wrong']];
foreach ($res as $t) {
    $rows[] = [$t[0], $t[1], '', '', '', ''];
}
$d->table($rows, [600, 4560, 500, 500, 500, 2700], 520);
$d->p('Problems seen or comments from the person:  ____________________________________________________________');
$d->pb();

// ---------------------------------------------------------------- 5. questionnaire
$d->h('User acceptance questionnaire (ISO/IEC 25010) / Talatanungan', 1);
$d->p('Code: P____   Role: [ ] Official or staff  [ ] Health Worker  [ ] Resident   Date: __________');
$d->p('Directions: You have tried the system. Circle a number for each statement: 5 = strongly agree, 4 = agree, 3 = neutral, 2 = disagree, 1 = strongly disagree. If you cannot judge a statement, leave it blank.');
$d->p('Panuto: Nasubukan na ninyo ang sistema. Bilugan ang numero sa bawat pahayag: 5 = lubos na sumasang-ayon, 4 = sumasang-ayon, 3 = neutral, 2 = hindi sumasang-ayon, 1 = lubos na hindi sumasang-ayon. Kung hindi ninyo kayang husgahan ang isang pahayag, iwanang blangko.', false, true);
$q = [
    'Functional suitability' => [
        ['The system has all the functions I need for my work.', 'May lahat ng function ang sistema na kailangan ko sa trabaho ko.'],
        ['The functions give correct results (records, reports, documents, payments).', 'Tama ang resulta ng mga function (record, report, dokumento, bayad).'],
        ['The system does what the barangay needs it to do.', 'Nagagawa ng sistema ang kailangan ng barangay.'],
    ],
    'Performance efficiency' => [
        ['The pages open quickly.', 'Mabilis bumukas ang mga pahina.'],
        ['Searching and making reports does not take long.', 'Hindi natatagalan ang paghahanap at paggawa ng report.'],
        ['The system works well when many records are stored.', 'Maayos pa rin ang sistema kahit marami ang naka-save na record.'],
    ],
    'Compatibility' => [
        ['The system works on the browser and the device I use.', 'Gumagana ang sistema sa browser at device na gamit ko.'],
        ['The printed documents and reports look right.', 'Maayos ang itsura ng mga naka-print na dokumento at report.'],
        ['The emails and text messages from the system arrive.', 'Dumarating ang mga email at text message mula sa sistema.'],
    ],
    'Usability' => [
        ['The system is easy to learn.', 'Madaling matutunan ang sistema.'],
        ['The menus and buttons are easy to understand.', 'Madaling intindihin ang mga menu at button.'],
        ['The messages tell me clearly what to do when something is wrong.', 'Malinaw ang mga mensahe kung ano ang gagawin kapag may mali.'],
    ],
    'Reliability' => [
        ['The system works every time I use it.', 'Gumagana ang sistema sa bawat paggamit ko.'],
        ['The system keeps my work when something goes wrong.', 'Hindi nawawala ang ginawa ko kapag may nangyaring problema.'],
        ['I can get the backup back when needed.', 'Naibabalik ko ang backup kapag kailangan.'],
    ],
    'Security' => [
        ['I can see only the pages that my role should see.', 'Nakikita ko lang ang mga pahinang para sa tungkulin ko.'],
        ['I feel that the personal information of residents is protected.', 'Pakiramdam ko ay protektado ang personal na impormasyon ng mga residente.'],
        ['The login with a code makes me feel that my account is safe.', 'Dahil sa login na may code, pakiramdam ko ay ligtas ang account ko.'],
    ],
    'Maintainability' => [
        ['Settings such as fees, contact details and permissions are easy to change.', 'Madaling baguhin ang mga setting tulad ng bayarin, contact details at permissions.'],
        ['The audit trail makes it easy to see who changed what.', 'Madaling makita sa audit trail kung sino ang nagbago ng ano.'],
        ['The system can be corrected or improved without losing the records.', 'Maaaring ayusin o pagandahin ang sistema nang hindi nawawala ang mga record.'],
    ],
    'Portability' => [
        ['The system can be opened from a computer or a phone.', 'Mabubuksan ang sistema sa computer o sa cellphone.'],
        ['The system can be moved to another host.', 'Maaaring ilipat ang sistema sa ibang host.'],
        ['I can use it without installing anything.', 'Magagamit ko ito nang hindi kailangang mag-install ng anuman.'],
    ],
];
$rows = [['No.', 'Statement / Pahayag', '5', '4', '3', '2', '1']];
$n = 0;
foreach ($q as $char => $stmts) {
    $rows[] = [['t' => $char, 'b' => true, 'span' => 7]];
    foreach ($stmts as $s) {
        $rows[] = [(string) ++$n, $s, '', '', '', '', ''];
    }
}
$d->table($rows, [600, 6360, 480, 480, 480, 480, 480]);
$d->p('Comments and suggestions / Mga komento at mungkahi:  ______________________________________________________');
$d->pb();

// ---------------------------------------------------------------- 6. data entry
$d->h('Data entry (for the proponents)', 1);
$d->p('ratings.csv: the first line is respondent,group,q1,q2,...,q24. One line per person, for example:');
$d->p('P01,resident,4,4,5,4,4,4,5,4,4,5,5,4,4,,,4,4,5,,,,5,4,5', false, true);
$d->p('The blanks are statements the person could not judge. group is staff, bhw or resident. Never use a name in this file.');
$d->p('tasks.csv: the first line is respondent,task,result. One line per task tried, for example:');
$d->p('P01,R3,pass   or   P01,R5,help   or   P01,R8,fail', false, true);
$d->p('Run php docs/thesis/uat/uat-tabulate.php ratings.csv tasks.csv --separate-bhw and copy the tables into the paper.');

// ---------------------------------------------------------------- package
$stage = sys_get_temp_dir() . '/evidence-kit-' . getmypid();
@mkdir("$stage/_rels", 0777, true);
@mkdir("$stage/word/_rels", 0777, true);
$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
file_put_contents("$stage/[Content_Types].xml", $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
file_put_contents("$stage/_rels/.rels", $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
file_put_contents("$stage/word/_rels/document.xml.rels", $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rSty" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
$font = '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/>';
file_put_contents("$stage/word/styles.xml", $xml . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr>' . $font . '<w:sz w:val="21"/><w:szCs w:val="21"/><w:lang w:val="en-US" w:eastAsia="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="80" w:line="259" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style><w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="120" w:after="160"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="160" w:after="80"/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style></w:styles>');
file_put_contents("$stage/word/document.xml", $xml . '<w:document ' . $ns . '><w:body>' . $d->body . '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1080" w:right="1440" w:bottom="1080" w:left="1440" w:header="720" w:footer="720" w:gutter="0"/></w:sectPr></w:body></w:document>');

foreach (['[Content_Types].xml', 'word/document.xml', 'word/styles.xml'] as $f) {
    $dom = new DOMDocument();
    if (!@$dom->load("$stage/$f")) {
        fwrite(STDERR, "Malformed XML in $f\n");
        exit(1);
    }
}

$script = $stage . '.ps1';
$ps = [
    '$ErrorActionPreference = "Stop"',
    'Add-Type -AssemblyName System.IO.Compression.FileSystem',
    '$b = "' . str_replace('/', '\\', $stage) . '"',
    '$d = "' . str_replace('/', '\\', $out) . '"',
    'if (Test-Path $d) { Remove-Item $d -Force }',
    '$z = [System.IO.Compression.ZipFile]::Open($d, "Create")',
    '[void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($z, (Join-Path $b "[Content_Types].xml"), "[Content_Types].xml")',
    'Get-ChildItem $b -Recurse -File | Where-Object { $_.Name -ne "[Content_Types].xml" } | ForEach-Object {',
    '    $rel = $_.FullName.Substring($b.Length + 1).Replace("\\", "/")',
    '    [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($z, $_.FullName, $rel)',
    '}',
    '$z.Dispose()',
];
file_put_contents($script, implode("\r\n", $ps) . "\r\n");
exec('powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($script), $o, $code);
unlink($script);
if ($code !== 0) {
    fwrite(STDERR, "zip failed\n" . implode("\n", $o) . "\n");
    exit(1);
}
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
}
rmdir($stage);
echo 'Wrote ' . $out . "\n";
