# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/document-preview` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Security

- The scripted viewer asks for `pdfjs-dist` 6.2.108 at least, which fixes CVE-2026-16633 (GHSA-hq66-cqwq-w95j): a
  crafted PDF could run code in the page when the scripts of PDFs are on, which this viewer never does. Versions 5 are
  no longer accepted: the vulnerability is in the last ones, and no version 5 fixes it. **Update your importmap**, `php
  bin/console importmap:require 'pdfjs-dist@^6.2.108'`, and serve the worker of the same version. The option
  `isEvalSupported`, which PDF.js 6 no longer has, is gone.
- The documentation asks for Gotenberg 9.13.0 at least: before it, a crafted document could make the server call
  addresses of its choice. Update your server.

### Changed

- The development requirements take `phil/paged-media` 0.2, the minor version published on 2026-12-16, and no earlier
  one.

## 0.1.1-alpha - 2026-12-16

### Security

- `GotenbergPreviewGenerator` keeps the ZIP of page images Gotenberg sends in a file `tempnam()` creates readable by
  its owner only (mode 0600) before the first byte, whatever the umask and the version of `phil/paged-media`. Before,
  the copy in the system's temporary directory took the mode of the umask, and another local account could read the
  pages of a private document while they were unpacked.

## 0.1.0-alpha - 2026-12-11

### Added

- `Document`: the address a document is served at — only `http(s)` addresses and paths of the site, without a
  fragment —, its title, its `DocumentFormat` and its size; `InvalidDocument` for what cannot be previewed.
- `DocumentFormat`: PDF, DOCX and ODT, their media types and labels; only a PDF opens in the page as it is.
- `FormatSniffer`: the format of an upload when its first bytes agree with its name — a PDF header in the first 1024
  bytes, the uncompressed `mimetype` entry of an ODT, a ZIP archive for a DOCX —, or null.
- `DocumentPreviewRenderer`: a PDF, or the PDF a DOCX or an ODT was converted to, in the browser's viewer, an `object`
  named by its title, opened at a chosen page (`#page=`); where no viewer exists, the first pages as images, sized and
  named by their page, and a message; the link to the document itself under it in every browser; a document without a
  PDF as its link alone; every text escaped.
- `PreviewAssets` and `PageImage`: the addresses of a kept preview's PDF and page images, from a closure the application
  gives.
- PDF.js on demand: with the address of its worker, the renderer wires the figure to the Stimulus controller
  `phil--document-preview--pdf-viewer`, which, only where the browser has no PDF viewer, reveals a button that loads
  PDF.js and draws up to fifty pages in place of the images, with `isEvalSupported: false`.
- `Preview\DocumentPreviews`: the preview made once and kept with the media, under the media, the SHA-256 of the file
  and the thumbnail options; `kept()` without making one, `forget()` with the media; `PreviewFailed` when it cannot be
  made, kept or read.
- `Gotenberg\GotenbergPreviewGenerator`: a DOCX or an ODT converted to PDF by LibreOffice in Gotenberg 9, the pages
  counted, then the first ones drawn by the `render` stage, through the client of `phil/paged-media`, suggested.
- `Preview\ThumbnailOptions`: from 1 to 20 first pages, as PNG or JPEG, at a chosen resolution; `Preview\ImageSize`
  reads the size of a PNG or JPEG from its header.
- `Preview\FilesystemPreviewStore`, written whole or not at all and read only by the names its manifest holds, and
  `Preview\InMemoryPreviewStore`.
- `PreviewLabels`: the link's text, the message, the units of a size, the text of a page image and the button's, in
  English and in French or given by the application; sizes in SI units with one decimal.
- The fuzz targets `document-preview-format` and `document-preview-image-size`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
