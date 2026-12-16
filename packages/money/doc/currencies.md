# Currencies

`Phil\Money\Currency` is an ISO 4217 alphabetic code that the Unicode CLDR data of `symfony/intl` knows.

```php
Currency::of('CAD');   // ok
Currency::of('XYZ');   // UnknownCurrency: the shape of a code, but no currency
Currency::of('cad');   // UnknownCurrency: codes are case-sensitive
```

**Known, not merely well formed.** A code that names nothing has no precision, name or symbol; refusing it at
the edge keeps every amount meaningful. A lowercase code is refused rather than corrected: it is the sign of input
that was never validated. Which currencies an application *accepts* is a narrower decision, made by its
configuration (`phil_money.currencies` with the bundle).

| Member | Contract |
|---|---|
| `static of(string $code): self` | The currency, or `UnknownCurrency`; the same instance for the same code |
| `static ofNumericCode(string $numericCode): self` | The currency of a three-digit ISO 4217 numeric code, or `InvalidCurrencyCode` or `UnknownCurrency`; the same instance as `of()` |
| `public string $code` | The three-letter code |
| `fractionDigits(): int` | Decimals an amount counts: 2 for `CAD`, 0 for `JPY`, 3 for `BHD`, 4 for `CLF` |
| `name(?string $locale = null): string` | `dollar canadien` in `fr`, `Canadian Dollar` in `en`; the default locale when none is given |
| `symbol(?string $locale = null): string` | `$` in `fr_CA`, `CA$` in `en` |
| `equals(self $other): bool` | Same code |
| `__toString(): string` | The code |

**One instance per code.** The first `of()` of a code looks it up in the CLDR data, which costs several
microseconds; every later call returns the same instance from a per-process map. An entity that keeps a code and
rebuilds its currency on each read pays an array access, not a lookup. Only known codes enter the map, so it never
holds more than the few hundred codes the CLDR knows. Compare currencies with `equals()` all the same: the shared
instance is a saving, not a contract to compare by identity.

## Numeric codes

A payment terminal or a bank file may write a currency by its ISO 4217 numeric code: `124` for the Canadian dollar.
`ofNumericCode()` reads it in two steps, so that a reader tells a garbled line from a currency it has yet to identify:

```php
Currency::ofNumericCode('124');   // CAD
Currency::ofNumericCode('008');   // ALL: the leading zeros are part of the code
Currency::ofNumericCode('12');    // InvalidCurrencyCode: not three digits
Currency::ofNumericCode('999');   // UnknownCurrency: three digits, but no currency
```

- The code is text: `8` and `0008` are refused, not padded. Keep the raw code beside the currency when the source
  must be shown as it was received.
- ISO gives a numeric code back to the successor of a currency it retires: `008` was the old lek `ALK` before the lek
  `ALL`. Such a code names the currency in use in some country today, as the CLDR data dates it. A code shared only by
  former currencies (`024`, the kwanza `AOK` then `AON`) names none, and is unknown. A former currency alone on its
  code is found, as `of()` finds it: `276` is the Deutsche Mark.
- The currency found is the instance `of()` keeps; the numeric code itself is looked up on each call.

The fraction digits are the CLDR's, which is what a person expects to read and type; a payment processor may
count some currencies differently (the Icelandic króna, for instance), and its adapter converts.
