# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-transfer` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The preview does not check the links of an item kept or linked: [the documentation](doc/transfers.md) says so.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- A file shared by many items is hashed once, so a small package can no longer keep the server busy.

## 0.2.0-alpha - 2026-12-18

### Changed

- `SourceSiteInterface::bytesOf()` takes `$maxBytes`, the size the file declares, and reads no further: an
  implementation adds the parameter and reads a stream with `stream_get_contents($stream, $maxBytes)`, never a whole
  file.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- An export no longer fills the memory of the source site with its media files. `Exporter::export()` takes a byte
  budget, `$maxBytes`, 64 MiB by default and at most: each media file is counted in base 64, as the document carries
  it, before it is read, and read no further than its declared size; an export past the budget, or a source site that
  gives more bytes than asked, is refused with `InvalidTransfer`. The bytes shared by several files are read once.
  `PackageJson::encode()` refuses a document larger than its reader reads, 64 MiB by default (audit P-54).

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.0-alpha - 2026-12-11

### Added

- `Exporter`, on the source site: a package built from roots, references followed to a depth of 0 to 10, 3 by
  default, each item once, with the bytes of the media files; 1 to 10 000 items.
- `TransferPackage`, whose parts agree: items each once, roots among them, addresses on the source site and held by
  one item, bytes matching the size and SHA-256 of each media file and none undeclared.
- `PackageJson`, the package as one JSON document, format `phil-content-transfer` version 1, media in base 64; read
  without trust, 64 MiB at most by default and nested 21 deep at most, with `InvalidPackage`.
- `Item`, `ItemRef` and `MediaFile`: fields as JSON carries them, nested 16 deep at most; a thousand references at
  most, each once; an address; a file's name, media type, size and SHA-256.
- `Origin`, the source site: an identifier and one to eight base addresses read by phil/url; `keyOf()`.
- `Rules` and `Strategy`: copy, attach, attach or copy, skip, by kind, by item and by default; keeping what the target
  site received before.
- `Planner`, the preview: one step per item, `Create`, `Update`, `Keep`, `Link`, `Skip`, `Missing` or `Unresolved`
  (`Action`), and the links that will still point to the source site.
- `Importer`, the import in two passes: the items pointed to created first, each recorded in the identity map at
  once, then the updates and the second writes of items whose links or references changed; `TransferReport`.
- `LinkRewriter`: the addresses of the source site rewritten in every string of the fields, or reported
  (`RemainingLink`).
- `Contract\SourceSiteInterface`, `Contract\TargetSiteInterface` (with `Incoming`) and
  `Contract\IdentityMapInterface`, and `InMemoryIdentityMap`.
- `Identifier`, the checks of kinds, identifiers, sites and field names; the exceptions `InvalidTransfer` and
  `InvalidPackage`, under `Exception\ContentTransferExceptionInterface`.
- The fuzz targets `content-transfer-package` and `content-transfer-links`, and the benchmark `ContentTransferBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
