# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/open-data` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Security

- `OpenData::publish()` compares an aggregate with its versions still published: a count shown in one file and
  suppressed in the other no longer gives a small count away. The same table suppresses the same counts whatever the
  order of its rows. When nothing else can hide a small count, the version is refused with `PublicationRefused`, until
  the earlier one is withdrawn. Once the threshold has risen, the versions that show a count now too small, unchanged in
  the new one, are withdrawn by the publication itself. See
  [Aggregates of personal information](doc/usage.md#aggregates-of-personal-information). Versions published before are
  not checked again: compare them, and withdraw those that differ only by their empty cells.

### Added

- `EarlierCounts` and the third argument of `SmallCellSuppression::apply()`, the versions to compare with; `Csv::read()`
  reads back a file of the package.
- `Version::$withdrew`: the days of the versions its publication withdrew. The reason is in the history, with each of
  them.

### Changed

- `Contract\VersionStore::add()` takes a second argument, the withdrawn copies to write in the same transaction as the
  version: a store of the application adds it to its signature, and keeps `Version::$withdrew`.

## 0.1.1-alpha - 2026-12-26

### Security

- A CSV cell that starts with a line feed, or with one of the signs `=`, `+`, `-` and `@` in full width, which some
  spreadsheets read as the ASCII ones, is written after an apostrophe too: it could run as a formula.

## 0.1.0-alpha - 2026-12-18

### Added

- `Dataset`: a dataset of facts (`nonPersonal()`), or an aggregate of personal information (`aggregate()`) of
  dimensions and one integer count, naming its line of the register of anonymizations and its threshold, 5 by default
  and never under 3.
- `Field` and `FieldType`: the columns of the Table Schema, each cell checked by its type (text, integer, number,
  boolean, date).
- `OpenData`: `publish()` writes the version of a day, never rewritten, never in the future, always after the latest;
  an aggregate only while its line of the register is anonymized, its rows unique by their dimensions. `review()`
  withdraws every aggregate whose line is not anonymized, a due reassessment included unless `withdrawWhenOverdue` is
  `false`; `withdraw()` by hand. A withdrawn version loses its CSV and keeps its day, size, rows and SHA-256.
  `version()`, `history()` and `published()` for the files, pages and catalogue.
- `SmallCellSuppression`: counts from 1 to the threshold minus one suppressed, then the complementary suppression in
  every line of the table; zeros kept.
- `Csv`: RFC 4180, UTF-8, CRLF, text cells that a spreadsheet would run as a formula behind an apostrophe.
- `DataPackage` (Frictionless Data Package 2.0, SHA-256 of the file), `DcatCatalog` (DCAT 3 in JSON-LD) and
  `SchemaOrgDataset` (a node of phil/structured-data); `AbsoluteUrl` checks the addresses they point to.
- `Licence`, `Source`, `AnonymizationStatus`, `Version`, `PublishedDataset` and `Withdrawal`.
- `Contract\VersionStore`, `Contract\AnonymizationStatuses` and `Contract\DatasetUrls`; `InMemoryVersionStore` and
  `InMemoryAnonymizationStatuses`.
- `OpenDataException`, `InvalidOpenData` and `PublicationRefused`.
- The fuzz target `open-data-csv`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
