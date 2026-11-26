<?php
// Builds the Word file of the Chapter 4 test tables from results.json (the output of run_all.py).
// Usage: php build-test-tables.php [first table number] [output .docx]
// The page, font and table layout follow the paper: Letter, left margin 1.5", other margins 1", Times New Roman 12 pt,
// table caption above the table, grey header row, 6" wide table.

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$first = (int) ($argv[1] ?? 37);
$out = $argv[2] ?? (__DIR__ . '/Test-Tables.docx');
$results = json_decode(file_get_contents(__DIR__ . '/results.json'), true);

// Table title => the results.json modules that make up the table, in the order of the paper.
$tables = [
    ['Login Module Testing (staff)', ['Login Module']],
    ['Logout Module Testing', ['Logout Module']],
    ['Resident Records Module Testing', ['Resident Records', 'Resident Records Module']],
    ['Resident Verification Module Testing', ['Resident Verification Module']],
    ['Household Records Module Testing', ['Household Records']],
    ['Blotter Records Module Testing', ['Blotter Records']],
    ['Blotter Reasons Module Testing', ['Blotter Reasons Module']],
    ['Dispute Settlement Records Module Testing', ['Dispute Settlement Records']],
    ['Barangay Employee Records Module Testing', ['Barangay Employee Records', 'Barangay Employee Records Module']],
    ['Document Request Module Testing (staff)', ['Document Request Module']],
    ['QR Verification Testing', ['QR Verification']],
    ['Revenue Records Module Testing', ['Revenue Records Module']],
    ['Population Report Testing', ['Population Report']],
    ['Gender List Report Testing', ['Gender List Report']],
    ['Voter Status Report Testing', ['Voter Status Report']],
    ['Vaccination Report Testing', ['Vaccination Report']],
    ['Employment Report Testing', ['Employment Report']],
    ['Senior Citizen Report Testing', ['Senior Citizen Report']],
    ['Deceased Residents Report Testing', ['Deceased Residents Report']],
    ['Blotter Report Testing', ['Blotter Report']],
    ['Household Composition Report Testing', ['Household Composition Report']],
    ['Educational Attainment Report Testing', ['Educational Attainment Report']],
    ['Report Export Logging Testing', ['Reports Module']],
    ['Audit Trail Report Testing', ['Audit Trail Report']],
    ['Announcements Module Testing', ['Announcements Module']],
    ['Court Reservations Module Testing (staff)', ['Court Reservations Module (staff)']],
    ['Census Module Testing', ['Census Module']],
    ['Census Review Module Testing', ['Census Review Module']],
    ['Census Rounds Module Testing', ['Census Rounds Module']],
    ['Field Work (House Visit) Testing', ['Field Work (house visit)']],
    ['Quarterly CBMR Module Testing', ['Quarterly CBMR Module']],
    ['Sitios Module Testing', ['Sitios (list of sitios)']],
    ['Staff Accounts Module Testing', ['Staff Accounts', 'Staff Accounts Module']],
    ['Role Permissions Module Testing', ['Role Permissions Module']],
    ['Fees and Validity Module Testing', ['Fees and Validity Module']],
    ['Barangay Settings Module Testing', ['Barangay Settings Module']],
    ['Document Purposes Module Testing', ['Document Purposes Module']],
    ['Data Retention Testing', ['Data Retention (automatic deletion)']],
    ['Registration Module Testing (resident)', ['Registration Module']],
    ['Resident Login Module Testing', ['Resident Login']],
    ['Request a Document Module in Resident Page Testing', ['Request a Document Module in Resident Page']],
    ['Request Tracker Module in Resident Page Testing', ['Request Tracker Module in Resident Page']],
    ['Court Reservation Module in Resident Page Testing', ['Court Reservation Module in Resident Page']],
    ['Chatbot Module Testing', ['Chatbot Module']],
    ['FAQ Page Testing', ['FAQ Page']],
    ['Forgot Password and Resident Profile Testing', ['Forgot Password', 'Resident Profile Module']],
    ['Integration Testing', ['Integration Testing']],
    ['Access Control Testing', ['Access Control']],
    ['Security Checks Testing', ['Security Checks']],
    ['Performance Testing', ['Performance']],
    ['Backup and Restore Module Testing', ['Backup and Restore Module']],
    ['Payment Webhook Testing', ['Payment Webhook']],
];

