--TEST--
Test suite: the session tests share {TMP} and run in parallel, so no test's --CLEAN-- glob may match another test's session files (session_scope.phpt's "sess_scope*" deleted session_lock_conflict.phpt's file mid-test)
--FILE--
<?php
$own = $globs = [];
foreach (glob(__DIR__ . "/*.phpt") as $f) {
    $src = file_get_contents($f);
    preg_match_all('~"(scope[a-z]*)"~', $src, $m);   // the session id prefixes it uses
    $own[basename($f)] = array_unique($m[1]);
    preg_match_all('~/sess_([a-z]+)\*~', $src, $m);
    $globs[basename($f)] = array_unique($m[1]);
}
$bad = 0;
foreach ($globs as $test => $prefixes) {
    foreach ($prefixes as $glob) {
        foreach ($own as $other => $ids) {
            foreach ($ids as $id) {
                if ($other !== $test && str_starts_with($id, $glob)) {
                    echo "$test: sess_$glob* also matches $other's \"$id\"\n";
                    $bad++;
                }
            }
        }
    }
}
echo array_sum(array_map('count', $globs)) > 5 ? "globs found\n" : "too few globs found\n";
echo $bad ? "$bad overlaps\n" : "no overlaps\n";
--EXPECT--
globs found
no overlaps
