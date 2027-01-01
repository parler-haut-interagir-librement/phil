# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/citations` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- The test of a JSON error accepts the position of the error that PHP 8.6 adds to its reason.

### Fixed

- `ReferenceList` refuses a second, different reference under the id of a duplicate, and names both titles. It was
  dropped in silence, and citing the id gave the wrong work.
- A range left open, `1985/`, keeps its text beside its start when it is read from BibLaTeX or CSL-JSON, instead of
  becoming the year 1985 alone.

## 0.1.0-alpha - 2026-11-13

### Added

- The CSL-JSON model: `Reference`, the 45 item types of CSL 1.0.2, name and date variables, `Name` in its parts or
  literal, `PartialDate` and `CslDate` with ranges, seasons, approximation and literals; `CslJson` to read and write
  it, bounded in size, items and depth.
- `BibTeXReader`: entries in braces or parentheses, `@string` and month macros, `#` concatenation, `@comment` and
  `@preamble`, LaTeX accents and commands made plain Unicode, names in BibTeX's three forms, `crossref`, BibLaTeX
  dates; `RisReader`: records, types, tags, continued lines, names and made ids; `ImportLimits`, the values of a
  BibTeX file bounded with its input, macros expanded; `InvalidImport` with the line of the problem.
- Page ranges written with an en dash in linear time, whatever the spaces around the hyphens.
- `ReferenceList`: duplicates by DOI, or by title, year and first author, cited as one.
- `Cite`, `Citation`, `Locator` and `CitationProcessor`: citations resolved, the bibliography ordered alphabetically
  in the collation of the language or by first citation, numbered, with year letters and first cites told apart, the
  uncited listed on request.
- `Contract\CitationStyle`, `Style\AbstractStyle` and three styles: `AuthorDate` in the manner of APA, `Notes` in the
  manner of Chicago, `Numeric` in the manner of IEEE.
- `Terms` for English and French, `RichText` as plain text or escaped HTML.
- The exceptions under `CitationsException`: `InvalidReference`, `InvalidImport`, `UnknownReference`, `MissingTerms`.
- Fuzz targets and their seeds for the BibTeX, RIS and CSL-JSON readers, and the unit tests of each part.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
