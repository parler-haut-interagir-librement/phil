# Store codes

GS1 keeps the prefixes 02 and 20 to 29 of an EAN-13, and number system 2 of a UPC-A, for use inside a company or a
store. A scale writes the price or the weight of what it weighs in such a code; a markdown label writes a discount. Each
store, or its country's GS1 office, chooses where the digits go: a `VariableMeasure\Layout` says so by a mask that
names each digit of the code, left to right.

| Letter | Digit |
|---|---|
| `p` | the prefix, one of the layout's prefixes |
| `i` | the item reference, which the catalogue knows |
| `c` | the price check digit of a value of four or five digits, optional |
| `v` | the value |
| `k` | the code's own check digit, last |

The value is an integer at the layout's decimals — a price in cents at two, a weight in grams at three — never a
float. `VariableMeasure::decimal()` writes it with its decimal point, for a display or a decimal column.

```php
use Phil\Barcode\Gtin;
use Phil\Barcode\VariableMeasure\Layout;
use Phil\Barcode\VariableMeasure\MeasureKind;
use Phil\Barcode\VariableMeasure\VariableMeasureReader;

$reader = new VariableMeasureReader(
    new Layout('scale', ['2'], 'piiiiicvvvvk', MeasureKind::Price),            // a UPC-A from a scale
    new Layout('deli', ['20', '21'], 'ppiiiiivvvvvk', MeasureKind::Weight, 3), // an EAN-13, the weight in grams
    new Layout('markdown', ['29'], 'ppiiiiivvvvvk', MeasureKind::Discount),
);

$measure = $reader->read(Gtin::fromString('212345928752'));
$measure->itemReference;   // "12345"
$measure->value;           // 2875
$measure->decimal();       // "28.75"
$measure->lookup->scanned; // "212345000007": the code with its value set to zeros, as the catalogue stores it
```

The layouts are tried in their order; the first whose length and prefix match reads. A code that no layout matches is
an ordinary article: `read()` gives null. A layout with a price check digit refuses a value whose digit does not
match, with `InvalidBarcode`: the till catches a misread price even when the code's own check digit still matches. The
price check digit follows the GS1 weighting tables `2-`, `3`, `5+` and `5-`; `PriceCheckDigit::of()` computes it.

`write()` builds the code of an item and a value, for a label printer:

```php
$reader->write($layout, '12345', 2875)->scanned; // "212345928752"
```
