# Usage

## Checking an upload

When the application receives a file, `FormatSniffer::sniff($fileName, $head)` gives its format from the extension of
its name, confirmed by its first bytes — `FormatSniffer::HEAD_LENGTH` of them, or the whole file when it is shorter. It
gives null when they disagree; the application then keeps the file without a preview.

| Format | The bytes that confirm it |
|---|---|
| PDF | A `%PDF-1.n` or `%PDF-2.n` header in the first 1024 bytes, where readers look for it |
| ODT | A ZIP archive whose first entry is `mimetype`, stored uncompressed with no extra field, holding exactly `application/vnd.oasis.opendocument.text`, as ODF 1.2 requires; an ODT template or master document is not an ODT |
| DOCX | A ZIP archive |

The check keeps a file from reaching the browser under a media type it does not have, such as HTML uploaded as
`slides.pdf`. It does not tell a sound file from a damaged one, nor scan it: that stays with the application.

## Describing a document

A `Document` holds the address the file is served at, its title, its format and, when known, its size in bytes.

- The address is an `http(s)` address or a path of the site, never `javascript:` or `data:`, and carries no fragment:
  the preview writes its own.
- The title names the viewer for screen readers and appears in the link; it is required.
- The size is shown beside the link, so a reader on a metered connection knows what opening it costs.

## Making and keeping the preview

`DocumentPreviews::preview($mediaId, $path, $format)` gives the preview of a file received under a media of the
application: its converted PDF when it is a DOCX or an ODT, its page count, and its first pages as images. It is made
once and kept with the media:

- its key is the media's identifier, the SHA-256 of the file and the thumbnail options, so a new version of the file,
  or other options, makes a new preview, and the same file is never converted twice;
- `kept($mediaId, $path)` gives the preview already kept, or null, without making one: what a page renders while a
  queue makes it;
- `forget($mediaId)` removes every preview of a media, to be called when the media is deleted.

Making a preview takes seconds: call `preview()` when the file is received, from a queue, never while a page is
rendered. It throws `PreviewFailed` when the file cannot be converted, drawn or kept; the page then shows the link
alone, as before.

`ThumbnailOptions` chooses the pages drawn: the first three by default, up to twenty, fewer when the document is
shorter, as PNG at 72 dpi — about 600 pixels wide for an A4 or Letter page — or as JPEG with a quality.

### Gotenberg

`GotenbergPreviewGenerator` works through the Gotenberg 9 client of `phil/paged-media`: LibreOffice converts a DOCX or
an ODT to PDF, the PDF's pages are counted, then the first ones drawn with the `render` stage. That is three requests
for a DOCX or an ODT and two for a PDF, which is drawn as it is: Gotenberg refuses to draw a page past the last, and the
count is only known after the conversion. `LibreOfficeOptions`, given to the generator, set the conversion: paper size,
orientation, pages.

### Where previews are kept

`FilesystemPreviewStore` keeps each preview in `<root>/<media>/<key>/`: `manifest.json`, `document.pdf` for a converted
document, and `page-1.png` and on. A preview is written to a directory of its own, then renamed into place in one step,
so a reader finds the whole preview or none, even while another worker makes the same one. `read($key, $name)` gives a
file's bytes and `pathOf($key, $name)` its path, for a streamed response; both read only the names the manifest holds.
`InMemoryPreviewStore` keeps them for the life of the process, for tests.

The media identifier names a directory: it is kept to letters, digits, `.`, `_` and `-`, starting with a letter or a
digit.

### The addresses of the preview

The application serves the preview's files at the addresses it chooses, behind the same access rules as the document
itself. `PreviewAssets::of($preview, $url)` turns a kept preview into what the page needs, from a closure that gives the
address of each file by its name; `PreviewAssets` may also be built by hand, from a `PageImage` for each of the first
pages, in order.

## The HTML

`DocumentPreviewRenderer::render($document, $page, $assets)` writes the preview; `$page`, 1 by default, is the page the
viewer opens at, and `$assets` the preview kept with the media, when there is one. Every text and address is escaped;
invalid UTF-8 is replaced by U+FFFD rather than dropped.

A PDF, or a DOCX or an ODT whose assets hold a converted PDF, gets a `figure`:

- an `object` of type `application/pdf`, named by the document's title with `aria-label`, at the PDF's address — the
  converted one for a DOCX or an ODT —, ending in `#page=n` past the first page (RFC 8118);
- inside it, what a browser without a PDF viewer shows instead — most phones: the page images, each named by its page
  and the document's title, with its width and height so the page does not move as they arrive, then a message;
- under it, in the `figcaption`, the link to the document itself, with its format and size, shown in every browser.

A DOCX or an ODT whose assets hold page images but no PDF gets the images and the link in a `figure`. One without
assets gets the paragraph of its link alone.

## PDF.js on demand

Given the address of PDF.js's worker, `new DocumentPreviewRenderer($labels, '/assets/pdf.worker.min.mjs')`, the figure
is wired to the Stimulus controller of the package, `phil--document-preview--pdf-viewer`, and the fallback of the
`object` holds a button, written `hidden`:

- where the browser shows PDFs itself (`navigator.pdfViewerEnabled`), the controller does nothing;
- elsewhere, it reveals the button; a click loads PDF.js, only then, and draws the pages in place of the images, from
  the opening page, fifty at most, each a `canvas` named like the images;
- when PDF.js fails, the images stay and the button comes back; without JavaScript, the button never shows.

The controller only draws the pages on a `canvas` and never turns on the scripts of a PDF. Keep `pdfjs-dist` at 6.2.108
or later: before it, PDF.js with those scripts on let a crafted PDF run code in the page (CVE-2026-16633).

The controller ships in `assets/` and declares `pdfjs-dist` in its importmap. The worker is the application's to serve,
as `pdfjs-dist/build/pdf.worker.min.mjs` of the same version; the page's Content-Security-Policy then needs
`worker-src` for its address, and `connect-src` for the PDF's.

## The words

`PreviewLabels` holds the text of the link, with `{title}` and `{details}` (the format, then the size when known), the
message of a browser without a viewer, the four units of a size, the decimal separator, the text alternative of a page
image, with `{page}` and `{title}`, and the text of the button that opens the scripted viewer. `PreviewLabels::english()`
is the default and `PreviewLabels::french()` the French one; an application gives its own for another language.

A size is written in SI units, as storage and networks count them: whole bytes below 1000, then kilo, mega or giga with
one decimal, rounded before the unit is chosen, so 999 950 bytes read 1.0 MB. A no-break space keeps the number with its
unit.

## The CSS it needs

The `object` has no height of its own. Give the viewer one that suits the documents of the page, for slides in 16:9
with room for the viewer's toolbar, and keep the page images and the pages PDF.js draws within it:

```css
.document-preview__viewer { display: block; inline-size: 100%; aspect-ratio: 4 / 3; border: 0; }
.document-preview__pages > * { display: block; max-inline-size: 100%; block-size: auto; }
```

Without PDF.js, the page needs no script, and no `style` attribute is written: a strict Content-Security-Policy allows
it as it is, as long as its `object-src` and `img-src` let the preview's addresses in.
