<?php
// Builds extracts/References.docx: the reference list in the coordinator's APA format (hanging indent 0.5",
// double spaced, alphabetical, REFERENCES centered and bold on a new page). *text* marks italics.
// Usage: php build-references.php [output .docx]

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$out = $argv[1] ?? (__DIR__ . '/extracts/References.docx');

$refs = [
    'Agafonkin, V., & Leaflet contributors. (2023). *Leaflet* (Version 1.9.4) [Computer software]. Retrieved from https://leafletjs.com/',
    'Apache Friends. (n.d.). *XAMPP*. Retrieved from https://www.apachefriends.org/index.html',
    'Badu, N. (2022). *An assessment of data management in local governments: With an introduction to a "Data Management Assessment Framework" at the municipal level in Nepal* [Thesis]. Retrieved from https://cffn.academia.edu/NageshBadu',
    'Becker, D. (2019). *php-qrcode* (MIT license) [Computer software]. Retrieved from https://github.com/psyon/php-qrcode',
    'Bithay, L. L., Aranas, A. G. L., Aranas, T. L., & Armas, K. L. (2025). Developing a smart city framework for Philippine LGUs: A policy-driven approach to digital transformation. *Edelweiss Applied Science and Technology, 9*(7), 1704-1719. https://doi.org/10.55214/2576-8484.v9i7.8998',
    'Chacon, S., & Straub, B. (2014). *Pro Git* (2nd ed.). Apress. Retrieved from https://git-scm.com/book',
    'Department of the Interior and Local Government. (2025). *DILG pushes full digital shift in barangays through nationwide LGUSS-BIMS adoption*. Retrieved from https://calabarzon.dilg.gov.ph/dilg-pushes-full-digital-shift-in-barangays-through-nationwide-lguss-bims-adoption/',
    'Ferrariz, T. C. R., Gargarita, F. J. P., Debuque, M. B. G., Dofitas, J. B. A., Espia, D. A. P., & Oducado, R. M. F. (2025). Plagiarism knowledge, practice, reasons, and consequences: A cross-sectional study among Filipino nursing students. *International Journal of Evaluation and Research in Education, 14*(5), 3622-3630. https://doi.org/10.11591/ijere.v14i5.31435',
    'Gas, J. C., & Regla, A. I. (2025). Responsive e-services platform with document duplication control, social integration and recommendation features. In *2025 IEEE 15th International Conference on System Engineering and Technology (ICSET)* (pp. 399-404). IEEE. https://doi.org/10.1109/ICSET65917.2025.11283998',
    'Intellectual Property Office of the Philippines. (2023). *Memorandum Circular No. 2023-021: Implementing rules and regulations on the term of copyright protection and the public domain*. Retrieved from https://www.wipo.int/wipolex/en/legislation/details/23016',
    'Kashyap, A., Verma, B., Sahu, T. K., Sahu, T., & Sahu, P. (2023). Evolution of web development. *International Research Journal of Modernization in Engineering Technology and Science, 5*(6), 508-513. Retrieved from https://www.irjmets.com/uploadedfiles/paper/issue_6_june_2023/41542/final/fin_irjmets1686036998.pdf',
    'Khatun, F. (2022). *Effectiveness of e-service delivery at the local level: A study on Union Digital Centers (UDCs) in Bangladesh* [Doctoral dissertation, University of Dhaka]. Retrieved from http://repository.library.du.ac.bd:8080/xmlui/handle/123456789/1866',
    'Lim, J., Jin, Y., Alharthi, M., Zhang, X., Jung, J., Gupta, R., et al. (2021). SoK: On the analysis of web browser security. *arXiv*. Retrieved from https://arxiv.org/abs/2112.15561',
    'Mustafeez, A. Z. (2021). What is Visual Studio Code? *Educative Answers*. Retrieved from https://www.educative.io/answers/what-is-visual-studio-code',
    'National Privacy Commission. (2023). *NPC Circular No. 2023-06: Security of personal data in the government and the private sector*. Retrieved from https://privacy.gov.ph/wp-content/uploads/2024/03/NPC-Circular-Repeal-16-01-Signed.pdf',
    'Nurillah, S., & Alfin, A. A. (2024). Implementasi PHPMailer dengan metode SMTP untuk pengembangan sistem informasi pengumuman antar bagian berbasis website [Implementation of PHPMailer with the SMTP method for developing a website-based inter-department announcement information system]. *Neiit, 1*(1), 296-306. Retrieved from https://ojs.ft.uniska-kediri.ac.id/index.php/neiit/article/view/31',
    'OpenStreetMap contributors. (n.d.). *Copyright and license*. Retrieved from https://www.openstreetmap.org/copyright',
    'OpenStreetMap contributors. (2026). *About OpenStreetMap*. Retrieved from https://wiki.openstreetmap.org/wiki/About_OpenStreetMap',
    'OWASP Foundation. (2021a). *Application security verification standard* (Version 4.0.3). Retrieved from https://owasp.org/www-project-application-security-verification-standard/',
    'OWASP Foundation. (2021b). *OWASP Top 10:2021*. Retrieved from https://owasp.org/Top10/',
    'PayMongo. (n.d.). *PayMongo developer documentation*. Retrieved from https://developers.paymongo.com/docs',
    'The PHP Documentation Group. (2026). *Introduction*. In *PHP manual*. Retrieved from https://www.php.net/manual/en/introduction.php',
    'The PHPMailer Project. (2025). *PHPMailer* (Version 7.0.1) [Computer software]. Retrieved from https://github.com/PHPMailer/PHPMailer',
    'Ramos, T. P., Lorenzo, P. J. M., Ancheta, J. A., & Ballesteros, M. M. (2021). *Readiness of Philippine cities to smart city development* (PIDS Discussion Paper No. 2021-33). Philippine Institute for Development Studies. Retrieved from https://www.econstor.eu/handle/10419/256868',
    'Republic of the Philippines. (2012). *Republic Act No. 10173: Data Privacy Act of 2012*. Retrieved from https://www.privacy.gov.ph/data-privacy-act/',
    'Semaphore. (2026). *API documentation*. Retrieved from https://semaphore.co/docs',
    'Singgalen, Y. A. (2024). Implementation of rapid application development (RAD) for community-based ecotourism monitoring system. *Journal of Information System Research (JOSH), 5*(2), 520-530. https://doi.org/10.47065/josh.v5i2.4749',
    'Swaine, M. R., & Freiberger, P. A. (n.d.). Computer. In *Encyclopaedia Britannica*. Retrieved from https://www.britannica.com/technology/computer',
    'Tejwok, S. (2024). *Information management systems strategies to support the integration of Kenya\'s e-government services: A case study of the Kenya Revenue Authority* [Master\'s thesis, Kenya Methodist University]. Retrieved from http://repository.kemu.ac.ke/handle/123456789/1870',
    'Temoshok, D., Fenton, J. L., Choong, Y.-Y., Lefkovitz, N., Regenscheid, A., Galluzzo, R., et al. (2025). *Digital identity guidelines: Authentication and authenticator management* (NIST Special Publication 800-63B-4). National Institute of Standards and Technology. https://doi.org/10.6028/NIST.SP.800-63B-4',
    'United Nations Department of Economic and Social Affairs. (2022). *E-government survey 2022: The future of digital government*. Retrieved from https://publicadministration.un.org/egovkb/en-us/Reports/UN-E-Government-Survey-2022',
    'Villaraza & Angangco. (2025). *Copyright: Comparative guide*. Mondaq. Retrieved from https://www.mondaq.com/intellectual-property/1567154/copyright-comparative-guide',
    'Wibowo, M. C., & Putra, T. W. A. (2024). Utilizing phpMyAdmin for system design in enterprise administration. *Journal of Technology Informatics and Engineering, 3*(2), 229-246. https://doi.org/10.51903/jtie.v3i2.193',
    'Widiyatmoko, A. T., Nugroho, A., & Pasa, I. Y. (2023). Pengembangan aplikasi pemetaan desa rawan sanitasi berbasis web menggunakan OpenStreetMap [Development of a web-based mapping application for sanitation-prone villages using OpenStreetMap]. *MALCOM: Indonesian Journal of Machine Learning and Computer Science, 3*(2), 92-98. https://doi.org/10.57152/malcom.v3i2.877',
];

