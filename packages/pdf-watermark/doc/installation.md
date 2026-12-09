# Installation

```sh
composer require phil/pdf-watermark
```

The package needs PHP 8.5 or later with the extensions `ctype`, `mbstring` and `zlib`. It has no other
dependency: no external program, no binary to install.

## A first stamp

```php
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Watermarker;

$watermarker = new Watermarker();

try {
    $stamped = $watermarker->stamp(file_get_contents($path), Mark::forBuyer($buyerName, $orderNumber));
} catch (UnreadablePdf $exception) {
    // Encrypted, damaged or without a page: deliver nothing, and look at the file.
}
```

`stamp()` reads the whole PDF in memory and returns the whole stamped PDF. For the same PDF and the same mark it returns
the same bytes: cache the result under the mark and the file's version, and serve it again.

## The mark

`Mark::of()` takes 1 to 200 characters of UTF-8, collapses runs of white space and refuses a control character;
`Mark::forBuyer()` writes `name · order`. The page shows the mark in Windows-1252, the encoding of the standard
Helvetica: a character outside it, `ł` or a CJK character, prints as `?`. The document information keeps the whole mark
in UTF-16, under `/Watermark`.

## The line

By default the line is 7 points high, 18 points from the edge, in a grey of 0.45, at the bottom of each page.
`new Watermarker(size: 9, margin: 24.0, grey: 0.3)` changes them, within 5 to 12 points, 0 to 144 points and 0 to 1;
`Edge::Top` puts it at the top. It follows the page as it is shown: inside the crop box, else the media box, else a US
Letter page, and turned with the page's `/Rotate`.
