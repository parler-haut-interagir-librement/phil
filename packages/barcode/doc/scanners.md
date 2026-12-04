# Scanners

A handheld scanner set as a keyboard types each code it reads, often with a prefix before it and a carriage return
after it. `Scanner\ScannerInput` takes these off and reads the code:

```php
use Phil\Barcode\Scanner\ScannerInput;

$input = new ScannerInput(prefix: '', suffix: "\r", groupSeparator: '~');
$scan = $input->read("0109506000134352"."10LOT7~17261231\r");

$scan->symbology;          // Symbology::Gs1128
$scan->code;               // the data, the group separator in place of "~"
$scan->elements->get('10'); // "LOT7"
$scan->gtin->value;        // "09506000134352"
```

The prefix and the suffix are 16 bytes at most. A scanner that cannot type the group separator, byte 0x1D, types a
stand-in of one to four characters that are neither digits nor letters; it is made the group separator again.

## The symbology

When the scanner sends an AIM symbology identifier first, it says the symbology:

| Identifier | Read as |
|---|---|
| `]E0`, `]E3` | EAN-13, UPC-A sent as thirteen digits, UPC-E, or ISBN-13 |
| `]E4` | EAN-8 |
| `]C0`, `]C2`, `]C4` | Code 128 |
| `]C1` | GS1-128, its elements read |
| `]d2`, `]Q3`, `]e0`, `]J1` | GS1 data of a two-dimensional code or a DataBar, its elements read; the symbology is null |
| any other | a two-dimensional code, or another symbology: a Digital Link or GS1 elements are read, the symbology is null |

Digits announced as EAN/UPC whose check digit is wrong are refused. Without an identifier, the code itself says it:

- a web address — the code starts with `http`, in any case, before anything else is tried — that carries GS1
  elements is a GS1 Digital Link, read from a QR code; the symbology is null;
- a code that holds the group separator, or starts with a bracketed identifier, is GS1-128;
- thirteen digits are an EAN-13, an ISBN-13 when they start with 978, or 979 but not 9790, which numbers music;
- twelve digits are a UPC-A, ten — the last may be `X` — an ISBN-10, eight an EAN-8 when their check digit is an
  EAN-8's, else a UPC-E;
- any other text of ASCII is a Code 128, which carries no check digit of its own: digits whose check digit is wrong
  land there.

A `Scan` keeps the text as it arrived in `$raw`, the code in `$code`, the identifier in `$identifier`, and what the code
means: `$gtin`, `$isbn`, `$elements`. A UPC-E keeps its eight digits in `$gtin->scanned`. A text longer than 512 bytes,
empty once the prefix and suffix are off, or beyond ASCII is refused with `InvalidBarcode`.

To read the price or the weight of a store code, pass `$scan->gtin` to a `VariableMeasureReader`; see
[Store codes](store-codes.md).