// the list must be alphabetical by the first author's last name (a leading "The" is ignored)
$key = static fn (string $r): string => strtolower(preg_replace('/^The\s+/', '', preg_replace('/[^A-Za-z ]/', '', (string) strstr($r, ' (', true))));
$sorted = $refs;
usort($sorted, static fn ($a, $b) => strcmp($key($a), $key($b)));
foreach ($refs as $i => $r) {
    if ($r !== $sorted[$i]) {
        fwrite(STDERR, "Not alphabetical at entry " . ($i + 1) . ": " . substr($r, 0, 50) . "\n");
        exit(1);
    }
}

function x(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function runs(string $text): string
{
    $out = '';
    foreach (explode('*', $text) as $i => $part) {
        if ($part === '') {
            continue;
        }
        $out .= '<w:r>' . ($i % 2 ? '<w:rPr><w:i/><w:iCs/></w:rPr>' : '') . '<w:t xml:space="preserve">' . x($part) . '</w:t></w:r>';
    }
    return $out;
}

$body = '<w:p><w:pPr><w:pageBreakBefore/><w:spacing w:after="240" w:line="480" w:lineRule="auto"/><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:bCs/></w:rPr><w:t>REFERENCES</w:t></w:r></w:p>';
foreach ($refs as $r) {
    $body .= '<w:p><w:pPr><w:spacing w:after="0" w:line="480" w:lineRule="auto"/><w:ind w:left="720" w:hanging="720"/><w:jc w:val="left"/></w:pPr>' . runs($r) . '</w:p>';
}

$stage = sys_get_temp_dir() . '/references-' . getmypid();
@mkdir("$stage/_rels", 0777, true);
@mkdir("$stage/word/_rels", 0777, true);
$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
file_put_contents("$stage/[Content_Types].xml", $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>');
file_put_contents("$stage/_rels/.rels", $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
file_put_contents("$stage/word/_rels/document.xml.rels", $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rSty" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rFtr" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>');
$font = '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/>';
file_put_contents("$stage/word/styles.xml", $xml . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr>' . $font . '<w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="en-US" w:eastAsia="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="480" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style><w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:pos="8640"/></w:tabs><w:spacing w:line="276" w:lineRule="auto"/></w:pPr><w:rPr><w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr></w:style></w:styles>');
file_put_contents("$stage/word/footer1.xml", $xml . '<w:ftr ' . $ns . '><w:p><w:pPr><w:pStyle w:val="Footer"/></w:pPr><w:r><w:t>STI College Balayan</w:t></w:r><w:r><w:tab/></w:r><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:ftr>');
file_put_contents("$stage/word/document.xml", $xml . '<w:document ' . $ns . '><w:body>' . $body . '<w:sectPr><w:footerReference w:type="default" r:id="rFtr"/><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="2160" w:header="720" w:footer="288" w:gutter="0"/></w:sectPr></w:body></w:document>');

foreach (['[Content_Types].xml', 'word/document.xml', 'word/styles.xml', 'word/footer1.xml'] as $f) {
    $d = new DOMDocument();
    if (!@$d->load("$stage/$f")) {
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
echo 'Wrote ' . $out . ' (' . count($refs) . " references, alphabetical)\n";
