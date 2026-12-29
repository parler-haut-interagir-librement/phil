# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/paged-media-weasyprint` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- Requires `phil/paged-media-bundle` 0.4, the minor version released with it, and no earlier one.

## 0.1.3-alpha - 2026-12-22

### Changed

- Requires `phil/paged-media-bundle` 0.3, the minor version published on 2026-12-18, and no earlier one.

## 0.1.2-alpha - 2026-12-16

### Security

- Requires `phil/paged-media-bundle` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/paged-media-bundle` 0.1.2-alpha, which writes a job unreadable by the other users of the machine from
  its first byte, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.0-alpha - 2026-11-13

### Added

- `WeasyPrintEngine`: the `PrintEngine` of `phil/paged-media-bundle` on the `weasyprint` command, the document on its
  standard input and the PDF on its standard output, only `data:` addresses fetched, so that no remote image is
  read, a configurable timeout; the version of the command read and checked against WeasyPrint 70; registered under
  the port by one line of `services.yaml`.
- `PdfOptions` and `PdfVariant`: PDF/A, PDF/UA and PDF/X, the output intent (`srgb`, `device-cmyk` or the dashed
  name of a `@color-profile`, required for PDF/X), tags, form fields, the resolution and JPEG quality of images and
  their optimization, each a checked argument of the command.
- `LocalAssets`: the images, fonts and ICC profiles of one directory written into a document as `data:` addresses,
  references resolved inside the directory, extensions listed, a limit per file and per document.
- `WeasyPrintFailed`, with the exit code and the error output of the command.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
