# Codes

## Check digits

`CheckDigit::gs1()` computes the GS1 check digit of the digits of any GS1 key written without it — GTIN, SSCC, GLN —
from the right, weights 3 and 1 in turn; `CheckDigit::isValidGs1()` checks a key that ends with it. `CheckDigit::isbn10()`
computes the check character of an ISBN-10, `X` for ten.

## GTINs

A `Gtin` is read from 8, 12, 13 or 14 digits, its check digit included, and normalised to its fourteen digits,
`$value`, the form a catalogue stores and two codes are compared by. The text as it was read stays in `$scanned`, and
`$length` says which GTIN it was read as.

```php
use Phil\Barcode\Gtin;

$short = Gtin::fromUpcE('04252614');     // the UPC-E of a small package
$long = Gtin::fromString('042100005264'); // the UPC-A of the same article

$short->equals($long);  // true
$short->scanned;        // "04252614"
$long->toUpcE();        // "04252614"
Gtin::complete('400638133393')->scanned; // "4006381333931"
```

`toEan13()`, `toUpcA()`, `toUpcE()` and `toEan8()` give the other forms of the same number, or null when it has none: a
GTIN-14 whose indicator digit is not zero has no EAN-13, a UPC-A whose zeros fall elsewhere has no UPC-E, and only a
GTIN read as an EAN-8 is one. `isRestrictedCirculation()` says whether the number is kept for use inside a company or a
store — prefixes 02 and 20 to 29 of an EAN-13, number system 2 of a UPC-A, an EAN-8 starting with 0 or 2 — where a
store writes its own prices and weights; see [Store codes](store-codes.md).

## UPC-E and UPC-A

`UpcE::expand()` gives the UPC-A of a UPC-E: the number system, 0 or 1, six digits whose sixth says where the zeros
go, and the check digit of the UPC-A. `UpcE::compress()` gives the UPC-E of a UPC-A, or null when its zeros cannot be
suppressed; `UpcE::complete()` adds the check digit to seven digits. A UPC-E written the long way, whose digits could
have been suppressed differently, expands to its UPC-A and compresses back to the short form.

## ISBNs

`Isbn::fromString()` reads an ISBN-10 or an ISBN-13, written with or without hyphens, spaces and an `ISBN`,
`ISBN-10` or `ISBN-13` label. The text entered stays in `$entered`; the thirteen digits printed in the EAN-13 under
it are `$isbn13`; `$isbn10` is the ISBN-10, null for a 979 ISBN, which has none. An ISBN-10 loses its own check
character on the way, the EAN-13 computing another: `checkDigitChanged()` says so, for a notice that shows both and
explains why the last character differs.

```php
use Phil\Barcode\Isbn;

$isbn = Isbn::fromString('0-306-40615-2');
$isbn->isbn13;              // "9780306406157"
$isbn->checkDigitChanged(); // true
$isbn->toGtin()->value;     // "09780306406157"
```

To validate an ISBN in a form, Symfony's `Isbn` constraint is the one to use.

## Symbologies

`Barcode::of()` builds the code of a `Symbology` for the data given, ready for a renderer: its modules, its guard
bars and its legend, each piece placed in modules.

| Symbology | Data | Legend |
|---|---|---|
| `Ean13` | 12 or 13 digits | the first digit outside on the left, then two groups of six |
| `Ean8` | 7 or 8 digits | two groups of four |
| `UpcA` | 11 or 12 digits | the first and last digits outside, two groups of five |
| `UpcE` | 8 digits, 7 without the check digit, or the UPC-A it suppresses the zeros of | the number system and the check digit outside |
| `Isbn10`, `Isbn13` | an ISBN as written | the EAN-13 digits, and `ISBN` with the ISBN-10 entered, or the ISBN-13, over the bars |
| `Code128` | 1 to 128 characters of ASCII | the text, its control characters as spaces |
| `Gs1128` | a GS1 legend or data, 48 data characters at most | the legend, `(01)…(10)…` |

A UPC-E is read by its length: seven characters are a UPC-E without its check digit, twelve the UPC-A it stands for,
any other length the eight digits of a UPC-E; each is refused with the message of its own form.

A Code 128 is written in the code sets that give the fewest symbols: each position is weighed in sets A, B and C from
the end of the data, so that a run of digits goes to set C, a lone character of the other set takes a shift, and a
switch is made only where it saves a symbol. The cost is linear in the data. A GS1-128 is a Code 128 that starts with
FNC1 and writes FNC1 for each group separator of its data.

`Barcode::text()` gives the legend in one line and `Barcode::description()` what a screen reader announces:
`EAN-13 4006381333931`, or `ISBN 0306406152` for a book.

Every failure is an `Exception\InvalidBarcode` — wrong length, wrong check digit, character out of the symbology —
whose message quotes at most 64 characters of the input, its control characters escaped.
