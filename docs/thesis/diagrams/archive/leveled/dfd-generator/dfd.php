<?php
// Builds the leveled Gane and Sarson DFDs (Fig35 to Fig49a) from dfd_model.php and checks the notation rules.
// Usage: php dfd.php check | build   (build writes the .drawio files next to this folder).
require __DIR__ . '/dfd_model.php';
$mode = $argv[1] ?? 'check';
$outdir = dirname(__DIR__) . '/';
function x($t) { return htmlspecialchars($t, ENT_QUOTES | ENT_XML1); }
function kind($k) { global $ENT, $STO; $k = explode('@', (string) $k)[0]; if (isset($ENT[$k])) return 'E'; if (isset($STO[$k])) return 'S'; return 'P'; }

// ---------- derive Level 1 and Level 0
function boundary($d) { // flows between a process and an entity or store
    $out = [];
    foreach ($d['flows'] as $f) {
        $a = kind($f[0]); $b = kind($f[1]);
        if ($a === 'P' && $b !== 'P') $out[] = ['p' => $f[0], 'other' => explode('@', (string) $f[1])[0], 'dir' => 'o', 'label' => $f[2]];
        elseif ($b === 'P' && $a !== 'P') $out[] = ['p' => $f[1], 'other' => explode('@', (string) $f[0])[0], 'dir' => 'i', 'label' => $f[2]];
    }
    return $out;
}
$groups = []; // [process][other.dir] => labels
foreach ($CHILD as $k => $id) {
    foreach (boundary($DG[$id]) as $b) $groups[$k][$b['other'] . '|' . $b['dir']][$b['label']] = 1;
}
function autolabel($labels) {
    $l = array_keys($labels);
    if (count($l) === 1) return $l[0];
    if (count($l) === 2) return $l[0] . ' and ' . $l[1];
    return null;
}
$L1F = [];
foreach ($groups as $k => $g) foreach ($g as $key => $labels) {
    [$other, $dir] = explode('|', $key);
    $lbl = $L1LBL["$k|$other|$dir"] ?? autolabel($labels);
    if ($lbl === null) { $lbl = '?' . implode(' / ', array_keys($labels)); }
    $L1F[] = $dir === 'i' ? [$other, $k, $lbl] : [$k, $other, $lbl];
}
// stores used by a single Level 1 process are internal to it and not drawn at Level 1
$useCount = [];
foreach ($L1F as $f) { $st = kind($f[0]) === 'S' ? $f[0] : (kind($f[1]) === 'S' ? $f[1] : null); if ($st !== null) $useCount[$st][kind($f[0]) === 'P' ? $f[0] : $f[1]] = 1; }
$internal = []; foreach ($useCount as $st => $ps) if (count($ps) < 2) $internal[$st] = 1;
$L1F = array_values(array_filter($L1F, function ($f) use ($internal) { return !(isset($internal[$f[0]]) || isset($internal[$f[1]])); }));
// Level 0 is derived from the base entities of Level 1
$L1base = $L1F;
// Level 1 is drawn on three sheets (36A to 36C) so each stays readable; a store shown on more than one sheet gets a double bar
$SHEETS = [
 '36A' => ['file' => 'Fig36A-DFD-Level1-Residents-Households-Census', 'part' => 'Residents, Households and Census', 'procs' => ['2', '3', '7'],
  'pos' => ['RES' => [0.2, 0], 'SEC' => [1.5, 0], 'BHW' => [2.6, 0], 'CHA' => [3.9, 0], '2' => [0.2, 2], '3' => [1.5, 2], '7' => [3.3, 2],
            'D3' => [0.0, 4], 'D4' => [0.8, 4], 'D14' => [1.6, 4], 'D1' => [2.4, 4], 'D11' => [3.2, 4], 'D12' => [4.0, 4]]],
 '36B' => ['file' => 'Fig36B-DFD-Level1-Services-and-Case-Records', 'part' => 'Services and Case Records', 'procs' => ['4', '5', '6', '8'],
  'pos' => ['CHA' => [0.0, 0], 'VER' => [1.2, 0], 'SEC' => [2.5, 0], 'RES' => [3.8, 0], '4' => [0.0, 2], '5' => [1.2, 2], '6' => [2.5, 2], '8' => [3.8, 2],
            'D6' => [0.0, 4], 'D8' => [0.8, 4], 'D9' => [1.6, 4], 'D10' => [2.4, 4], 'D14' => [3.2, 4], 'D3' => [4.0, 4]]],
 '36C' => ['file' => 'Fig36C-DFD-Level1-Administration-and-Oversight', 'part' => 'Administration and Oversight', 'procs' => ['1', '9', '10'],
  'pos' => ['ADM' => [0, 0.5], 'CHA' => [0, 1.6], 'BHW' => [0, 2.7], 'SEC' => [0, 3.8], '1' => [1.6, 0.8], '9' => [1.6, 2.4], '10' => [1.6, 4.0]]],
];
foreach (['D1', 'D2', 'D12', 'D4', 'D6', 'D3', 'D11', 'D10', 'D8', 'D14'] as $i => $s) $SHEETS['36C']['pos'][$s] = [$i % 2 === 0 ? 3.0 : 4.0, 0.3 + 0.5 * $i];
$sheetFlows = []; $storeSheets = [];
foreach ($SHEETS as $id => $sh) {
    $sheetFlows[$id] = array_values(array_filter($L1F, fn($f) => in_array((string) $f[0], $sh['procs'], true) || in_array((string) $f[1], $sh['procs'], true)));
    foreach ($sheetFlows[$id] as $f) foreach ([$f[0], $f[1]] as $n) if (kind($n) === 'S') $storeSheets[$n][$id] = 1;
}
foreach ($SHEETS as $id => $sh) {
    $used = []; foreach ($sheetFlows[$id] as $f) { $used[$f[0]] = 1; $used[$f[1]] = 1; }
    $DG[$id] = ['file' => $sh['file'], 'level' => 1, 'parent' => '0', 'fig' => '36' . substr($id, 2), 'sw' => 210,
     'title' => 'Level 1 Data Flow Diagram of the Web Based Census Record Management System and E-Services Portal, Part ' . substr($id, 2) . ': ' . $sh['part'],
     'procs' => array_intersect_key($L1P, array_flip($sh['procs'])), 'flows' => $sheetFlows[$id], 'merge_bi' => true,
     'pos' => array_filter($sh['pos'], fn($k) => isset($used[$k]), ARRAY_FILTER_USE_KEY),
     'repeat' => array_filter($storeSheets, fn($s) => count($s) > 1)];
}
$G0 = []; $ge = [];
foreach ($L1base as $f) {
    if (kind($f[0]) === 'E') $ge[$f[0] . '|i'][$f[2]] = 1;
    if (kind($f[1]) === 'E') $ge[$f[1] . '|o'][$f[2]] = 1;
}
foreach ($ge as $key => $labels) {
    [$e, $dir] = explode('|', $key);
    $lbl = $L0LBL[$key] ?? autolabel($labels) ?? ('?' . implode(' / ', array_keys($labels)));
    $G0[] = $dir === 'i' ? [$e, '0', $lbl] : ['0', $e, $lbl];
}
$DG['35'] = ['file' => 'Fig35-DFD-Context', 'level' => 0, 'parent' => null, 'fig' => '35', 'title' => 'Context Diagram of the Web Based Census Record Management System and E-Services Portal',
 'procs' => ['0' => 'Web Based Census Record Management System and E-Services Portal'], 'flows' => $G0,
 'pos' => ['RES' => [0, 0.2], 'SEC' => [0, 2.2], 'BHW' => [0, 4.2], '0' => [2.2, 2.2], 'CHA' => [4.4, 0.2], 'ADM' => [4.4, 2.2], 'VER' => [4.4, 4.2]]];

