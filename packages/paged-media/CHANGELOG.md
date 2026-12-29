# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/paged-media` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- The documentation asks for Gotenberg 9.13.0 at least: before it, a crafted document could make the server call
  addresses of its choice. Update your server.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `Gotenberg\Result::saveTo()` replaces a file only once the result is whole. A transfer cut short left a truncated PDF
  in place of the former file, and a full disk did so without an error: the former file now stays as it was, nothing is
  left beside it, and `ServiceUnavailable` or `InvalidRequest` is thrown.

## 0.2.1-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.0-alpha - 2026-12-16

`Result::saveTo()` replaces the file at its path by a new one, readable by its owner
only.

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- `Result::saveTo()` creates the file readable and writable by its owner only (mode 0600) under a temporary name of its
  directory, then renames it to the path before its first byte: a file already at the path is replaced, a symbolic link
  there is no longer followed. Before, a new file was created with the mode of the umask, often readable by every
  local account, and a file in the system's temporary directory could be read by them while Gotenberg's answer was
  written to it. A file that cannot be created leaves nothing behind, in its directory or in the system's.
- Requires `symfony/mime` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/mime` `CVE-2026-149604` (high),
  `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.

## 0.1.3-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- The Gotenberg client writes its `multipart/form-data` requests with `symfony/mime`, now required, in place of its own
  encoder: each field now carries `Content-Type: text/plain; charset=utf-8` and every part
  `Content-Transfer-Encoding: 8bit`, which Gotenberg ignores, and the boundary is the one Symfony Mime draws. A file on
  disk is still read in chunks as the request is sent, never whole in memory.

## 0.1.2-alpha - 2026-12-01

### Changed

- The request's trace identifier of a `GotenbergFailure` is `$traceId`, the name of the third parameter of its
  constructor and of the last one of `GotenbergFailure::fromStatus()`: `$trace` declared again the private `$trace` of
  `Exception`, which holds the stack trace that `getTrace()` returns.

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Added

- `VaultCertificateSource::TIMEOUT` and `MAX_DURATION`, and its last two arguments, optional: how long the call to
  the vault may take, 5 and 10 seconds by default.

### Changed

- The development requirements ask for the latest minor of each dependency (`symfony/http-client-contracts` 3.8).

### Security

- `VaultCertificateSource` asked the vault without a timeout: a vault out of reach held a worker until
  `default_socket_timeout`, 60 seconds. The call waits 5 seconds at most for a byte and lasts 10 at most by default.

## 0.1.0-alpha - 2026-11-13

### Added

- `Document`, the native PDF writer: pages of any size, `text()`, `textRight()`, `line()`, `rectangle()`, `image()`,
  `wrap()`, compressed streams, and an information dictionary from `Metadata`; the same calls give the same bytes.
- Form fields in the native writer, placed by `Document::field()`: `TextField` (one line or multiline, a maximum
  length), `CheckBox`, `RadioGroup` of `RadioButton`s and `ChoiceField` (combo box, editable or not, or list box),
  each required or read-only, with a tooltip and its colours; each appearance drawn when it is placed, so that no
  reader generates one; `render(flattenForm: true)` draws them into their pages instead of keeping them fillable; a
  TrueType font a field types in is embedded whole while the form is interactive, and
  `TrueTypeFont::characters()` lists what a font prints; in PDF/A-2u, fields typing in a standard font are refused.
- Printed templates under `Template`, drawn from data on the native writer: `NameBadges` of `Badge`s,
  `AddressLabels`, `ProductLabels`, `ShelfLabels`, `GiftCards`, `DownloadCards` (one card per code), `Calendar` of
  `CalendarMonth`s (a month per page, weeks from the first day asked) and `LargePrint` of `LargePrintBlock`s (18
  points or more, headings kept with their text, page numbers); `LabelSheet`, with `letter30()`, `letter10()`,
  `letter6()`, `a4x21()`, `a4x8()`, `single()` and `of()`, and `TemplateFonts`; text made smaller to fit, then cut
  with an ellipsis.
