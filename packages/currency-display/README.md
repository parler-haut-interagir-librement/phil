# phil/currency-display

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/currency-display/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/currency-display)

**Displays a price in the visitor's currency.**

phil/currency-display is a PHP library, with a Symfony bundle that puts it in templates.

A shop sells in its own currency; a visitor from elsewhere would rather know what a price is worth in theirs. This
library shows that price, marked as an approximation and dated by the rate it was converted at, beside the price the
sale is made at, which stays the only one charged. Selling in another currency is a channel of its own, with its own
prices: nothing here converts an order, a cart or a payment.

The rates come from a free official source behind a port — the Bank of Canada or the European Central Bank — asked
once a day through a cache. A rate is an exact ratio, never a float, and a conversion rounds once to the precision of
the target currency, with no "psychological" rounding to .99. When two dollars appear side by side, each one is
written with a symbol that names its country: `$CA` and `$ US` in Canadian French, `CA$` and `US$` in American
English.

In a Symfony application, the bundle words the indicative price in a sentence of the page's language with the Twig
filter `indicative_price` — "about US$15.01 at the Bank of Canada rate of Dec 8, 2026", or in French
`environ 15,01 $US au taux du 8 déc. 2026 de la Banque du Canada` — and offers the visitor a currency menu whose
choice a cookie keeps.

## Status

| Part | State |
|---|---|
| `ExchangeRate`: an exact ratio, its inverse, a chain through a reference currency, a conversion rounded once | Implemented |
| `ReferenceQuotes` and `ReferenceRates`: any pair crossed through the source's reference currency | Implemented |
| The Bank of Canada's daily rates (Valet), the last business day on or before the day asked | Implemented |
| The European Central Bank's reference rates (last 90 days) | Implemented |
| The European Central Bank's whole history, since 1999, from its ZIP archive | Implemented |
| Fixed rates set by the application | Implemented |
| A cache of one answer per day, an hour for today | Implemented |
| `IndicativePricing`: the indicative price, or nothing rather than a failing page | Implemented |
| `VisitorCurrency`: the visitor's choice, then their locale's region, then the sale's currency | Implemented |
| `IndicativePriceFormatter`: both amounts, the rate's date and its source, with unambiguous dollar symbols | Implemented |
| A Symfony bundle: configuration, cached source, `VisitorCurrency` and `IndicativePricing` services | Implemented |
| The Twig filter `indicative_price`, its sentences in English and French, replaceable | Implemented |
| The currency menu: a form without JavaScript, the choice kept in a cookie | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing the library or the bundle. |
| [Configuration](doc/configuration.md) | The bundle's options, the filter, the menu and their sentences. |
| [Usage](doc/usage.md) | Rates and sources, the indicative price, the visitor's currency and writing it for a locale. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/currency-display
```

```php
use Phil\CurrencyDisplay\{BankOfCanadaRateSource, DailyCachedRateSource, IndicativePriceFormatter};
use Phil\CurrencyDisplay\{IndicativePricing, ReferenceRates, VisitorCurrency};
use Phil\Money\{Currency, Money};

$source = new DailyCachedRateSource(new BankOfCanadaRateSource($httpClient), $cache, $clock, 'bank_of_canada');
$pricing = new IndicativePricing(new ReferenceRates($source), $clock);

$sale = Money::ofDecimal('19.99', Currency::of('CAD'));
$shown = new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR'))
    ->resolve($chosenCode, 'en_US', $sale->currency);                    // USD

$price = $pricing->of($sale, $shown);                                    // null in CAD, or without a rate
$text = new IndicativePriceFormatter()->format($price, 'en_US');
// $text->sale "CA$19.99", $text->indicative "US$15.01", $text->rateDate "Dec 8, 2026", $text->source "Bank of Canada"
```

In a Symfony application, with the bundle registered and the route of its menu imported:

```twig
<p>{{ product.price.toDecimal }} {{ product.price.currency }} <small>{{ product.price|indicative_price }}</small></p>
{{ include('@PhilCurrencyDisplay/menu.html.twig') }}
```

## Requirements

PHP 8.5 or later, with the `intl` extension, which writes the amounts and dates, the `dom` and `libxml` extensions,
which read the European Central Bank's XML, and the `zip` extension, which opens its history.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
