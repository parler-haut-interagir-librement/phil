# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Document` | A document to preview: its address, its title, its format and its size. |
| `DocumentFormat` | PDF, DOCX or ODT: the media type of each, its label, and whether it opens in the page as it is. |
| `FormatSniffer` | The format of an uploaded file, when its first bytes agree with its name. |
| `DocumentPreviewRenderer` | Writes the HTML of a preview: the PDF viewer with the page images and the scripted viewer's button in its fallback, and the link under it; or the link alone. |
| `PreviewAssets` | What a kept preview adds to the page: the converted PDF's address and the page images. |
| `PageImage` | A page drawn as an image, at the address the application serves it, with its size. |
| `PreviewLabels` | The words of a preview and how a size is written, in English, in French, or the application's. |
| `Preview\DocumentPreviews` | A document's preview, made once by the generator and kept in the store; found, or forgotten with its media. |
| `Preview\PreviewGenerator` | Converts a document to PDF when it is not one, and draws its first pages. |
| `Preview\ThumbnailOptions` | Which first pages are drawn, at which resolution, as PNG or JPEG. |
| `Preview\ImageFormat` | PNG or JPEG: the media type and extension of each. |
| `Preview\ImageSize` | The format and size of a PNG or JPEG, read from its header. |
| `Preview\GeneratedPreview` | What the generator made: the page count, the converted PDF, the page images. |
| `Preview\RenderedPage` | A page image the generator drew, with its size. |
| `Preview\PreviewStore` | Where previews are kept with their media. |
| `Preview\FilesystemPreviewStore` | Previews kept on disk, one directory per media and key, written whole or not at all. |
| `Preview\InMemoryPreviewStore` | Previews kept for the life of the process. |
| `Preview\PreviewKey` | What a kept preview is found by: the media, the file's SHA-256, the options. |
| `Preview\StoredPreview` | A kept preview: its page count and the names of its files. |
| `Preview\Thumbnail` | A kept page image: its page, name, format and size. |
| `Gotenberg\GotenbergPreviewGenerator` | The generator on Gotenberg 9, through the client of `phil/paged-media`. |
| `InvalidDocument` | A document, a page, labels, options or a key that cannot be used as given. |
| `PreviewFailed` | A preview that could not be made, kept or read back. |

The Stimulus controller `phil--document-preview--pdf-viewer`, in `assets/src/pdf_viewer_controller.js`, loads PDF.js on
demand; `assets/src/viewer.js` holds what it decides without a DOM.
