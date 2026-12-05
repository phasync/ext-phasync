--TEST--
A read on a socket stream with a read filter (stream_filter_append(), the dechunk filter of
an http:// response) waits cooperatively, as one without does (phasync/swerve#118)
--EXTENSIONS--
phasync
--FILE--
<?php
require __DIR__ . '/loop.inc';

foreach (['string.rot13', 'dechunk'] as $filter) {
    [$a, $b] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    stream_filter_append($b, $filter, STREAM_FILTER_READ);
    $log  = [];
    $loop = new Loop;
    $loop->runAll(
        function () use ($b, &$log) {
            $log[] = 'read ' . json_encode(fread($b, 100));   // nothing written yet: parks
        },
        function () use ($a, &$log) {
            $log[] = 'writer runs';                           // only if the read parked
            fwrite($a, "4\r\nabcd\r\n0\r\n\r\n");
            fclose($a);                                       // a filtered read fills up to EOF
        },
    );
    echo "$filter: ", implode(', ', $log), "\n";
    fclose($b);
}
?>
--EXPECT--
string.rot13: writer runs, read "4\r\nnopq\r\n0\r\n\r\n"
dechunk: writer runs, read "abcd"
