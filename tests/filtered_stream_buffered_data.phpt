--TEST--
A filtered socket stream, as without the extension: a read fills until the filters gave a chunk (8192
bytes), EOF or the stream's timeout; data a user filter holds back comes once the rest arrives; a line
already in the read buffer comes without waiting on the quiet socket; the timeout ends a wait
--EXTENSIONS--
phasync
--FILE--
<?php
require __DIR__ . '/loop.inc';

/** Holds what it is given until it has a whole line. */
final class LineFilter extends php_user_filter
{
    private string $held = '';

    public function filter($in, $out, &$consumed, bool $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $this->held .= $bucket->data;
            $consumed += $bucket->datalen;
        }
        $end = strrpos($this->held, "\n");
        if ($end === false && !$closing) {
            return PSFS_FEED_ME;
        }
        $pass = $closing ? $this->held : substr($this->held, 0, $end + 1);
        $this->held = $closing ? '' : substr($this->held, $end + 1);
        stream_bucket_append($out, stream_bucket_new($this->stream, $pass));

        return PSFS_PASS_ON;
    }
}
stream_filter_register('test.lines', LineFilter::class);

$lines = '';
for ($i = 0; strlen($lines) < 9000; ++$i) {
    $lines .= sprintf("line %04d\n", $i);
}
[$a, $b] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
stream_filter_append($b, 'test.lines', STREAM_FILTER_READ);
$log = [];
$loop = new Loop;
$loop->runAll(
    function () use ($b, &$log) {
        $log[] = 'read ' . json_encode(fgets($b));   // "ab" is held by the filter until "c\n" comes
        $log[] = 'read ' . json_encode(fgets($b));   // in the read buffer (the fill took 8192 bytes)
        $log[] = 'two lines read';
        stream_set_timeout($b, 0, 300000);
        $start = microtime(true);
        while (!feof($b) && fgets($b) !== false);    // to the end of what came: then the timeout
        // each fill waits up to the timeout for the rest of a chunk: two fills here, well before the writer closes
        $log[] = 'timed out: ' . json_encode(stream_get_meta_data($b)['timed_out']) . ', within a second: ' . json_encode(microtime(true) - $start < 0.95);
    },
    function () use ($a, $lines, &$log) {
        fwrite($a, 'ab');
        usleep(100000);
        fwrite($a, "c\n" . $lines);
        $log[] = 'wrote the rest, then stays quiet';
        usleep(1000000);
        $log[] = 'closes';
        fclose($a);
    },
);
echo implode("\n", $log), "\n";
?>
--EXPECT--
wrote the rest, then stays quiet
read "abc\n"
read "line 0000\n"
two lines read
timed out: true, within a second: true
closes
