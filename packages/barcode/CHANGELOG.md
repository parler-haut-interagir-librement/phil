# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/barcode` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.2.1-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.2.0-alpha - 2026-12-15

### Added

- `ElementString::suspectedLostSeparators()`: the elements of variable length whose value may have swallowed the
  elements after it, their FNC1 lost — the end of the value reads as elements the code lacks, and what remains is still
  a value of its identifier —, a warning to show before the code is used, never a refusal.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.1.0-alpha - 2026-12-08

### Added

- `CheckDigit`: the GS1 check digit of a key of 1 to 32 digits, its check, and the check character of an ISBN-10.
- `Gtin`: a GTIN of 8, 12, 13 or 14 digits normalised to fourteen, the text read kept; completed with its check digit;
  read from a UPC-E; its EAN-13, UPC-A, UPC-E and EAN-8 forms; equality whatever the form read; restricted circulation
  numbers.
- `UpcE`: a UPC-E expanded to its UPC-A, a UPC-A compressed to its UPC-E, the check digit of seven digits.
- `Isbn`: an ISBN-10 or ISBN-13 written with hyphens, spaces or a label, the text entered kept; its ISBN-13 and
  ISBN-10, its GTIN, and whether the check character changed on the way to the EAN-13.
- `Barcode` and `Symbology`: EAN-13, EAN-8, UPC-A, UPC-E, ISBN-10, ISBN-13, Code 128 and GS1-128, with their modules,
  guard bars and legend; a UPC-E read by its length, seven characters without the check digit or the twelve of its
  UPC-A; Code 128 in the code sets that give the fewest symbols; the quiet zones, least module width and least bar
  height of each symbology; `text()` and `description()`.
- GS1: `ApplicationIdentifier`, `ApplicationIdentifiers` and `ValueFormat`, the identifiers of trade items, logistic
  units, batches, dates, measures, amounts, locations and internal use, with their lengths, characters, check digits,
  dates and decimals; `Element`; `ElementString`, read from and written to a legend or data with FNC1 where GS1 asks,
  512 bytes and 32 elements at most, and `legendMatches()`, the legend checked against the data in any order.
- `DigitalLink`: a GS1 Digital Link read through phil/url, its primary key, qualifiers and query elements, the
  convenience names, a short GTIN padded to fourteen.
- Store codes: `Layout`, `MeasureKind`, `VariableMeasure`, `VariableMeasureReader` and `PriceCheckDigit`, prices,
  weights, counts and discounts read from and written to the codes of prefixes 02 and 20 to 29 in integers, the price
  check digit of four or five digits checked.
- Rendering: `RenderOptions` and `SvgRenderer`, an SVG sized in millimetres with quiet zones, guard bars, legend and a
  title, every text escaped; `LabelFit` and `FitProblem`, the label checked before printing, every length taken to
  the thousandth of a millimetre; `PngRenderer`, a PNG through GD, which the package suggests.
- `ScannerInput` and `Scan`: what a handheld scanner types, its prefix, suffix and stand-in for the group separator
  taken off, the symbology read from the AIM identifier or the code, a Digital Link tried only on a code that starts
  with `http`, its GTIN, ISBN or GS1 elements.
- `InvalidBarcode` and `InvalidOption`, under `BarcodeException`.
- The fuzz targets `gs1` and `code128`, and the benchmark `BarcodeBench`; the mutants Infection cannot kill named in
  `phil-dev.php`.
- The documentation in `doc/`: installation, codes, GS1, store codes, rendering, scanners, extension points, testing
  and reference.
- `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`, each with its French twin beside it.
