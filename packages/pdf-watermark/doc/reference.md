# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Watermarker` | Stamps a mark on every page of a PDF by an incremental update; its size, margin and grey are set at construction. `check()` refuses what `stamp()` would refuse, for a PDF checked as it is uploaded. |
| `Mark` | The text stamped, checked: `of()` and `forBuyer()`, `latin()` for the page and `utf16()` for the document information. |
| `Edge` | `Bottom` or `Top`: the edge of the page the line runs along. |
| `Exception\UnreadablePdf` | The bytes are not a PDF, are damaged or encrypted — by the trailer of any of their updates —, or have no page; a `RuntimeException`. |
| `Exception\InvalidMark` | A mark empty, too long, not UTF-8 or with a control character; an `InvalidArgumentException`. |

A size, a margin or a grey out of its bounds throws the standard `InvalidArgumentException` from the constructor of
`Watermarker`.

The namespace `Phil\PdfWatermark\Pdf` is internal: `Parser`, `Filters`, `Document` and `Writer` read and write the PDF,
and `Name`, `Reference`, `Dictionary`, `Stream` and `Page` are its values.
