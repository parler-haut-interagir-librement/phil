# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-transfer-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

**When upgrading**: the first run of `phil:content-transfer:purge` deletes every package older than 90 days. Import
those you still need first, or raise `import.retention_days`.

### Added

- The preview and the import warn when a package exported later was already imported from the same site;
  `ContentTransfers::newerExport()` tells the application.
- The preview and the import say how many items are kept as they are, whose links are not checked.
- `export.max_bytes` lowers the 64 MiB budget of the media files of an export.
- [How to back up and restore the tables](doc/storage.md#backups).

### Changed

- **Break:** `ReceiptStoreInterface` gains `purge()` and `lastExportImported()`; a store of your own implements them.

### Security

- The command `phil:content-transfer:purge` deletes the packages and the receipts older than `import.retention_days`, 90
  days by default: a package never imported kept its texts and files for ever. Schedule it once a day.
- Requires `phil/content-transfer` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-26

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilContentTransferBundle` and its configuration `phil_content_transfer`: the store and its connection; the import,
  its target site, its rules, whether packages are kept after it, its HTTP limits and its source sites; the export,
  its source site, its origin, its tokens and its deepest export. A wrong value stops the build of the container, and
  so does an import without a target site or an export without a source site.
- `DbalIdentityMap`: the identity map of `phil/content-transfer` in one Doctrine DBAL table keyed by source site, kind
  and identifier, identifiers compared byte by byte on MySQL and MariaDB; a row written by another import meanwhile
  is updated, in a nested transaction that keeps the application's transaction alive.
- `Receipt`, `ReceiptStoreInterface`, `DbalReceiptStore` and `InMemoryReceiptStore`: each package received, with its
  origin, the source it was pulled from, its SHA-256, its instants, its count of items and, once imported, the count of
  each action and of the links left; its document kept until the import. Rows the bundle did not write are refused
  with `StoredReceiptUnreadable`.
- `ContentTransferTables` and `ContentTransferSchemaListener`: both tables described once and added to the schema the
  ORM generates for their connection.
- `ContentTransfers`: a package received read without trust and checked against the site expected (`ForeignPackage`),
  its preview, and its import with the configured rules or others, the package then let go unless kept
  (`ReceiptNotFound`).
- `PackagePuller` and `PackageSource`: the package of chosen items pulled from a configured source site through
  phil/safe-http, with its bearer token; an unknown source, an answer other than 200, a body that is not JSON or is cut
  at the limit are refused with `PullFailed`.
- `ExportController` and the route `phil_content_transfer_export`: the export of the source site behind bearer tokens
  of 32 bytes or more, compared in constant time, to a depth the configuration bounds; `401` and `400` otherwise.
- The commands `phil:content-transfer:pull`, `phil:content-transfer:receive` and `phil:content-transfer:import`, with
  `--dry-run` to preview.
- The Flex recipe `recipe/0.1`: the bundle registered and its configuration with the import on.
- The integration suite on MySQL 8.4 and PostgreSQL 17: identifiers apart by case and accent, a package of several
  megabytes kept whole, a transfer imported then received again as updates.
- The documentation in `doc/`: installation, configuration, transfers, storage, extension points, testing and
  reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.
- Requires `phil/safe-http` 0.5, the minor version published on 2026-12-15, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.

- A source's token is no longer sent in clear. The export of a source is an `https` address: the configuration refuses
  `http`, and `PackagePuller` checks it again just before sending, with `PullFailed`, but for `localhost` and the names
  under `.localhost` of a source with `allow_localhost`, which never cross a network (audit P-25).
- Two identifiers that differ by trailing spaces are two items. On MySQL and MariaDB, `utf8mb4_bin` pads, so that
  importing `42 ` updated, or linked to, the record imported for `42`: the identifiers take `utf8mb4_0900_bin` on
  MySQL and `utf8mb4_nopad_bin` on MariaDB. `DbalIdentityMap` matches each identifier byte for byte whatever the
  collation, never forgets another item's row, and refuses with `IdentityCollision` an item a table still in
  `utf8mb4_bin` cannot hold beside another (audit P-65). Run `doctrine:migrations:diff`;
  [storage](doc/storage.md#upgrading-from-01) tells how to find the items a padded table may have confused.
- The export answers `400` to a package whose media files pass 64 MiB in base 64, counted before each file is read,
  instead of filling the memory of the source site (audit P-54). The `SourceSiteInterface` of the application takes
  the new `$maxBytes` of `phil/content-transfer`.
