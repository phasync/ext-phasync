# Changelog

Earlier releases: their notes are on [GitHub Releases](https://github.com/phasync/ext-phasync/releases).

## Unreleased

- Reads of a filtered stream (`stream_filter_append()`, e.g. zlib or a charset conversion) wait cooperatively in a coroutine; they blocked the worker, because PHP refuses to cast a filtered stream to its descriptor (phasync/swerve#118).
- Bundled ext-scope follows ext-scope main: `date.timezone` follows the scope.
- Release binaries for PIE are `.tgz` archives instead of `.zip`: PIE opens a `.zip` only with ext-zip or `unzip`, which the official Docker images lack, and PIE 1.6 then built from source.
- README: Install first, with the same table as phasync for how the extension gets loaded; PIE needs `unzip` for the 2.1.0 binaries.
- Tests: `dns_record_family` survives a resolver's passing failure.
