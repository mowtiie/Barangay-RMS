<?php
/**
 * Turns the user acceptance answers into the numbers and tables of the paper (Tables 70 to 73 and the
 * sentences of Implementation Results). See README.md in this folder.
 * Usage: php uat-tabulate.php [ratings.csv] [tasks.csv] [--separate-bhw]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is command-line only.\n");
}

const STATEMENTS = 24;
const MIN_ANSWERED = 16;
const GROUPS = ['staff' => 'Barangay officials and staff', 'bhw' => 'Barangay Health Workers', 'resident' => 'Residents'];
const CHARACTERISTICS = [
    'Functional suitability' => [1, 3], 'Performance efficiency' => [4, 6], 'Compatibility' => [7, 9],
    'Usability' => [10, 12], 'Reliability' => [13, 15], 'Security' => [16, 18],
    'Maintainability' => [19, 21], 'Portability' => [22, 24],
];
const TASKS = [
    'S1' => 'Log in with the password and the one-time code', 'S2' => 'Add, search, edit and archive a resident',
    'S3' => 'Add a household and see its members', 'S4' => 'Record a blotter and search for it',
    'S5' => 'Issue and print a walk-in Barangay Clearance', 'S6' => 'Scan the QR code of an issued document',
    'S7' => 'Approve or reject a resident registration', 'S8' => 'Review and verify a survey submission',
    'S9' => 'Generate the Population Report and export it', 'S10' => 'Post an announcement',
    'S11' => 'Reschedule or cancel a paid court reservation', 'S12' => 'Make a backup and download it',
    'S13' => 'Assign a Health Worker to a sitio', 'S14' => 'Do a house visit in Field Work and mark the household counted',
    'S15' => 'Approve the changes from a house visit', 'S16' => 'Fill in and submit the quarterly CBMR',
    'R1' => 'Register an account with the email code, ID photo and location', 'R2' => 'Log in with the password and the one-time code',
    'R3' => 'Request a document and pay', 'R4' => 'Print a numbered copy of the document',
    'R5' => 'Reserve the court and pay', 'R6' => 'Take the survey', 'R7' => 'Read the announcements', 'R8' => 'Ask the chatbot a question',
];

function read_csv(string $path): array
{
    if (!is_readable($path)) {
        $template = preg_replace('/\.csv$/', '.template.csv', $path);
        fwrite(STDERR, "Cannot read $path\n");
        if (is_readable($template)) {
            fwrite(STDERR, 'That file is made by you, not by the tool. Copy ' . basename($template) . ' to ' . basename($path) . ", type the answers into it, then run this again.\n");
        }
        exit(1);
    }
    $fh = fopen($path, 'r');
    $header = fgetcsv($fh, 0, ',', '"', '');
    $header = array_map(static fn ($h) => strtolower(trim((string) $h)), (array) $header);
    $rows = [];
    $line = 1;
    while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++;
        if ($r === [null] || implode('', $r) === '') {
            continue;
        }
        $row = ['_line' => $line];
        foreach ($header as $i => $h) {
            $row[$h] = trim((string) ($r[$i] ?? ''));
        }
        $rows[] = $row;
    }
    fclose($fh);
    return $rows;
}

function interpret(float $mean): string
{
    return match (true) {
        $mean >= 4.21 => 'Excellent (strongly agree)',
        $mean >= 3.41 => 'Very good (agree)',
        $mean >= 2.61 => 'Fair (neutral)',
        $mean >= 1.81 => 'Poor (disagree)',
        default => 'Very poor (strongly disagree)',
    };
}

function mean(array $v): ?float
{
    return $v ? array_sum($v) / count($v) : null;
}

function fmt(?float $m): string
{
    return $m === null ? '-' : number_format($m, 2);
}

$args = array_values(array_filter(array_slice($argv, 1), static fn ($a) => !str_starts_with($a, '--')));
$separate = in_array('--separate-bhw', $argv, true);
$ratings_file = $args[0] ?? __DIR__ . '/ratings.csv';
$tasks_file = $args[1] ?? __DIR__ . '/tasks.csv';

$ratings = read_csv($ratings_file);
$tasks = is_readable($tasks_file) ? read_csv($tasks_file) : [];
$problems = [];

$people = [];
foreach ($ratings as $r) {
    $id = $r['respondent'] ?? '';
    $group = strtolower($r['group'] ?? '');
    if ($id === '' || !isset(GROUPS[$group])) {
        $problems[] = "ratings line {$r['_line']}: respondent is empty or group is not staff, bhw or resident.";
        continue;
    }
    if (isset($people[$id])) {
        $problems[] = "ratings line {$r['_line']}: respondent $id appears twice (the second row is ignored).";
        continue;
    }
    $answers = [];
    for ($q = 1; $q <= STATEMENTS; $q++) {
        $v = $r["q$q"] ?? '';
        if ($v === '') {
            continue; // the person could not judge this statement (for example a resident and "the backup"); it is skipped
        }
        if (!ctype_digit($v) || (int) $v < 1 || (int) $v > 5) {
            $problems[] = "ratings line {$r['_line']}: q$q must be a whole number from 1 to 5 or left blank (found \"$v\"); respondent $id is left out.";
            continue 2;
        }
        $answers[$q] = (int) $v;
    }
    if (count($answers) < MIN_ANSWERED) {
        $problems[] = "ratings line {$r['_line']}: respondent $id answered only " . count($answers) . ' of ' . STATEMENTS . ' statements (at least ' . MIN_ANSWERED . " are needed); the row is left out.";
        continue;
    }
    $people[$id] = ['group' => $group, 'a' => $answers];
}

$by_group = array_fill_keys(array_keys(GROUPS), 0);
foreach ($people as $p) {
    $by_group[$p['group']]++;
}
$n = count($people);
if ($n === 0) {
    fwrite(STDERR, "No usable respondents in $ratings_file.\n" . implode("\n", $problems) . "\n");
    exit(1);
}

$collect = static function (array $groups, int $from, int $to) use ($people): array {
    $v = [];
    foreach ($people as $p) {
        if (in_array($p['group'], $groups, true)) {
            for ($q = $from; $q <= $to; $q++) {
                if (isset($p['a'][$q])) {
                    $v[] = $p['a'][$q];
                }
            }
        }
    }
    return $v;
};

$task_rows = [];
foreach ($tasks as $t) {
    $id = $t['respondent'] ?? '';
    $task = strtoupper($t['task'] ?? '');
    $res = strtolower($t['result'] ?? '');
    if (!isset(TASKS[$task]) || !in_array($res, ['pass', 'fail', 'help'], true) || !isset($people[$id])) {
        $problems[] = "tasks line {$t['_line']}: respondent \"$id\" must be in the ratings file, the task S1 to S16 or R1 to R8, and the result pass, fail or help.";
        continue;
    }
    $task_rows[$task][$id] = $res;
}

$out = [];
$out[] = '# User acceptance results';
$out[] = '';
$out[] = 'Calculated from `' . basename($ratings_file) . '`. ' . count($people) . ' respondents used.';
if ($problems) {
    $out[] = '';
    $out[] = '**Check these rows first:**';
    foreach ($problems as $p) {
        $out[] = '- ' . $p;
    }
}

$out[] = '';
$out[] = '## Table 70: Participants of the User Acceptance Test';
$out[] = '';
$out[] = '| Group | Number | Percent |';
$out[] = '|---|---|---|';
foreach (GROUPS as $k => $label) {
    $out[] = '| ' . $label . ' | ' . $by_group[$k] . ' | ' . number_format($by_group[$k] * 100 / $n, 1) . '% |';
}
$out[] = '| Total | ' . $n . ' | 100% |';

$out[] = '';
$out[] = '## Table 72: User Acceptance Results by Quality Characteristic';
$out[] = '';
$cols = $separate ? ['staff' => 'Officials and staff (mean)', 'bhw' => 'Health Workers (mean)', 'resident' => 'Residents (mean)'] : ['staff+bhw' => 'Officials and staff (mean)', 'resident' => 'Residents (mean)'];
$out[] = '| ISO/IEC 25010 characteristic | Statements | ' . implode(' | ', $cols) . ' | Overall mean | Interpretation |';
$out[] = '|---|---|' . str_repeat('---|', count($cols)) . '---|---|';
$char_means = [];
$rows = CHARACTERISTICS + ['Overall' => [1, STATEMENTS]];
foreach ($rows as $name => [$from, $to]) {
    $cells = [];
    foreach (array_keys($cols) as $ck) {
        $cells[] = fmt(mean($collect(explode('+', $ck), $from, $to)));
    }
    $all = mean($collect(array_keys(GROUPS), $from, $to));
    if ($name !== 'Overall') {
        $char_means[$name] = $all;
    }
    $out[] = '| ' . $name . ' | ' . $from . ' to ' . $to . ' | ' . implode(' | ', $cells) . ' | ' . fmt($all) . ' | ' . interpret((float) $all) . ' |';
}
$out[] = '';
if (!$separate) {
    $out[] = 'The Barangay Health Workers are counted with the officials and staff, because Table 72 has two groups. Run with `--separate-bhw` to show them in their own column.';
}

$out[] = '';
$out[] = '## Table 73: Result of the User Task Checklist';
$out[] = '';
$out[] = '| No. | Task | Tested by | Pass | Fail |';
$out[] = '|---|---|---|---|---|';
$all_pass = 0;
$attempted = 0;
foreach (TASKS as $no => $label) {
    $res = $task_rows[$no] ?? [];
    $pass = count(array_filter($res, static fn ($r) => $r === 'pass'));
    $fail = count($res) - $pass;
    $out[] = '| ' . $no . ' | ' . $label . ' | ' . count($res) . ' | ' . $pass . ' | ' . $fail . ' |';
    if ($res) {
        $attempted++;
        $all_pass += $fail === 0 ? 1 : 0;
    }
}
$out[] = '';
$out[] = 'Fail counts a task that failed and a task that needed help. Tasks attempted: ' . $attempted . ' of ' . count(TASKS) . '.';

arsort($char_means);
$names = array_keys($char_means);
$high = $names[0];
$low = $names[count($names) - 1];
$overall = mean($collect(array_keys(GROUPS), 1, STATEMENTS));

$out[] = '';
$out[] = '## Values for the brackets in Implementation Results';
$out[] = '';
$out[] = '- [n] participants: **' . $n . '** ([a] **' . $by_group['staff'] . '** barangay officials and staff, [b] **' . $by_group['bhw'] . '** Barangay Health Workers, [c] **' . $by_group['resident'] . '** residents).';
$out[] = '- Overall mean: **' . fmt($overall) . '**, interpreted as "**' . interpret((float) $overall) . '**".';
$out[] = '- Highest rated characteristic: **' . $high . '** (' . fmt($char_means[$high]) . '). Lowest: **' . $low . '** (' . fmt($char_means[$low]) . ').';
$lowest_rated = array_filter($char_means, static fn ($m) => $m < 3.41);
$out[] = '- Characteristics below "Very good" (3.41): ' . ($lowest_rated ? '**' . implode(', ', array_keys($lowest_rated)) . '** (mention them in the recommendations).' : 'none.');
$out[] = '- Checklist tasks completed without help by every tester: **' . $all_pass . ' of ' . count(TASKS) . '** (' . $attempted . ' attempted).';

echo implode("\n", $out) . "\n";
