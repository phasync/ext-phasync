--TEST--
Locale/timezone: ini_set('intl.default_locale') and Locale::setDefault() in one scope do not reach another scope or the root
--EXTENSIONS--
scope
intl
--INI--
intl.default_locale=nb_NO
--FILE--
<?php
$a = new Scope(); $b = new Scope();
$a->run(function () { ini_set("intl.default_locale", "fr_FR"); echo Locale::getDefault(), " ", ini_get("intl.default_locale"), "\n"; });
echo $b->run(fn() => Locale::getDefault() . " " . ini_get("intl.default_locale")), "\n";
echo Locale::getDefault(), " ", ini_get("intl.default_locale"), "\n";
ini_set("intl.default_locale", "de_DE");
$c = new Scope();
echo $a->run(fn() => Locale::getDefault()), " ", $b->run(fn() => Locale::getDefault()), " ",
    $c->run(fn() => Locale::getDefault()), " ", Locale::getDefault(), "\n";
$b->run(fn() => Locale::setDefault("sv_SE"));
echo $a->run(fn() => Locale::getDefault()), " ", $b->run(fn() => Locale::getDefault()), " ", Locale::getDefault(), "\n";
--EXPECT--
fr_FR fr_FR
nb_NO nb_NO
nb_NO nb_NO
fr_FR nb_NO nb_NO de_DE
fr_FR sv_SE de_DE