// every module of the results must be in exactly one table
$used = [];
foreach ($tables as [$title, $mods]) {
    foreach ($mods as $m) {
        if (!isset($results[$m])) {
            fwrite(STDERR, "No results for '$m' (table '$title').\n");
            exit(1);
        }
        if (isset($used[$m])) {
            fwrite(STDERR, "'$m' is in two tables.\n");
            exit(1);
        }
        $used[$m] = true;
    }
}
$missing = array_diff(array_keys($results), array_keys($used));
if ($missing) {
    fwrite(STDERR, "Modules without a table: " . implode(', ', $missing) . "\n");
    exit(1);
}

function x(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function cell(string $text, int $w, bool $center = false, bool $header = false): string
{
    return '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/></w:tcPr>'
        . '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/>' . ($center ? '<w:jc w:val="center"/>' : '<w:jc w:val="left"/>') . '</w:pPr>'
        . '<w:r><w:rPr>' . ($header ? '<w:b/><w:bCs/>' : '<w:b w:val="0"/><w:bCs w:val="0"/>') . '</w:rPr><w:t xml:space="preserve">' . x($text) . '</w:t></w:r></w:p></w:tc>';
}

// The header of the paper's test tables: three merged columns, and "Result" over Pass and Fail.
function headerRows(array $labels, array $widths): string
{
    $hc = static fn (string $text, int $w, string $extra) => '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/>' . $extra . '<w:vAlign w:val="center"/></w:tcPr>'
        . '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:bCs/></w:rPr><w:t xml:space="preserve">' . x($text) . '</w:t></w:r></w:p></w:tc>';
    $blank = static fn (int $w) => '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/><w:vMerge/></w:tcPr><w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr></w:p></w:tc>';
    $r1 = '<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>';
    $r2 = '<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>';
    foreach ([0, 1, 2] as $i) {
        $r1 .= $hc($labels[$i], $widths[$i], '<w:vMerge w:val="restart"/>');
        $r2 .= $blank($widths[$i]);
    }
    $r1 .= $hc('Result', $widths[3] + $widths[4], '<w:gridSpan w:val="2"/>') . '</w:tr>';
    $r2 .= $hc('Pass', $widths[3], '') . $hc('Fail', $widths[4], '') . '</w:tr>';
    return $r1 . $r2;
}

function table(array $labels, array $rows, array $widths, int $centerFrom = 2): string
{
    $black = '<w:top w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:left w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:bottom w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:right w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:insideH w:val="single" w:sz="4" w:space="0" w:color="000000"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
    $t = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="' . array_sum($widths) . '" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders>' . $black . '</w:tblBorders><w:tblLayout w:type="fixed"/><w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid>';
    foreach ($widths as $w) {
        $t .= '<w:gridCol w:w="' . $w . '"/>';
    }
    $t .= '</w:tblGrid>' . headerRows($labels, $widths);
    foreach ($rows as $r) {
        $t .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        foreach ($r as $i => $v) {
            $t .= cell((string) $v, $widths[$i], $i >= $centerFrom);
        }
        $t .= '</w:tr>';
    }
    return $t . '</w:tbl>';
}

function para(string $style, string $text): string
{
    return '<w:p><w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr><w:r><w:t xml:space="preserve">' . x($text) . '</w:t></w:r></w:p>';
}

// ---- summary ----
// The paper's levels: unit testing (every module), integration testing, and system testing (access control, security,
// performance, backup and restore, and the payment webhook).
$levels = ['Unit testing' => [0, 0, 0, 0], 'Integration testing' => [0, 0, 0, 0], 'System testing' => [0, 0, 0, 0]];
foreach ($results as $m => $rows) {
    $lvl = match ($m) {
        'Integration Testing' => 'Integration testing',
        'Access Control', 'Security Checks', 'Performance', 'Backup and Restore Module', 'Payment Webhook' => 'System testing',
        default => 'Unit testing',
    };
    $levels[$lvl][0] += count($rows);
    $levels[$lvl][1] += array_sum(array_column($rows, 'n'));
    $levels[$lvl][2] += array_sum(array_column($rows, 'p'));
    $levels[$lvl][3] += array_sum(array_column($rows, 'x'));
}
$tot = [0, 0, 0, 0];
$sumRows = [];
foreach ($levels as $name => $v) {
    $sumRows[] = [$name, $v[0], $v[1], $v[2], $v[3]];
    foreach ($v as $i => $n) {
        $tot[$i] += $n;
    }
}
$sumRows[] = ['Total', $tot[0], $tot[1], $tot[2], $tot[3]];

$text = require __DIR__ . '/testing-text.php';
$wordy = [];

// the number of every table, so that the text can refer to it
$numbers = ['summary' => $first];
$n = $first + 1;
foreach ($tables as [$title]) {
    $numbers[$title] = $n++;
}
foreach ($tables as [$title]) {
    if (!isset($text['tables'][$title])) {
        fwrite(STDERR, "No description for the table '$title' in testing-text.php.\n");
        exit(1);
    }
}
$fill = static function (string $s, ?string $title = null) use ($numbers, $tot): string {
    $map = [
        '{functions}' => (string) $tot[0], '{runs}' => (string) $tot[1], '{passed}' => (string) $tot[2],
        '{t_summary}' => 'Table ' . $numbers['summary'], '{t_integration}' => 'Table ' . $numbers['Integration Testing'],
        '{t_access}' => 'Table ' . $numbers['Access Control Testing'], '{t_security}' => 'Table ' . $numbers['Security Checks Testing'],
        '{t_performance}' => 'Table ' . $numbers['Performance Testing'], '{t_backup}' => 'Table ' . $numbers['Backup and Restore Module Testing'],
        '{t_webhook}' => 'Table ' . $numbers['Payment Webhook Testing'],
        '{t}' => $title !== null ? 'Table ' . $numbers[$title] : '{t}',
    ];
    return strtr($s, $map);
};
$bodyPara = static fn (string $t, string $style = 'BodyText') => para($style, $t);
$bullet = static fn (string $t) => '<w:p><w:pPr><w:pStyle w:val="ListBullet"/><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t xml:space="preserve">' . x($t) . '</w:t></w:r></w:p>';

$body = para('Heading2', 'Testing') . $bodyPara($fill($text['intro']));
$body .= para('Heading3', 'Testing Approach');
foreach ($text['approach'] as $p) {
    $body .= $bodyPara($fill($p));
}
$body .= para('TableCaption', 'Table ' . $numbers['summary'] . ': Summary of the Test Results');
$body .= table(['Test level', 'Functions or scenarios', 'No. of times tested'], $sumRows, [2501, 2804, 947, 904, 906], 1);
$body .= para('Heading3', 'Unit Testing') . $bodyPara($fill($text['unit']));

foreach ($tables as [$title, $mods]) {
    if ($title === 'Integration Testing') {
        $body .= para('Heading3', 'Integration Testing');
        foreach ($text['integration'] as $p) {
            $body .= $bodyPara($fill($p));
        }
    }
    if ($title === 'Access Control Testing') {
        $body .= para('Heading3', 'System Testing') . $bodyPara($fill($text['system'][0]));
    }
    $rows = [];
    $failed = [];
    $runs = 0;
    foreach ($mods as $m) {
        foreach ($results[$m] as $r) {
            if (strlen($r['f']) > 32 || str_contains($r['f'], '(')) {
                $wordy[] = $title . ': ' . $r['f'];
            }
            $rows[] = [$r['f'], $r['e'], $r['n'], $r['p'], $r['x']];
            $runs += $r['n'];
            if ($r['x'] > 0) {
                $failed[] = $r['f'];
            }
        }
    }
    [$what, $desc] = $text['tables'][$title];
    $fn = count($rows);
    $isScenario = $title === 'Integration Testing';
    if (!$failed) {
        if ($fn === 1) {
            $note = 'The function of ' . $what . ' passed in all ' . $runs . ' runs.';
        } else {
            $note = 'All ' . $fn . ($isScenario ? ' scenarios' : ' functions of ' . $what) . ' passed in all ' . $runs . ' runs.';
        }
    } else {
        $note = 'Of the ' . $fn . ($isScenario ? ' scenarios' : ' functions of ' . $what) . ', ' . count($failed) . ' did not pass in every run: ' . implode(', ', $failed) . '.';
    }
    $body .= $bodyPara($fill($desc, $title));
    $body .= para('TableCaption', 'Table ' . $numbers[$title] . ': ' . $title);
    $body .= table(['Functionality', 'Expected Outcome', 'No. of times tested'], $rows, [2501, 2804, 947, 904, 906]);
    if ($isScenario) {
        $body .= $bodyPara('The steps of each scenario:', 'TableNote');
        foreach ($text['integration_steps'] as $step) {
            $body .= $bullet($step);
        }
    }
    $body .= $bodyPara($note, 'TableNote');
    if ($title === 'Performance Testing') {
        $body .= $bodyPara($fill($text['system'][1]));
    }
}

// ---- package ----
$stage = sys_get_temp_dir() . '/test-tables-' . getmypid();
@mkdir("$stage/_rels", 0777, true);
@mkdir("$stage/word/_rels", 0777, true);
$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

file_put_contents("$stage/[Content_Types].xml", $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/><Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/></Types>');
file_put_contents("$stage/_rels/.rels", $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
file_put_contents("$stage/word/_rels/document.xml.rels", $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rSty" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rFtr" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/><Relationship Id="rSet" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/><Relationship Id="rNum" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/></Relationships>');
file_put_contents("$stage/word/numbering.xml", $xml . '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="&#8226;"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="540" w:hanging="360"/></w:pPr><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/></w:rPr></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>');
file_put_contents("$stage/word/settings.xml", $xml . '<w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:view w:val="print"/><w:defaultTabStop w:val="720"/><w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>');

$font = '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/>';
file_put_contents("$stage/word/styles.xml", $xml . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    . '<w:docDefaults><w:rPrDefault><w:rPr>' . $font . '<w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="en-US" w:eastAsia="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="360" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
    . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
    . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/><w:spacing w:after="360" w:line="360" w:lineRule="auto"/><w:jc w:val="both"/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:bCs/></w:rPr></w:style>'
    . '<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="240" w:after="240" w:line="360" w:lineRule="auto"/><w:jc w:val="both"/><w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:i/><w:iCs/></w:rPr></w:style>'
    . '<w:style w:type="paragraph" w:styleId="BodyText"><w:name w:val="Body of Research"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:widowControl w:val="0"/><w:spacing w:after="240" w:line="360" w:lineRule="auto"/><w:jc w:val="both"/></w:pPr></w:style>'
    . '<w:style w:type="paragraph" w:customStyle="1" w:styleId="TableNote"><w:name w:val="Table Note"/><w:basedOn w:val="BodyText"/><w:qFormat/><w:pPr><w:spacing w:before="120" w:after="240"/></w:pPr></w:style>'
    . '<w:style w:type="paragraph" w:styleId="ListBullet"><w:name w:val="List Bullet"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:widowControl w:val="0"/><w:spacing w:after="120" w:line="360" w:lineRule="auto"/><w:jc w:val="both"/></w:pPr></w:style>'
    . '<w:style w:type="paragraph" w:customStyle="1" w:styleId="TableCaption"><w:name w:val="Table Caption"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="120" w:line="360" w:lineRule="auto"/><w:jc w:val="center"/></w:pPr><w:rPr><w:b/><w:bCs/></w:rPr></w:style>'
    . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/><w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
    . '<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:basedOn w:val="TableNormal"/><w:uiPriority w:val="39"/><w:pPr><w:jc w:val="left"/></w:pPr><w:rPr><w:b w:val="0"/><w:bCs w:val="0"/></w:rPr><w:tblPr><w:tblBorders><w:top w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:left w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:bottom w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:right w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:insideH w:val="single" w:sz="4" w:space="0" w:color="auto"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="auto"/></w:tblBorders></w:tblPr></w:style>'
    . '<w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:pos="8640"/></w:tabs><w:spacing w:line="276" w:lineRule="auto"/></w:pPr><w:rPr><w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr></w:style>'
    . '</w:styles>');
file_put_contents("$stage/word/footer1.xml", $xml . '<w:ftr ' . $ns . '><w:p><w:pPr><w:pStyle w:val="Footer"/></w:pPr><w:r><w:t>STI College Balayan</w:t></w:r><w:r><w:tab/></w:r><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:ftr>');
file_put_contents("$stage/word/document.xml", $xml . '<w:document ' . $ns . '><w:body>' . $body . '<w:sectPr><w:footerReference w:type="default" r:id="rFtr"/><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="2160" w:header="720" w:footer="288" w:gutter="0"/></w:sectPr></w:body></w:document>');

// zip (System.IO.Compression through a temporary PowerShell script; [Content_Types].xml first)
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
if ($wordy) {
    // the adviser wants short Functionality names; add them to functionality_names.py
    echo "Names that are long or explained in brackets (shorten them in functionality_names.py):\n  " . implode("\n  ", $wordy) . "\n";
}
echo 'Wrote ' . $out . ' (' . ($n - $first) . ' tables, Table ' . $first . ' to Table ' . ($n - 1) . ")\n";
echo sprintf("Total: %d functions or scenarios, %d runs, %d passed, %d failed\n", $tot[0], $tot[1], $tot[2], $tot[3]);
