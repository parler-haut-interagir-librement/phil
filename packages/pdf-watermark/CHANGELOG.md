# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/pdf-watermark` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha: the reader refuses PNG-predicted streams that end with an incomplete row, files whose
cross-reference sections give more than 500,000 entries together, and objects numbered past 8,388,607, all of which it
used to read.

### Security

- A stream with a PNG predictor is decoded only in whole rows, its last one included, so its decoded bytes stay under
  its inflated ones: the width of a row came from `/Columns`, `/Colors` and `/BitsPerComponent` alone, up to 8 GiB,
  and the first row was allocated at that width for two bytes of data.
- The cross-reference entries of all the sections of a file, classic tables and streams alike, share a budget of
  500,000, counted before any entry is kept. A cross-reference stream of one-byte rows kept a PHP array per row, some
  220 MiB a million, which neither the inflation limit nor the page limit bounded.

### Fixed

- A stream `/Length` or an object number of more digits than an integer holds gave a `TypeError` instead of
  `UnreadablePdf`: a length past the end of the file is now looked for at its `endstream`, and an object numbered past
  8,388,607, the highest PDF 1.7 allows, in a cross-reference section or by the trailer's `/Size`, is refused.

## 0.1.0-alpha - 2026-12-11

### Added

- `Watermarker::stamp()`: one line of grey text along the bottom or the top of every page, by an incremental update
  that leaves the original bytes as they are; the same PDF and the same mark give the same bytes.
- The line is a pagination artifact, left out by screen readers; it follows the crop box and the page's rotation, and
  adds to the contents and the resources of each page without removing any.
- The mark in the document information, under `/Watermark`, in UTF-16, and the font in Windows-1252 on the page.
- `Mark::of()` and `Mark::forBuyer()`: 1 to 200 characters of UTF-8, white space collapsed, no control character.
- `Edge`, and the size (5 to 12 points), the margin (0 to 144 points) and the grey (0 to 1) of `Watermarker`.
- A parser in plain PHP of classic cross-reference tables, cross-reference streams with PNG predictors, hybrid files
  and object streams, bounded in depth, size, sections and pages; `UnreadablePdf` for an encrypted, damaged or empty
  file, encrypted as soon as the trailer of any of its updates names `/Encrypt`.
- `Watermarker::check()`: the same refusals as `stamp()`, for a PDF checked as it is uploaded.
- The fuzz target `pdf-stamp`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
