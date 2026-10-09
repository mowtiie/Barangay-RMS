<?php
// Usage: php strip-comments.php <project-relative file>...  Writes comment-free copies under this folder.
$root = dirname(__DIR__, 3);
foreach (array_slice($argv, 1) as $rel) {
    $src = file_get_contents("$root/$rel");
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT) {
                continue;
            }
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }
    $lines = array_map('rtrim', preg_split('/\R/', $out));
    $res = [];
    foreach ($lines as $l) {
        if ($l === '' && ($res === [] || end($res) === '')) {
            continue;
        }
        $res[] = $l;
    }
    $dest = __DIR__ . "/$rel";
    @mkdir(dirname($dest), 0777, true);
    file_put_contents($dest, rtrim(implode("\n", $res)) . "\n");
    echo $rel, ': ', substr_count($src, "\n"), ' -> ', count($res), " lines\n";
}
