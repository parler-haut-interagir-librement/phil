# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Barcode` | A code ready to draw, built by `of()` for a symbology and its data: modules, guard bars, legend placed in modules; `text()` and `description()`. |
| `Symbology` | The symbologies — EAN-13, EAN-8, UPC-A, UPC-E, ISBN-10, ISBN-13, Code 128, GS1-128 — with their quiet zones, least module width and least bar height. |
| `TextSpan` | A piece of a legend: its text, its centre in modules, over or under the bars. |
| `CheckDigit` | The GS1 check digit of a key, and the check character of an ISBN-10. |
| `Gtin` | A GTIN of 8, 12, 13 or 14 digits, normalised to fourteen, the text read kept; its other forms; restricted circulation. |
| `UpcE` | A UPC-E expanded to its UPC-A, a UPC-A compressed to its UPC-E, the check digit of seven digits. |
| `Isbn` | An ISBN-10 or ISBN-13 as entered, its ISBN-13 and ISBN-10, its GTIN, whether the check character changed. |
| `Gs1\ApplicationIdentifier` | An application identifier and the format of its value: length, characters, check digit, date, decimals. |
| `Gs1\ApplicationIdentifiers` | The table of known identifiers: `find()`, `at()`, `all()`. |
| `Gs1\ValueFormat` | What a value holds: digits, GS1 characters, a date, a date and time. |
| `Gs1\Element` | An identifier and its checked value; its legend, its decimal value, its currency. |
| `Gs1\ElementString` | The elements of a code, read from and written to a legend or data with FNC1; `legendMatches()`; `suspectedLostSeparators()`. |
| `Gs1\DigitalLink` | A GS1 Digital Link read from a web address: its URL, its elements, its GTIN. |
| `VariableMeasure\Layout` | Where a store writes a value in its own codes: prefixes, mask, kind, decimals. |
| `VariableMeasure\MeasureKind` | Price, weight, count or discount. |
| `VariableMeasure\VariableMeasure` | What a store code says: the item, the code to look it up by, the value in integers. |
| `VariableMeasure\VariableMeasureReader` | Reads store codes by their layouts, and writes them for labels. |
| `VariableMeasure\PriceCheckDigit` | The GS1 check digit of a price or weight of four or five digits. |
| `Render\RenderOptions` | Module width, bar height, quiet zones, legend and colours, in millimetres; the sizes they give a code. |
| `Render\SvgRenderer` | A code as an SVG sized in millimetres, accessible and escaped. |
| `Render\PngRenderer` | A code as a PNG through GD, at a resolution in dots per inch. |
| `Render\LabelFit` | The check of a code against a label before printing, and the size it takes. |
| `Render\FitProblem` | Why a code may not scan once printed. |
| `Scanner\ScannerInput` | Reads what a handheld scanner typed: prefix, suffix, stand-in for the group separator, symbology. |
| `Scanner\Scan` | What a scanner read: text, code, symbology, AIM identifier, GTIN, ISBN, GS1 elements. |
| `Exception\BarcodeException` | The interface of every exception of the package. |
| `Exception\InvalidBarcode` | A code that cannot be read or drawn; its message quotes the input, cut and escaped. |
| `Exception\InvalidOption` | An option out of its range. |
