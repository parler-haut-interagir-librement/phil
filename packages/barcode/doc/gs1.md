# GS1

## Elements and application identifiers

A GS1 element is an application identifier and its value: `(01)` and a GTIN, `(17)` and an expiry date, `(10)` and a
lot. `Gs1\Element` checks the value against its identifier's format, from the table of `Gs1\ApplicationIdentifiers`:

- its length, fixed or up to a maximum;
- its characters: digits, or the 82 characters GS1 allows — digits, letters of ASCII and `!"%&'()*+,-./:;<=>?_`;
- the leading digits of a value made of a number and a text, such as the currency of `(391n)` or the country of `(421)`;
- the GS1 check digit of the keys that carry one — SSCC, GTIN, GLN, GSIN, GSRN, and the leading key of a GDTI, a GRAI
  or an ITIP;
- the dates, `YYMMDD`, a day `00` standing for the month's last, and the date and time of `(7003)`.

The table holds the identifiers of trade items, logistic units, batches and dates, measures, amounts and prices,
locations and the company's internal identifiers 90 to 99. GS1 assigns them so that none starts another: a reader finds
an element's identifier by its first two, three or four digits. `Element::decimal()` writes the value of a measure, an
amount or a price with its decimal point, which the identifier's last digit gives: `(3103)001250` is `1.250` kg, and
`Element::currency()` gives the ISO 4217 code of `(391n)` and `(393n)`.

## Legends and data

`Gs1\ElementString` holds the elements of a code, in their order, each identifier once, 32 at most, in either of their
two forms:

- the **legend** people read under the bars, `(01)09506000134352(17)261231(10)ABC123`: `fromHumanReadable()` and
  `humanReadable()`. A value runs to the next bracketed identifier the package knows; a bracketed number it does not
  know stays in the value;
- the **data** a scanner sends: `fromData()` and `data()`. FNC1, sent as the group separator — byte 0x1D — ends each
  element of variable length that another follows; an element whose length GS1 fixes for its first two digits, such as
  `(01)`, `(17)` or `(3103)`, needs none. A leading symbology identifier such as `]C1` and a leading FNC1 are skipped.

`parse()` reads either: a text that starts with `(` is a legend. Both are bounded to 512 bytes.

```php
use Phil\Barcode\Gs1\ElementString;

$elements = ElementString::fromHumanReadable('(01)09506000134352(10)LOT7(17)261231');
$elements->data();       // "0109506000134352" . "10LOT7\x1D17261231"
$elements->get('17');    // "261231"
$elements->gtin()?->value;
```

`ElementString::legendMatches()` checks a printed legend against the data of the bars: the same elements with the same
values, in whatever order, so that a lot moved from the end to the middle still matches, and a legend that says another
lot does not.

`suspectedLostSeparators()` names the elements of variable length that may have swallowed the ones after them, their
FNC1 lost on the way — a scanner set to drop the group separator, data typed by hand: the end of the value reads as
elements the code lacks, and what remains is still a value of its identifier. It warns, it does not refuse: a batch
`ABC17261231` is valid, and only the person who scanned it knows whether a best-before date hides in it.

```php
$lost = ElementString::fromData('010950600013435210ABC17261231');

$lost->get('10');                       // "ABC17261231"
$lost->suspectedLostSeparators();       // ["10"]: show the code before using it
```

## Digital Links

A GS1 Digital Link carries GS1 elements in a web address that a QR code holds, as tills move to two-dimensional codes:

```text
https://id.gs1.org/01/09506000134352/10/LOT7?17=261231
```

`Gs1\DigitalLink::fromString()` reads it through phil/url, by the WHATWG URL Standard: an address whose host is an IP
address, or that carries a user name or a password, is refused. The GTIN is the first pair of path segments; its
qualifiers — `22`, `10`, `21` — are the next pairs; other elements are numeric keys of the query, and other keys are
the publisher's own. Segments of the publisher's own before the first primary key are skipped. The convenience names
`gtin`, `cpv`, `lot` and `ser` read as `01`, `22`, `10` and `21`. A GTIN of 8, 12 or 13 digits is padded to fourteen.
`DigitalLink::isDigitalLink()` says whether a text reads as one.
