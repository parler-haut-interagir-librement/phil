# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/benefit-deliverables` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Added

- `ShippingExports::withdraw()` erases the file of one export at once, before it expires, when an address in it was
  corrected since: its link hands out nothing, its record stays in the journal, and the other exports keep their files.
  See [Withdrawing a file](doc/shipping-exports.md#withdrawing-a-file).

## 0.3.0-alpha - 2026-12-29

### Added

- `ExportRecord::$incompleteAddresses`: the rows whose address lacks a field
  its country needs, or a name, or has a postal code that is not its country's. The rows stay in the file. A journal
  that does not store the number reads zero back: add a column, zero by default.

### Fixed

- A benefit whose code is a number, such as `7`, is listed when the checklist is read for it alone, and is in its shipping
  export: it was missing from both without a word, and the checklist of every benefit failed with a `TypeError`.
- `Checklist::markDone()` marks a member whose identifier is a number, such as `42`: they were left out as if nothing was
  owed to them, and stayed among the remaining.

## 0.2.2-alpha - 2026-12-26

### Security

- Requires `phil/spreadsheet` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-22

### Fixed

- A shipping export expires after the time set around a change of time, when the clock runs in a timezone that has one:
  it was an hour off.

## 0.2.0-alpha - 2026-12-18

`ExportFileStore` has a new method, `ExportJournal::record()` receives each export twice, and `ExportRecord` has a
status.

### Changed

- `ExportJournal::record()` is called twice for an export: first a reservation, no row counted, before its file is
  written, then the export once written, which replaces it. An implementation that inserts must replace a record of
  the same identifier.
- An export refused while its file is written, a benefit that ships nothing or too many rows, leaves its reservation
  in the journal as the trace of the attempt, recorded again through `ExportJournal::record()` with the status
  `ExportStatus::Refused` and its file noted erased at once; `ExportJournal::fileErased()` is no longer called for it.
- `LocalExportFileStore` names its temporary files after their export, `<id>.` and random letters and digits.

### Added

- `Export\ExportStatus` and `ExportRecord::$status`: an export is `Reserved` until its file is written, then `Written`,
  or `Refused` when it stopped while its file was written. The last argument of `ExportRecord` defaults to `Written`,
  so that the records of earlier versions read back as written; a journal stores `$status->value`. Only a written
  export counts rows or is available for download; a refused one has its file erased. `ExportRecord::refused()`.
- `ShippingExports` takes `$eraseFilesOlderThanSeconds`, a day by default, from the life of an export to 30 days: how
  old a file `purge()` erases whatever the journal says of it. Raise it when the servers sharing the directory do not
  agree on the time.
- `ExportFileStore::eraseWrittenBefore()`: erases the files last written before a moment, with what an interrupted
  write left behind, and gives the exports whose file it erased. `LocalExportFileStore` implements it.

### Security

- A shipping export no longer outlives its expiry when the process stops between writing its file and recording it: the
  record is reserved before the file is written, and expires with it. `purge()` also erases any file older than the
  longest life of an export, a day by default, whether the journal names it or not, and the temporary files left by a
  write cut short, those of earlier versions, `export-…`, included. Before, such a file stayed in the directory with the
  addresses it held, never purged.
- Requires `phil/spreadsheet` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-16

### Changed

- Requires `phil/spreadsheet` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/spreadsheet` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-08

### Security

- Requires `phil/address` 0.1.1-alpha, whose `DataImporter` no longer deletes the files a symbolic link points to;
  earlier versions are no longer accepted.

### Changed

- `Export\ShippingExports::export()` identifies an export by a UUID v7 from `symfony/uid`, now required, in lower-case
  RFC 9562 form (36 characters, ordered by creation time) instead of 32 random hexadecimal digits; an `ExportJournal`
  and an `ExportFileStore` keep 36 characters. `ExportRecord::isId()` and the download links still accept the 32
  digits of an export made before, `ExportRecord::ID` giving the pattern of both.

## 0.1.0-alpha - 2026-11-27

### Added

- `Period`, `Benefit` and `Entitlement`: what each member is owed for a period, the tier left with the source; a
  member named by a stable identifier, never an email address.
- The port `Contract\EntitlementSource`, by pages ordered by member and for named members, so that the package
  depends on no module of subscriptions.
- `Checklist`: the lines of a period, `ChecklistItem` and `ChecklistPage`, every line or those `remaining()`, one
  benefit or all, by pages of 1 to 1000 members; `markDone()` one by one or by lot of up to 1000, members not owed
  the benefit left out, the first `Delivery` kept; `unmark()`; `DeliverableKey` and the port
  `Contract\DeliverableStore`.
- `Export\ShippingExports`: the CSV file of the deliverables still to be served of a benefit that ships, written by
  `phil/spreadsheet` with formulas guarded, holding the name, the lines of the address, the city, the region, the
  postal code, the country and the code of the benefit only, never the email address, identifier or tier of a member;
  members without an address left out and counted; 50,000 rows at most by default; `download()` through a signed
  link; `purge()` of the files expired.
- `Export\ExportRecord`, `Export\ExportResult` and the port `Contract\ExportJournal`: each export recorded, who asked
  for it, when, how many rows, until when its file is kept, when it was erased.
- `Export\DownloadLinks`: tokens signed by HMAC-SHA256 over the export and its expiry, under a key derived from the
  secret with HKDF, read strictly, compared in constant time; the same refusal whatever the reason.
- The port `Contract\ExportFileStore`, and `Export\LocalExportFileStore`: files `0600` in a directory, written whole
  or not at all.
- The port `Contract\DeliveryAddressProvider`, which reads a `phil/address` address per member.
- The port `Contract\DeliverableShipper`, with `Shipping\ShipmentRequest` and `Shipping\ShipmentReceipt`, for a
  carrier's API; no adapter.
- `Exception\InvalidDeliverable` and `Exception\ExportRefused`.
- The fuzz target `benefit-deliverables-token`, with its seeds.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
