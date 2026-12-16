# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-transfer-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.
- Requires `phil/safe-http` 0.5, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.

## 0.1.0-alpha - 2026-12-15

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
