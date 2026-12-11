# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Write the preview in another language | Pass your own `PreviewLabels` to `DocumentPreviewRenderer`: the link's text with `{title}` and `{details}`, the message, four units, a decimal separator, the text of a page image with `{page}` and `{title}`, and the button's text |
| Convert or draw with another tool | Implement `Preview\PreviewGenerator`; give back a `GeneratedPreview` or throw `PreviewFailed` |
| Keep previews elsewhere, beside the media of a library | Implement `Preview\PreviewStore`; name the files with `StoredPreview::named()` and `StoredPreview::files()`, read only the names a preview holds, and keep a preview whole or not at all |
| Serve the preview's files | Give `PreviewAssets::of()` the closure that turns a file's name into its address |
| Set the conversion | Give `GotenbergPreviewGenerator` its `LibreOfficeOptions` |
| Choose the pages drawn | Give `DocumentPreviews` its `ThumbnailOptions` |
| Draw the document where the browser cannot | Give `DocumentPreviewRenderer` the address of PDF.js's worker and register the package's Stimulus controller |
| Size the viewer | Write CSS for the `document-preview` classes, as [Usage](usage.md) shows |
