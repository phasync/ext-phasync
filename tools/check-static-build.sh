#!/bin/sh
# Builds PHP <version> from its release tarball with this extension compiled in (ext/phasync, not
# phpize), as an embedding build does (phasync/ext-phasync#26), and checks that it loads.
#   tools/check-static-build.sh 8.5 [workdir]      (8.5: its latest release; 8.5.12: that one)
set -eu
VER=$1
case $VER in
	*.*.*) ;;
	*) VER=$(curl -fsSL "https://www.php.net/releases/index.php?json&version=$VER" | sed -n 's/.*"version":"\([0-9.]*\)".*/\1/p') ;;
esac
WORK=${2:-$(mktemp -d)}; mkdir -p "$WORK"
SRC=$(cd "$(dirname "$0")/.." && pwd)
cd "$WORK"
[ -d "php-$VER" ] || { curl -fsSL "https://www.php.net/distributions/php-$VER.tar.xz" | tar xJ; }
cd "php-$VER"
rm -rf ext/phasync && mkdir ext/phasync
(cd "$SRC" && git ls-files -z | xargs -0 tar cf -) | tar xf - -C ext/phasync
./buildconf --force >/dev/null
# session is required: the bundled Scope links against it
./configure --disable-all --disable-cgi --disable-phpdbg --enable-cli --enable-session --enable-phasync >/dev/null
make -j"$(nproc 2>/dev/null || sysctl -n hw.ncpu)" >/dev/null
sapi/cli/php -n -m | grep -qx phasync
sapi/cli/php -n -m | grep -qx scope
sapi/cli/php -n -r '
	$f = new Fiber(function () { usleep(1000); return phpversion("phasync"); });
	$f->start();
	while (!$f->isTerminated()) { $f->resume(); }
	echo "static PHP ", PHP_VERSION, ": phasync ", $f->getReturn(), ", Scope ", class_exists("Scope") ? "yes" : "no", "\n";
'
