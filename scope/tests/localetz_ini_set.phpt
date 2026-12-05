--TEST--
Locale/timezone: ini_set('date.timezone') in one scope does not reach another scope or the root, and a new scope starts with the request's startup value
--EXTENSIONS--
scope
--INI--
date.timezone=UTC
--FILE--
<?php
$a = new Scope(); $b = new Scope();
$a->run(function () { ini_set("date.timezone", "Europe/Oslo"); echo date_default_timezone_get(), " ", ini_get("date.timezone"), "\n"; });
echo $b->run(fn() => date_default_timezone_get() . " " . ini_get("date.timezone")), "\n";
echo date_default_timezone_get(), " ", ini_get("date.timezone"), "\n";
// the root's ini does not reach the scopes either, nor a scope created after it
ini_set("date.timezone", "America/Chicago");
$c = new Scope();
echo $a->run(fn() => date_default_timezone_get()), " ", $b->run(fn() => date_default_timezone_get()), " ",
    $c->run(fn() => date_default_timezone_get()), " ", date_default_timezone_get(), "\n";
// inside a scope, as in a request: the scope's own value wins over its ini, and ini_restore() goes back to the startup value
$a->run(function () { date_default_timezone_set("Asia/Tokyo"); ini_set("date.timezone", "Europe/Berlin"); echo date_default_timezone_get(), "\n"; ini_restore("date.timezone"); });
echo $a->run(fn() => date_default_timezone_get() . " " . ini_get("date.timezone")), "\n";
echo date_default_timezone_get(), " ", ini_get("date.timezone"), "\n";
--EXPECT--
Europe/Oslo Europe/Oslo
UTC UTC
UTC UTC
Europe/Oslo UTC UTC America/Chicago
Asia/Tokyo
Asia/Tokyo UTC
America/Chicago America/Chicago
