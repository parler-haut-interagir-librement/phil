# Validation

The bundle's constraints live in `Phil\BarcodeBundle\Infrastructure\Validator\Attribute`. Each takes null and the
empty string as valid — add `NotBlank` to require a value — and a value that is neither a string nor `Stringable` is
refused with Symfony's `UnexpectedValueException`. Their messages are translated in French, in the `validators`
domain.

| Constraint | Checks | Options | Codes |
|---|---|---|---|
| `Gtin` | Digits of one of the lengths allowed, and their GS1 check digit; spaces and hyphens are not allowed | `lengths`, `[8, 12, 13, 14]` by default; `formatMessage`, `checksumMessage` | `INVALID_FORMAT_ERROR`, `CHECKSUM_FAILED_ERROR` |
| `Upc` | A UPC-A of twelve digits, or a UPC-E of eight of number system 0 or 1, and the check digit of the UPC-A | `allowUpcE`, `true` by default; `formatMessage`, `checksumMessage` | `INVALID_FORMAT_ERROR`, `CHECKSUM_FAILED_ERROR` |
| `Code128` | Characters of ASCII, as many as allowed | `maxLength`, from 1 to 128, 128 by default; `charactersMessage`, `lengthMessage` | `INVALID_CHARACTERS_ERROR`, `TOO_LONG_ERROR` |
| `Gs1` | A GS1 legend or data with the group separator, each identifier known and each value of its format, and the identifiers required present | `required`, such as `['01', '17']`; `message`, `missingMessage` | `INVALID_ERROR`, `MISSING_IDENTIFIER_ERROR` |

The violation of `Gs1` carries the library's `InvalidBarcode` as its cause, which says what is wrong. An ISBN is checked
with Symfony's own `Isbn` constraint.

```php
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Code128;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gs1;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gtin;
use Symfony\Component\Validator\Constraints\Isbn;

final class Product
{
    #[Gtin(lengths: [8, 12, 13])]
    public string $gtin = '';

    #[Code128(maxLength: 20)]
    public string $sku = '';

    #[Gs1(required: ['01', '10'])]
    public string $lotLabel = '';

    #[Isbn]
    public string $isbn = '';
}
```
