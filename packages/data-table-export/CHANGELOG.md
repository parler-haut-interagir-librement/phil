# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/data-table-export` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- `FormulaGuard` also puts an apostrophe before a text that starts with a line feed or with a full-width `＝`, `＋`, `－`
  or `＠`, after spaces or not: some spreadsheets read them as the ASCII signs (OWASP, CSV injection).

## 0.2.0-alpha - 2026-12-15

### Security

- `XlsxWriter` keeps a text that starts as a formula — with `=`, `+`, `-`, `@`, a tab or a carriage return, after
  spaces or not — as text with a leading apostrophe, through `FormulaGuard`, as `CsvWriter` does; a signed number
  written as text stays as it is. An inline string never ran when the workbook opened, but a cell copied into another
  sheet, or the workbook saved again as CSV, was read as typed (OWASP, CSV injection).

### Added

- `XlsxWriter`'s third argument, `guardFormulas`, `true` by default: `false` writes every text as it is, when every
  cell comes from the application itself.

## 0.1.0-alpha - 2026-11-12

### Added

- `Sheet`, a title, headings and rows read once from any iterable; its cells hold nothing, booleans, numbers, texts,
  dates, backed enums or `Stringable`, anything else refused with `Exception\ExportRefused`.
- `Format`, CSV and XLSX, read from a name, with the media type and a safe file name.
- `Contract\ExportWriter`, and `ExportWriters`, one writer per format, CSV and XLSX by default.
- `Csv\CsvWriter`, RFC 4180 written row by row: a chosen separator, the UTF-8 byte order mark, and `Csv\FormulaGuard`,
  which keeps a text a spreadsheet would run as a formula as text and leaves signed numbers alone.
- `Xlsx\XlsxWriter`, a workbook of one worksheet written with ext-zip and XML in chunks through temporary files that are
  always removed: inline strings that never run, typed numbers, booleans and dates, bold frozen headings, a safe
  worksheet name, the limits of a spreadsheet and a lower row limit, the same bytes for the same sheet.
- The fuzz target of a cell's text and the benchmarks of both formats.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
