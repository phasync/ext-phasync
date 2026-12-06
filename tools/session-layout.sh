#!/bin/sh
# tools/session-layout.sh 8.4 [8.5 ...]: for every php-src release tag of each minor, the offsets of the
# php_ps_globals fields scope.c uses, and the struct's size, compiled against the installed headers of that
# minor (php-config / /usr/include/php/<api>). A line is printed when they change from the tag before:
# the offsets must not change within a minor; the newest tag and its size go in scope_ps_checked[] in scope.c.
set -eu
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
for minor in "$@"; do
    inc=$(for d in /usr/include/php/*/; do grep -q "PHP_VERSION \"$minor\." "$d/main/php_version.h" && echo "$d"; done | head -1)
    [ -n "$inc" ] || { echo "no headers of PHP $minor installed" >&2; exit 1; }
    case "$minor" in 8.6*) objm=mod_user_uses_object_methods_as_handlers ;; *) objm=mod_user_class_name ;; esac
    case "$minor" in 8.2) started= ;; *) started='O(session_started_filename) O(session_started_lineno)' ;; esac
    prev=
    for tag in $(gh api "repos/php/php-src/git/matching-refs/tags/php-$minor." --paginate -q '.[].ref' | sed 's#refs/tags/##' | grep -E "^php-$minor\.[0-9]+\$" | sort -V); do
        curl -sf -m 30 -o "$work/h.h" "https://raw.githubusercontent.com/php/php-src/$tag/ext/session/php_session.h"
        cat > "$work/o.c" <<C
#include "php.h"
#include "$work/h.h"
#include <stdio.h>
#include <stddef.h>
#define O(f) printf(#f "=%zu ", offsetof(php_ps_globals, f));
int main(void) { O(id) O(mod) O(mod_data) O(session_status) O(default_mod) O(mod_user_names) O(mod_user_implemented) O(mod_user_is_open) O($objm) O(http_session_vars) O(send_cookie) O(define_sid) O(in_save_handler) O(set_handler) O(session_vars) $started printf("\n%zu\n", sizeof(php_ps_globals)); return 0; }
C
        cc -w -I"$inc" -I"$inc/main" -I"$inc/Zend" -I"$inc/TSRM" -I"$inc/ext" -o "$work/o" "$work/o.c"
        out=$("$work/o"); offsets=$(echo "$out" | head -1); size=$(echo "$out" | tail -1)
        [ "$offsets $size" = "$prev" ] || echo "$tag size=$size $offsets"
        prev="$offsets $size"; last="$tag size=$size"
    done
    echo "newest: $last"
done
