# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/pdf-watermark` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