- `PageSize`: `of()`, `ofMillimetres()`, `letter()`, `a4()`, `a5()`, `landscape()`.
- `Css\PageRule`, the `@page` rule of a paged-media engine from a `PageSize`, one to four margins, a bleed up to one
  inch and `PrinterMarks` (crop, cross or both), in points; the same rule gives the same text.
- `Color`: `gray()`, `rgb()`, `hex()`, `black()`.
- PDF/A-2u: `Conformance::PdfA2u` given to `Document` adds the XMP metadata, an sRGB output intent built by the library
  and the file identifier, and refuses the standard fonts, a character the font lacks and CMYK images.
- `StandardFont`: Helvetica and Helvetica Bold in Windows-1252, each with its own widths.
- `TrueTypeFont`: reading TrueType outlines, measuring, and embedding reduced to the glyphs used with their composite
  components, or whole when the font's licence forbids subsetting; a font whose licence forbids embedding is refused.
- `Image`: JPEG kept as it is, CMYK and inverted Adobe CMYK included; PNG kept compressed, or decoded into colour and
  alpha when it is transparent, at most `Image::MOST_TRANSPARENT_PIXELS` (36 million) pixels, inflated no further
  than its declared size.
- `Gotenberg\Gotenberg`, a Gotenberg 9 client on Symfony HttpClient: `pipe()` runs a list of stages on
  `/forms/pdf/pipe`, `run()` one stage on its own route, `convert()` the LibreOffice conversion, then the stages;
  `version()`; basic authentication and a timeout.
- `Files`, `InputFile` (from a path read in chunks, from memory, from a `Document`; `path()` tells which) and
  `Download`: uploads, ZIP archives and `downloadFrom`; the same file named twice is sent once, two files of the same
  name are refused. A download's address and a timestamp authority's are public ones, read by `phil/url`; Gotenberg's
  URL and a webhook's are service addresses of the application's network, read by the WHATWG URL parser, without
  credentials.
- `RequestOptions` (output file name, trace), `Webhook` and `WebhookEvent`, and `Result`, read whole or streamed to a
  file, with `Result::$residual` and `$rolledBack` from the remediation headers.
- The 28 stages under `Gotenberg\Stage`, each checking its options when it is built: merge, split, select, delete,
  insert, rotate, stamp-text, stamp-image, stamp-pdf, set-metadata, set-bookmarks, set-form, flatten-form,
  flatten-transparency, convert-colors, redact, autotag, attach, detach, optimize, encrypt, decrypt, remediate, sign,
  timestamp, render, extract-text and extract-attachments; `Pages` for page selections.
- `Pipeline`, which refuses before sending a list in an order Gotenberg refuses: `decrypt` first, the terminal stages
  last, `remediate`, `encrypt`, `sign` and `timestamp` once, the stages that may follow each, and the combinations
  Gotenberg forbids.
- `Profile` and `Remediate`: PDF/A-1a to PDF/A-4f, PDF/UA-1 and PDF/UA-2, Factur-X with its invoice XML and level, and
  the pairs of a PDF/A and a PDF/UA profile.
- Signing through ports: `CertificateSource` with `FileCertificateSource`, `InlineCertificateSource` and
  `VaultCertificateSource` (HashiCorp Vault or OpenBao, key/value version 2), and `TimestampAuthority` with
  `TimestampAuthorityUrl` for RFC 3161 timestamps; `Sign` with PAdES.
- `LibreOfficeOptions` with the conversion's native options, `nativePdfa`, `nativePdfua` and the watermarks among them,
  and the combinations it refuses.
- The read routes: `info()`, `metadata()`, `bookmarks()`, `attachments()`, `form()` and `validate()`, into `PdfInfo`,
  `DocumentInformation`, `Bookmark`, `Attachment`, `FormField` and `ValidationReport` with its `Violation`s.
- `PagedMediaException`, implemented by `InvalidDocument`, `InvalidFont` and `InvalidImage`; the client's exceptions
  under `GotenbergException`: `InvalidStage`, `InvalidPipeline` and `InvalidRequest` before sending; `RequestRefused`,
  `AccessDenied`, `RouteUnavailable`, `ServiceUnavailable`, `ConversionFailed` and `UnexpectedResponse` by status,
  retryable or not; `CertificateUnavailable`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
