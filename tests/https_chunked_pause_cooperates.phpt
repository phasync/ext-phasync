--TEST--
file_get_contents() of an https:// response whose chunked body pauses mid-way waits cooperatively
(the dechunk filter above a TLS stream), and returns the whole body
--EXTENSIONS--
phasync
--SKIPIF--
<?php
if (!extension_loaded('openssl')) die('skip requires openssl');
if (!function_exists('proc_open')) die('skip requires proc_open');
?>
--FILE--
<?php
require __DIR__ . '/loop.inc';
$pk = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$crt = openssl_csr_sign(openssl_csr_new(['commonName' => 'localhost'], $pk), null, $pk, 1);
openssl_x509_export($crt, $certPem);
openssl_pkey_export($pk, $keyPem);
$pemFile = tempnam(sys_get_temp_dir(), 'phpem');
file_put_contents($pemFile, $certPem . $keyPem);

// the server, a plain PHP process: the first chunk, a pause, the rest
$server = '
$ctx = stream_context_create(["ssl" => ["local_cert" => ' . var_export($pemFile, true) . ', "verify_peer" => false]]);
$s = stream_socket_server("tls://127.0.0.1:0", $e, $es, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);
$n = stream_socket_get_name($s, false); echo "PORT:" . substr($n, strrpos($n, ":") + 1) . "\n"; flush();
$c = stream_socket_accept($s, 10);
while (($l = fgets($c)) !== false && $l !== "\r\n");
fwrite($c, "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\nConnection: close\r\n\r\n5\r\nfirst\r\n");
usleep(500000);
fwrite($c, "6\r\nsecond\r\n0\r\n\r\n");
fclose($c);
';
$p = proc_open([PHP_BINARY, '-n', '-r', $server], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
preg_match('/PORT:(\d+)/', (string) fgets($pipes[1]), $m);
$port = $m[1];

$ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
$ticks = 0;
$done = false;
$loop = new Loop;
$loop->runAll(
    function () use ($port, $ctx, &$done, &$ticks) {
        $body = file_get_contents("https://127.0.0.1:$port/", false, $ctx);
        $done = true;
        echo 'body: ', json_encode($body), ', other coroutine ran meanwhile: ', $ticks >= 3 ? 'yes' : "no ($ticks)", "\n";
    },
    function () use (&$done, &$ticks) {
        while (!$done) {
            usleep(50000);   // cooperative under the extension
            ++$ticks;
        }
    },
);
foreach ($pipes as $pp) {
    @fclose($pp);
}
proc_close($p);
@unlink($pemFile);
?>
--EXPECT--
body: "firstsecond", other coroutine ran meanwhile: yes
