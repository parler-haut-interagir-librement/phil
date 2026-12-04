# phil/barcode

**Print and read the barcodes of a shop: EAN, UPC, ISBN, Code 128 and GS1-128 as SVG for labels, scanner input read,
store codes carrying a price or a weight, GS1 elements checked.**

phil/barcode is a plain PHP library, with nothing to call over a network. It covers what a till, a stock room and a
label sheet need of linear codes:

- **check digits and GTINs**: the GS1 check digit of every key, a GTIN of 8, 12, 13 or 14 digits normalised to
  fourteen, the UPC-E of a label and the UPC-A of the same article found equal while each keeps the text read, an
  ISBN-10 printed as the EAN-13 of its ISBN-13 with the identifier entered kept;
- **GS1**: application identifiers read and written, of fixed or variable length, FNC1 where GS1 asks for it, the
  legend under the bars checked against the data, and a GS1 Digital Link — a GTIN in a web address read from a QR
  code — read through phil/url;
- **store codes**: the prices, weights, counts and discounts a scale or a markdown label writes in the codes of
  prefixes 02 and 20 to 29, read and written by the store's own layouts, in integers, never floats;
- **drawing**: SVG sized in millimetres, with its quiet zones, its legend and the guard bars of the EAN/UPC family;
  the label checked before printing — quiet zones, bar height, module width, size; PNG through GD when it is loaded;
- **scanner input**: what a handheld scanner types as a keyboard, its prefix, suffix and stand-in for the group
  separator taken off, the symbology read from its AIM identifier or from the code itself.

Code 128 chooses its code sets A, B and C on its own, for the shortest code. QR codes belong to phil/qr-code, which
this package does not duplicate; a GS1 Digital Link read from one is read here.

## Status

| Part | State |
|---|---|
| `CheckDigit`, `Gtin`, `UpcE`, `Isbn` | Implemented and tested |
| `Barcode`: EAN-13, EAN-8, UPC-A, UPC-E, ISBN-10, ISBN-13, Code 128, GS1-128 | Implemented and tested |
| `Gs1\ElementString`, `Gs1\Element`, `Gs1\ApplicationIdentifiers`, `Gs1\DigitalLink` | Implemented, tested and fuzzed |
| `VariableMeasure\VariableMeasureReader` and its layouts | Implemented and tested |
| `Render\SvgRenderer`, `Render\LabelFit`, `Render\PngRenderer` | Implemented and tested |
| `Scanner\ScannerInput` | Implemented and tested |
| Two-dimensional codes, DataBar, ITF-14, the EAN-2 and EAN-5 add-ons | Not part of the package |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Codes](doc/codes.md) | Check digits, GTINs, UPC-E and UPC-A, ISBNs, and the symbologies drawn. |
| [GS1](doc/gs1.md) | Application identifiers, legends and data, FNC1, Digital Links. |
| [Store codes](doc/store-codes.md) | Prices, weights and discounts written in the codes of prefixes 02 and 20 to 29. |
| [Rendering](doc/rendering.md) | SVG in millimetres, the label check before printing, PNG. |
| [Scanners](doc/scanners.md) | What a handheld scanner types, and how the symbology is read. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, its fuzz targets and its benchmark. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/barcode
```

```php
use Phil\Barcode\Barcode;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;

$svg = new SvgRenderer()->render(Barcode::of(Symbology::Ean13, '400638133393')); // the check digit is added

$scan = new ScannerInput()->read('04252614');
echo $scan->symbology->label(), ' ', $scan->gtin->value, ' ', $scan->gtin->scanned;
```

```text
UPC-E 00042100005264 04252614
```

## Requirements

PHP 8.5 or later and phil/url. The PNG renderer needs the GD extension, which the package only suggests.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
