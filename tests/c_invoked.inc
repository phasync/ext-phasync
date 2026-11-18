<?php
// Two requests interleaved on tests/loop.inc's loop: A runs $op, which sleeps (a
// suspension point) inside $kind of PHP code; B logs while A would be suspended.
// Prints the log: "A before, B, A after" when A suspended, "A before, A after, B"
// when the sleep ran inline.
require_once __DIR__ . '/loop.inc';

function c_invoked(string $kind, Closure $op): void
{
    $log = new ArrayObject;
    $loop = new Loop;
    $loop->runAll(
        function () use ($op, $log) {
            (function () use ($op, $log) {
                $log[] = 'A before';
                ob_start();   // what the op echoes is not output of the test
                $op(fn () => usleep(20000));
                ob_end_clean();
                $log[] = 'A after';
            })();
        },
        function () use ($log) {
            (function () use ($log) { $log[] = 'B'; })();
        },
    );
    echo $kind, ': ', implode(', ', (array) $log), "\n";
}
