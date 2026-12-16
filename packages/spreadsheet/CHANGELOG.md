# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/spreadsheet` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Security

- The blocks of merged cells of a sheet and the names of an XLSX workbook, each kept in memory once read, are bounded
  by `ReadLimits::$maxMergedBlocks` and `$maxDefinedNames`, 100,000 each by default: a crafted workbook within the
  other limits could ask for gigabytes. The merged blocks still count against `maxCells` too.

## 0.2.0-alpha - 2026-12-15

### Added

- `CellType::Time` and `Cell::time()`: a time of day without a day, such as a delivery cut-off. XLSX writes it as the
  fraction of a day formatted `hh:mm:ss`, ODS as a time cell, CSV as `15:00:00`; the XLSX reader reads a number under
  a format that shows a time and no day as one — `0.625` is 15:00, `0` midnight — and the ODS reader a time cell under
  a day.
- Merged cells in XLSX: `CellRange`, a rectangle of cells read from or written as `A2:A4`; `Sheet::$mergedCells`,
  written after the rows of an XLSX sheet, a single cell or two blocks that overlap refused; `XlsxReader::mergedCells()`,
  the blocks of a sheet, counted against `maxCells`.
- Defined names in XLSX: `XlsxReader::definedNames()` gives a `DefinedNames` of `DefinedName`s, each with the sheet it
  belongs to; `DefinedNames::find()` looks a name up from a sheet as a spreadsheet does, the sheet's own name first,
  then the workbook's; `DefinedName::range()` and `referencedSheet()` give the cells it refers to.
- The fuzz target `spreadsheet-references`, on the references of ranges and names.

### Changed

- A number under a time format without a day, built-in or declared, is a time of day, no longer a date and time on
  1899-12-30; the built-in format 22 alone is a date and time.
- A number under an elapsed time format such as `[h]:mm`, or the built-in 46, is a number of days, no longer a date.
- An ODS time cell under a day is a time of day, no longer the text it shows; a longer one stays its text.
- The XLSX styles part has a seventh style, for the times of day.

## 0.1.0-alpha - 2026-11-27

### Added

- The model of a workbook: `Cell` and `CellType` — text, number, boolean, date, date and time, empty — stated by the
  code and never guessed, `Cell::from()` typing a PHP value by its PHP type alone; `Column` with its code, label and
  width; `Sheet` with a name a spreadsheet allows and `Sheet::nameFrom()`; `Workbook` of sheets with distinct names.
- `WriteOptions`: the heading row by labels, by codes or none (`Headings`), the range of rows written (`RowRange`),
  whose rows after the last are never read, and the formula guard, on by default.
- `CsvWriter` and `CsvDialect`: RFC 4180 written row by row to the stream, the UTF-8 byte order mark, the semicolon
  dialect, ISO dates, `TRUE` and `FALSE`, and an apostrophe in front of a text starting with `=`, `+`, `-`, `@`, a tab
  or a carriage return.
- `XlsxWriter`: an Office Open XML workbook of one sheet or several, written in chunks to temporary files and zipped
  with ext-zip; inline strings with `_xHHHH_` escapes, typed numbers and booleans, dates as serial numbers from
  1900-03-01 formatted `yyyy-mm-dd` or `yyyy-mm-dd hh:mm:ss`, the quote prefix on a text that would run as a formula,
  a bold and frozen heading row, column widths, the limits of the format — the most rows lowered on demand —, and the
  same bytes for the same workbook.
- `OdsWriter`: an OpenDocument spreadsheet, version 1.3, written the same way, its `mimetype` first and stored; string
  cells as paragraphs with their tabs and spaces kept, float, boolean and date cells, a bold heading row, column widths.
- `CsvReader`: UTF-8 records read as texts, the byte order mark skipped, a record that is not UTF-8 refused.
- `XlsxReader`: the rows of a workbook of the transitional or the strict schema, read node by node from the archive;
  shared and inline texts without their phonetic runs, numbers, booleans, errors, the values formulas saved, and the
  numbers under a date format read as dates in the 1900 or 1904 system, to the millisecond.
- `OdsReader`: the rows of a spreadsheet or a template; string, float, percentage, currency, date, boolean and time
  cells, paragraphs joined by line breaks, annotations and drawings left out, and repeated rows and cells read without
  filling memory.
- `ReadLimits` and the defences of the readers: the size of the file, the entries of an archive, the bytes of each
  part counted as they are uncompressed, the rows, columns, cells and the memory of the shared texts bounded; entries
  outside the archive's root, targets above it, document type declarations and encrypted parts refused; no network,
  no warning raised, nothing extracted to the disk.
- `Spreadsheets` and `Format`: the writer or the reader of a format, an extension, a file name or a media type, with
  the limits, the CSV dialect and the temporary directory given; `writeFile()`.
- The `SpreadsheetWriter` and `SpreadsheetReader` contracts, and `InvalidSpreadsheet`, `WriteFailed` and
  `ReadRefused` under `SpreadsheetException`.
- The fuzz targets `spreadsheet-csv`, `spreadsheet-xlsx-sheet` and `spreadsheet-ods-content`, the benchmark
  `SpreadsheetBench` of 100,000 rows, and the documentation in `doc/`: installation, writing, reading, security,
  extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
