# phil/pdf-watermark

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/pdf-watermark/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/pdf-watermark)

**Mark each sold PDF with its buyer's name and order, in plain PHP: one discreet line per page, silent to screen readers,
kept in the metadata.**

phil/pdf-watermark stamps a **mark** — the buyer's name and the order, `Zoé Côté · A-1042` — on every page of a PDF.
The mark is a deterrent, not a lock: it tells whoever opens a shared copy who bought it, and the file opens, prints and
copies as before.

- **An incremental update**: the original bytes stay as they are; the update adds one line of grey text along the
  bottom or the top edge of each page, and the same text in the document information, under `/Watermark`. The same PDF
  and the same mark always give the same bytes, so the result can be cached.
- **Accessible**: the line is a pagination artifact (`/Artifact <</Type /Pagination /Subtype /Watermark>>`), which
  screen readers and the tagged structure leave out; the text of the book is not touched, and its tags still apply.
- **Every page, as it is shown**: the line follows the crop box and the page's rotation (0, 90, 180 or 270 degrees),
  and adds to the page's contents and resources without removing any.
- **Plain PHP**: no external program, no extension but `ctype`, `mbstring` and `zlib`. The parser reads classic
  and compressed cross-references, object streams and hybrid files, within bounds on depth, size, cross-reference
  entries and pages; an encrypted, damaged or empty PDF is refused with `UnreadablePdf`, never delivered unmarked.

The text is written in the standard Helvetica, in Windows-1252: a character it cannot show is printed `?` on the page,
and kept whole, in UTF-16, in the document information.

## Status

| Part | State |
|---|---|
| The mark, checked, and its two encodings | Implemented and tested |
| The stamp on every page, by incremental update, rotation and crop box included | Implemented, tested and fuzzed |
| The parser of classic and compressed cross-references and of object streams | Implemented, tested and fuzzed |
| XMP metadata and PDF/A files (the font is not embedded) | Not handled |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, a first stamp. |
| [Extension points](doc/extension-points.md) | What an application may set or replace, and when it is stable. |
| [Testing](doc/testing.md) | The tests, the fuzz target, testing code that stamps. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/pdf-watermark
```

```php
use Phil\PdfWatermark\Edge;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Watermarker;

$stamped = new Watermarker()->stamp($pdf, Mark::forBuyer('Zoé Côté', 'A-1042'));

// Larger, darker, at the top of each page.
$stamped = new Watermarker(size: 9, margin: 24.0, grey: 0.3)->stamp($pdf, Mark::of('Licensed to Zoé Côté'), Edge::Top);
```

## Requirements

PHP 8.5 or later with the extensions `ctype`, `mbstring` and `zlib`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
