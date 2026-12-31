# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/zip-reader` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `ZipReader`: opens a ZIP archive from a file or from its bytes, and checks its whole directory before any file is
  uncompressed.
- `Limits`: the size of the archive, its entries, each file, all of them, the compression ratio and the bytes read are
  bounded.
- `EntryPath`: a path that would leave the archive is refused, never cleaned up; the files macOS and Windows add are
  known.
- `Archive`: lists the files and reads them whole or in pieces, their size and checksum verified.
- `JsonValues`: counts the values of the JSON files of an archive before they are decoded.
- `ArchiveRefused`: each refusal carries its reason, an `ArchiveProblem`, for an application to translate.
- The documentation in `doc/`, with its French mirror.
