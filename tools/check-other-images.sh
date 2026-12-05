#!/bin/sh
# Builds phasync.so as the release does (the minor's latest Debian 12 or Alpine image, the release's
# flags), then loads it, every symbol resolved at once, and runs smoke tests on another official image
# of that minor. One binary serves every patch release and every image of a PHP minor, and a PHP
# symbol that image lacks fails only at its first use otherwise (ext-swerve had two:
# sapi_read_post_data, static before PHP 8.3.36; php_strlcpy, absent from PHP built on Debian 13).
# Needs docker. BUILD_IMAGE overrides the build image, TESTS the tests run.
#
#   tools/check-other-images.sh <minor> <image to run on>
#   e.g. 8.3 8.3.0-zts (php:8.3.0-zts), 8.4 8.4.1-cli-alpine, or a distribution's PHP: 8.3 ubuntu:24.04
set -eu
[ $# -eq 2 ] || { echo "usage: tools/check-other-images.sh <minor> <image tag to run on>" >&2; exit 2; }
minor=$1 run=$2
here=$(cd "$(dirname "$0")/.." && pwd)
case "$run" in *:*) image=$run;; *) image=php:$run;; esac
case "$run" in *-alpine) libc=alpine;; *) libc=bookworm;; esac
case "$run" in *zts*) variant=zts;; *nts*) variant=nts;; *) variant=cli;; esac
build=${BUILD_IMAGE:-php:$minor-$variant-$libc}
case "$(uname -m)" in aarch64|arm64) platform=linux/arm64;; *) platform=linux/amd64;; esac
: "${TESTS:=tests/hook_sleep.phpt tests/socket_select_in_fiber.phpt tests/stream_socket_client_in_fiber.phpt tests/curl_multi_select_in_fiber.phpt tests/scope_session_files_cooperative.phpt tests/regression_unix_socket.phpt tests/sqlite_suspends.phpt}"
work=$(mktemp -d)
trap 'docker run --rm -v "$work:/w" alpine rm -rf /w/b /w/src 2>/dev/null; rm -rf "$work"' EXIT
# the sources as git has them (tracked and new files, not a build's leftovers)
mkdir -p "$work/src" && (cd "$here" && git ls-files -co --exclude-standard -z | xargs -0 tar -cf - | tar -xf - -C "$work/src")
deps='if command -v apk >/dev/null; then apk add --no-cache $PHPIZE_DEPS linux-headers libxml2-dev sqlite-dev >/dev/null;
      else apt-get -qq update >/dev/null && apt-get -qq install -y --no-install-recommends $PHPIZE_DEPS libxml2-dev libsqlite3-dev >/dev/null; fi'
docker run --rm --platform "$platform" -v "$work:/w" "$build" sh -ec "$deps"'
    php -v | head -1
    cp -r /w/src /w/b && cd /w/b
    phpize >/dev/null
    ./configure -q --enable-phasync CFLAGS="-O2 -g0 -fvisibility=hidden -Werror=implicit-function-declaration" LDFLAGS="-Wl,--version-script=$PWD/tools/exports.map" >/dev/null
    make -j"$(nproc)" >/dev/null'
docker run --rm --platform "$platform" -v "$work:/w" -e TESTS="$TESTS" -e MINOR="$minor" "$image" sh -ec '
    if command -v docker-php-ext-install >/dev/null; then
        if command -v apk >/dev/null; then apk add --no-cache $PHPIZE_DEPS linux-headers >/dev/null; fi
        docker-php-ext-install pcntl sockets >/dev/null 2>&1
    else   # a distribution PHP: its packages
        export DEBIAN_FRONTEND=noninteractive
        apt-get -qq update >/dev/null && apt-get -qq install -y --no-install-recommends php$MINOR-cli php$MINOR-curl php$MINOR-sqlite3 >/dev/null
    fi
    php -v | head -1
    cp /w/b/modules/phasync.so "$(php -r "echo ini_get(\"extension_dir\");")"
    # every symbol resolved as the module loads, not at its first use
    LD_BIND_NOW=1 php -d extension=phasync -r "extension_loaded(\"phasync\") or exit(1); echo \"loaded on \", PHP_VERSION, PHP_ZTS ? \" ZTS\" : \" NTS\", \"\n\";"
    cd /w/b
    NO_INTERACTION=1 php run-tests.php -q --show-diff -d extension=phasync $TESTS > /w/tests.log 2>&1 \
        || { sed -n "/FAILED TEST SUMMARY/,\$p" /w/tests.log; for f in tests/*.diff; do echo "== $f"; head -30 "$f"; done; exit 1; }
    grep -E "^Tests (passed|failed|skipped)" /w/tests.log
    # the bundled ext-scope'"'"'s session tests: it reads ext/session'"'"'s globals, whose size grew in PHP 8.3.36
    mkdir /tmp/scope && cp scope/tests/session_*.phpt scope/tests/*.inc /tmp/scope/ 2>/dev/null || true
    sed -i "/^--EXTENSIONS--\$/,/^--[A-Z]/ s/^scope\$/phasync/" /tmp/scope/*.phpt
    NO_INTERACTION=1 php run-tests.php -q --show-diff -d extension=phasync /tmp/scope > /w/scope.log 2>&1 \
        || { sed -n "/FAILED TEST SUMMARY/,\$p" /w/scope.log; for f in /tmp/scope/*.diff; do echo "== $f"; head -30 "$f"; done; exit 1; }
    grep -E "^Tests (passed|failed|skipped)" /w/scope.log'