// ---------- validate
$errors = [];
function err($m) { global $errors; $errors[] = $m; }
foreach ($DG as $fig => $d) {
    $seen = []; $in = []; $out = []; $touch = [];
    foreach ($d['flows'] as $f) {
        [$a, $b, $l] = $f; $ka = kind($a); $kb = kind($b);
        if ($l === '' || $l[0] === '?') err("$fig: flow $a>$b needs a label ($l)");
        if ($ka !== 'P' && $kb !== 'P') err("$fig: $a>$b joins two non-processes");
        if (isset($seen["$a>$b>$l"])) err("$fig: duplicate flow $a>$b '$l'"); $seen["$a>$b>$l"] = 1;
        $out[$a] = 1; $in[$b] = 1; $touch[$a] = 1; $touch[$b] = 1;
        foreach ([$a, $b] as $n) if (!isset($d['pos'][$n]) && $n !== '0') err("$fig: node $n has no position");
    }
    foreach ($d['procs'] as $pid => $pn) {
        if (empty($in[$pid])) err("$fig: process $pid has no input");
        if (empty($out[$pid])) err("$fig: process $pid has no output");
        if ($d['level'] >= 2 && strpos($pid, $d['parent'] . '.') !== 0) err("$fig: process $pid not numbered under {$d['parent']}");
    }
    foreach ($d['pos'] as $n => $_) if (empty($touch[$n])) err("$fig: node $n has no flows");
    if (count($d['procs']) > 10) err("$fig: more than 10 processes");
}
// balance: each exploded process vs its child diagram
function sig($d, $pid) { $s = []; foreach (boundary($d) as $b) if ($b['p'] === $pid) $s[$b['other'] . '|' . $b['dir']] = 1; ksort($s); return array_keys($s); }
foreach ($EXPLODE as $pid => $cid) {
    $parentDiagram = null; foreach ($DG as $d) if (isset($d['procs'][$pid])) { $parentDiagram = $d; break; }
    foreach ($parentDiagram['flows'] as $f) if (($f[0] === $pid && kind($f[1]) === 'P') || ($f[1] === $pid && kind($f[0]) === 'P')) err("$pid is exploded but has a flow to a sibling process");
    $ps = sig($parentDiagram, $pid);
    $cs = []; foreach (boundary($DG[$cid]) as $b) $cs[$b['other'] . '|' . $b['dir']] = 1; ksort($cs); $cs = array_keys($cs);
    if ($ps !== $cs) err("balance $pid vs figure $cid: parent-only [" . implode(',', array_diff($ps, $cs)) . "] child-only [" . implode(',', array_diff($cs, $ps)) . "]");
}
// Level 1 process boundaries vs Level 2 are derived, so check each child diagram does not mix processes of other parents and Level 0 vs Level 1 entities
$e1 = []; foreach (array_keys($SHEETS) as $sid) foreach ($DG[$sid]['flows'] as $f) foreach ($f as $i => $n) if ($i < 2 && kind($n) === 'E') $e1[explode('@', (string) $n)[0]] = 1;
$e0 = []; foreach ($DG['35']['flows'] as $f) foreach ($f as $i => $n) if ($i < 2 && kind($n) === 'E') $e0[$n] = 1;
ksort($e1); ksort($e0); if (array_keys($e1) != array_keys($e0)) err('entities differ between Level 0 and Level 1');

