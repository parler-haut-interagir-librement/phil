# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Change the size, the margin or the grey of the line | Pass `size`, `margin` and `grey` to `Watermarker` |
| Put the line at the top of each page | Pass `Edge::Top` to `stamp()` |
| Write another text than `name · order` | Build the mark with `Mark::of()` |
| Stamp in a service of the application | Inject one `Watermarker`: it is immutable and keeps nothing between calls |

The classes are final; `Watermarker` takes no interface, since a PDF has one way to be read. The namespace
`Phil\PdfWatermark\Pdf` — the parser, the filters and the writer — is internal and may change at any version.

## What it does not do

- It does not update the XMP metadata of the document, only its information dictionary.
- It does not keep a PDF/A file conformant: the font is the standard Helvetica, not embedded.
- It does not stamp an encrypted PDF, even one that opens without a password.
- It does not draw an image, a diagonal text or a QR code: a line of text, along an edge.
