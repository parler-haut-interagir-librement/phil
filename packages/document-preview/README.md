# phil/document-preview

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/document-preview/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/document-preview)

**In-page preview of a document (PDF, DOCX, ODT) without downloading it.**

phil/document-preview is a plain PHP library.

The slides of a talk, a rulebook or a letter are read in the page that presents them. A PDF opens in the browser's own
viewer, named by its title for screen readers, at the page the application chooses; the link to the file stays under
it, with its format and its size, for whoever wants the file. A DOCX or an ODT opens the same way once Gotenberg has
converted it to PDF.

Where the browser shows no PDF in a page, as on most phones, the first pages appear as images, and a button loads
PDF.js, only then, to draw the whole document in the page. The preview is made once, when the file is received, and
kept with the media under the digest of its file.

An uploaded file is shown under the media type of its format only when its first bytes agree with its name: a `.pdf`
that holds HTML, or a renamed archive, has no format and is not previewed.

## Status

| Part | State |
|---|---|
| A PDF in the browser's viewer, at a chosen page, with its link under it | Implemented |
| A DOCX or an ODT offered as a link, with its format and size, until it is converted | Implemented |
| The format of an upload, confirmed by its first bytes | Implemented |
| The words of the preview in English and in French, or the application's | Implemented |
| A DOCX or an ODT converted to PDF by Gotenberg | Implemented |
| Images of the first pages, for a preview without a viewer | Implemented |
| PDF.js loaded on demand, where the browser has no viewer | Implemented |
| The preview computed once and kept with the media | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Checking an upload, making and keeping a preview, and the HTML, CSS and script of the page. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/document-preview
```

```php
use Phil\DocumentPreview\{Document, DocumentFormat, DocumentPreviewRenderer, FormatSniffer, PreviewAssets, PreviewLabels};
use Phil\DocumentPreview\Gotenberg\GotenbergPreviewGenerator;
use Phil\DocumentPreview\Preview\{DocumentPreviews, FilesystemPreviewStore};
use Phil\PagedMedia\Gotenberg\Gotenberg;
use Symfony\Component\HttpClient\HttpClient;

// When the file is received: PDF, DOCX or ODT, or null when its first bytes do not agree with its name.
$format = FormatSniffer::sniff('rules.docx', $firstBytes);

// Then, from a queue: converted, its first pages drawn, kept with the media.
$previews = new DocumentPreviews(
    new GotenbergPreviewGenerator(new Gotenberg(HttpClient::create(), 'http://gotenberg:3000')),
    new FilesystemPreviewStore('/var/media/previews'),
);
$preview = $previews->preview('42', '/var/media/42/rules.docx', $format);

// In the page of the rulebook, opened at its third page.
$assets = PreviewAssets::of($preview, fn (string $name): string => '/media/42/preview/'.$name);
$rules = new Document('/media/42/rules.docx', 'Rules of the game', DocumentFormat::Docx, 48_000);
echo new DocumentPreviewRenderer(PreviewLabels::english(), '/assets/pdf.worker.min.mjs')->render($rules, page: 3, assets: $assets);
```

## Requirements

PHP 8.5 or later. The Gotenberg generator also needs `phil/paged-media`, `symfony/http-client`, `ext-zip` and a
Gotenberg 9.13 service; the scripted viewer needs `pdfjs-dist` 6.2.108 or later and Stimulus.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