if ($mode === 'check') {
    foreach ($groups as $k => $g) foreach ($g as $key => $labels) if (count($labels) > 2 && !isset($L1LBL["$k|" . str_replace('|', '|', $key)])) echo "L1 $k|$key: " . implode(' / ', array_keys($labels)) . "\n";
    foreach ($ge as $key => $labels) if (count($labels) > 2 && !isset($L0LBL[$key])) echo "L0 $key: " . implode(' / ', array_keys($labels)) . "\n";
    echo count($errors) ? "ERRORS:\n" . implode("\n", $errors) . "\n" : "valid\n";
    exit;
}
if ($errors) { echo "ERRORS:\n" . implode("\n", $errors) . "\n"; exit(1); }

// ---------- layout and drawio
$SZ = ['E' => [170, 56], 'P' => [220, 92], 'S' => [250, 44]];
function build($d) {
    global $ENT, $STO, $SZ;
    if (!empty($d['merge_bi'])) { // one double-headed arrow for a store that a process both reads and writes
        $merged = []; $skip = [];
        foreach ($d['flows'] as $i => $f) {
            if (isset($skip[$i])) continue;
            $ka = kind($f[0]); $kb = kind($f[1]);
            if ($ka !== 'E' && $kb !== 'E' && ($ka === 'S' || $kb === 'S')) {
                foreach ($d['flows'] as $j => $g) if ($j > $i && !isset($skip[$j]) && $g[0] === $f[1] && $g[1] === $f[0]) {
                    $w = $kb === 'S' ? $f : $g; // the flow that writes to the store gives the label
                    $merged[] = [(string) $f[0], (string) $f[1], $w[2], true]; $skip[$j] = 1; continue 2;
                }
            }
            $merged[] = $f;
        }
        $d['flows'] = $merged;
    }
    $nodes = [];
    foreach ($d["pos"] as $k => [$c, $r]) { $k = (string) $k;
        $kd = kind($k); $sz = $SZ[$kd]; if ($kd === 'S' && isset($d['sw'])) $sz[0] = $d['sw']; if ($k === '0') $sz = [340, 130];
        $nodes[$k] = ['k' => $k, 'kind' => $kd, 'w' => $sz[0], 'h' => $sz[1], 'cx' => 90 + $c * 300, 'cy' => 90 + $r * 170];
    }
    // normalise
    $minx = PHP_INT_MAX; $miny = PHP_INT_MAX;
    foreach ($nodes as $n) { $minx = min($minx, $n['cx'] - $n['w'] / 2); $miny = min($miny, $n['cy'] - $n['h'] / 2); }
    foreach ($nodes as &$n) { $n['x'] = (int) ($n['cx'] - $n['w'] / 2 - $minx + 50); $n['y'] = (int) ($n['cy'] - $n['h'] / 2 - $miny + 50); $n['cx'] = $n['x'] + $n['w'] / 2; $n['cy'] = $n['y'] + $n['h'] / 2; } unset($n);
    // sides
    $sideUse = []; $fl = [];
    foreach ($d['flows'] as $i => $f) {
        $A = $nodes[$f[0]]; $B = $nodes[$f[1]]; $dx = $B['cx'] - $A['cx']; $dy = $B['cy'] - $A['cy'];
        if (abs($dx) * 0.55 >= abs($dy)) { $sa = $dx >= 0 ? 'R' : 'L'; $sb = $dx >= 0 ? 'L' : 'R'; } else { $sa = $dy >= 0 ? 'B' : 'T'; $sb = $dy >= 0 ? 'T' : 'B'; }
        $fl[$i] = ['f' => $f, 'sa' => $sa, 'sb' => $sb];
        $sideUse[$f[0] . $sa][] = [$i, 'a', ($sa === 'L' || $sa === 'R') ? $B['cy'] : $B['cx']];
        $sideUse[$f[1] . $sb][] = [$i, 'b', ($sb === 'L' || $sb === 'R') ? $A['cy'] : $A['cx']];
    }
    foreach ($sideUse as $key => $list) {
        usort($list, fn($p, $q) => $p[2] <=> $q[2]); $n = count($list);
        foreach ($list as $j => [$i, $end, $_]) $fl[$i]['fr' . $end] = ($j + 1) / ($n + 1);
    }
    $cells = []; $id = 2; $ids = [];
    foreach ($nodes as $k => $n) {
        $ids[$k] = 'n' . $id++;
        if ($n['kind'] === 'E') $cells[] = '<mxCell id="' . $ids[$k] . '" value="' . x($GLOBALS['ENT'][explode('@', $k)[0]]) . '" style="rounded=0;whiteSpace=wrap;html=1;shadow=1;strokeWidth=1.5;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1"><mxGeometry x="' . $n['x'] . '" y="' . $n['y'] . '" width="' . $n['w'] . '" height="' . $n['h'] . '" as="geometry"/></mxCell>';
        elseif ($n['kind'] === 'P') $cells[] = '<mxCell id="' . $ids[$k] . '" value="' . x('<b>' . $k . '</b><hr size="1">' . ($d['procs'][$k] ?? $k)) . '" style="rounded=1;whiteSpace=wrap;html=1;arcSize=22;strokeWidth=1.5;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1"><mxGeometry x="' . $n['x'] . '" y="' . $n['y'] . '" width="' . $n['w'] . '" height="' . $n['h'] . '" as="geometry"/></mxCell>';
        else {
            $cells[] = '<mxCell id="' . $ids[$k] . '" value="' . x($GLOBALS['STO'][explode('@', $k)[0]]) . '" style="shape=partialRectangle;whiteSpace=wrap;html=1;left=1;right=0;top=1;bottom=1;align=left;spacingLeft=' . (empty($d['repeat'][explode('@', $k)[0]]) ? 52 : 60) . ';strokeWidth=1.5;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1"><mxGeometry x="' . $n['x'] . '" y="' . $n['y'] . '" width="' . $n['w'] . '" height="' . $n['h'] . '" as="geometry"/></mxCell>';
            $cells[] = '<mxCell id="' . $ids[$k] . 'i" value="' . x(explode('@', $k)[0]) . '" style="text;html=1;align=center;verticalAlign=middle;fontStyle=1;fontFamily=Times New Roman;fontSize=12;" vertex="1" parent="1"><mxGeometry x="' . $n['x'] . '" y="' . $n['y'] . '" width="44" height="' . $n['h'] . '" as="geometry"/></mxCell>';
            if (!empty($d['repeat'][explode('@', $k)[0]])) $cells[] = '<mxCell id="' . $ids[$k] . 'r" value="" style="endArrow=none;html=1;strokeColor=#000000;strokeWidth=1.5;" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="' . ($n['x'] + 50) . '" y="' . $n['y'] . '" as="sourcePoint"/><mxPoint x="' . ($n['x'] + 50) . '" y="' . ($n['y'] + $n['h']) . '" as="targetPoint"/></mxGeometry></mxCell>';
            $cells[] = '<mxCell id="' . $ids[$k] . 'l" value="" style="endArrow=none;html=1;strokeColor=#000000;strokeWidth=1.5;" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="' . ($n['x'] + 44) . '" y="' . $n['y'] . '" as="sourcePoint"/><mxPoint x="' . ($n['x'] + 44) . '" y="' . ($n['y'] + $n['h']) . '" as="targetPoint"/></mxGeometry></mxCell>';
        }
    }
    $pre = [];
    foreach ($fl as $i => $e) {
        $xy = function ($side, $fr) { return in_array($side, ['L', 'R'], true) ? ['x' => $side === 'R' ? 1 : 0, 'y' => $fr] : ['x' => $fr, 'y' => $side === 'B' ? 1 : 0]; };
        $a = $xy($e['sa'], $e['fra']); $b = $xy($e['sb'], $e['frb']);
        $cells[] = '<mxCell id="f' . $i . '" value="' . x($e['f'][2]) . '" style="html=1;fontFamily=Times New Roman;fontSize=11;labelBackgroundColor=#ffffff;edgeStyle=orthogonalEdgeStyle;rounded=0;endArrow=classic;endFill=1;' . (!empty($e['f'][3]) ? 'startArrow=classic;startFill=1;' : '') . 'strokeColor=#000000;exitX=' . round($a['x'], 3) . ';exitY=' . round($a['y'], 3) . ';exitDx=0;exitDy=0;entryX=' . round($b['x'], 3) . ';entryY=' . round($b['y'], 3) . ';entryDx=0;entryDy=0;" edge="1" parent="1" source="' . $ids[$e['f'][0]] . '" target="' . $ids[$e['f'][1]] . '"><mxGeometry relative="1" as="geometry"/></mxCell>';
        $pre[] = ['a' => (string) $e['f'][0], 'b' => (string) $e['f'][1], 'l' => $e['f'][2], 'sa' => $e['sa'], 'sb' => $e['sb'], 'fa' => $e['fra'], 'fb' => $e['frb'], 'bi' => !empty($e['f'][3])];
    }
    $W = 0; $H = 0; foreach ($nodes as $n) { $W = max($W, $n['x'] + $n['w']); $H = max($H, $n['y'] + $n['h']); }
    $xml = '<mxfile host="app.diagrams.net"><diagram id="d1" name="' . x('Figure ' . $d['fig'] . ': ' . $d['title']) . '"><mxGraphModel dx="' . ($W + 80) . '" dy="' . ($H + 80) . '" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="' . ($W + 80) . '" pageHeight="' . ($H + 80) . '" math="0" shadow="0"><root><mxCell id="0"/><mxCell id="1" parent="0"/>' . implode('', $cells) . '</root></mxGraphModel></diagram></mxfile>';
    return [$xml, ['w' => $W + 80, 'h' => $H + 80, 'nodes' => array_values(array_map(fn($n) => $n + ['label' => $n['kind'] === 'E' ? $GLOBALS['ENT'][explode('@', $n['k'])[0]] : ($n['kind'] === 'S' ? explode('@', $n['k'])[0] . '  ' . $GLOBALS['STO'][explode('@', $n['k'])[0]] : $n['k'] . '  ' . ($d['procs'][$n['k']] ?? ''))], $nodes)), 'flows' => $pre]];
}
// Level 2 diagrams in $SPLIT are drawn on several sheets; a store on more than one sheet of a figure gets a double bar
$OUT = $DG;
foreach ($SPLIT as $fig => $parts) {
    $full = $DG[$fig]; unset($OUT[$fig]); $covered = []; $stSheets = []; $sh = [];
    foreach ($parts as $sx => $p) {
        $fl = array_values(array_filter($full['flows'], fn($f) => in_array((string) $f[0], $p['procs'], true) || in_array((string) $f[1], $p['procs'], true)));
        foreach ($fl as $f) {
            $covered[implode('>', $f)] = 1;
            foreach ([$f[0], $f[1]] as $n) {
                if (!isset($p['pos'][$n])) $errors[] = "$fig$sx: node $n has no position";
                if (kind($n) === 'S') $stSheets[explode('@', (string) $n)[0]][$sx] = 1;
            }
        }
        $sh[$sx] = $p + ['flows' => $fl];
    }
    foreach ($full['flows'] as $f) if (empty($covered[implode('>', $f)])) $errors[] = "$fig: flow " . implode('>', $f) . ' is on no sheet';
    foreach ($full['procs'] as $pid => $_) {
        $n = 0; foreach ($parts as $p) $n += in_array((string) $pid, $p['procs'], true);
        if ($n !== 1) $errors[] = "$fig: process $pid is on $n sheets";
    }
    foreach ($sh as $sx => $p) {
        $used = []; foreach ($p['flows'] as $f) { $used[$f[0]] = 1; $used[$f[1]] = 1; }
        $OUT[$fig . $sx] = ['file' => $p['file'], 'level' => 2, 'parent' => $full['parent'], 'fig' => $fig . $sx, 'title' => $full['title'] . ', Part ' . $sx . ': ' . $p['part'],
         'procs' => array_intersect_key($full['procs'], array_flip($p['procs'])), 'flows' => $p['flows'],
         'pos' => array_filter($p['pos'], fn($k) => isset($used[$k]), ARRAY_FILTER_USE_KEY),
         'repeat' => array_filter($stSheets, fn($s) => count($s) > 1)];
    }
    $OUT[$fig . '_old'] = ['old' => $full['file']];
}
if ($errors) { echo "ERRORS:\n" . implode("\n", $errors) . "\n"; exit(1); }
$prev = [];
foreach ($OUT as $fig => $d) {
    if (isset($d['old'])) { @unlink($outdir . $d['old'] . '.drawio'); continue; }
    [$xml, $p] = build($d);
    file_put_contents($outdir . $d['file'] . '.drawio', $xml);
    $prev[$d['file']] = $p;
}

echo "built " . (count($OUT) - count($SPLIT)) . " diagrams\n";
