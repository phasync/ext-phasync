# Changelog

Earlier releases: their notes are on [GitHub Releases](https://github.com/phasync/ext-phasync/releases).

## Unreleased

- Per-scope sessions work on every patch release of a PHP minor: the bundled ext-scope turned them off, silently, when ext/session's globals were smaller than at build time. PHP 8.3.36 appended a field, so the 2.1.0 binaries (built on 8.3.36+) shared `$_SESSION` between scopes on PHP 8.3.0-8.3.35. Per-scope sessions are used only on a layout of ext/session's globals checked against PHP's releases; anything else turns them off with a startup warning that says why.
- The musl binaries load on Alpine before 3.20: they called libc's `preadv2()`/`pwritev2()`, which musl has only from 1.2.5, and on php:8.3.0-alpine (Alpine 3.19) phasync.so did not load.
- CI builds as the release does and loads (`LD_BIND_NOW`) and smoke-tests the binary on each minor's first and current official images (NTS, ZTS, glibc, musl) and on Ubuntu's and Debian's PHP (`tools/check-other-images.sh`).
- Reads of a filtered stream (`stream_filter_append()`, e.g. zlib or a charset conversion) wait cooperatively in a coroutine; they blocked the worker, because PHP refuses to cast a filtered stream to its descriptor (phasync/swerve#118).
- Bundled ext-scope follows ext-scope main: `date.timezone` follows the scope.
- Release binaries for PIE are `.tgz` archives instead of `.zip`: PIE opens a `.zip` only with ext-zip or `unzip`, which the official Docker images lack, and PIE 1.6 then built from source.
- README: Install first, with the same table as phasync for how the extension gets loaded; PIE needs `unzip` for the 2.1.0 binaries.
- Tests: `dns_record_family` survives a resolver's passing failure; reads of an `https://` response whose chunked body pauses, and of a stream whose user filter holds data back, wait cooperatively and return everything.
