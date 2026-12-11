# Usage

## Rates

An `ExchangeRate` is how many units of one currency a unit of another is worth on a day, according to a source. It
is kept as an exact ratio: `1.3316` becomes 3329/2500, so that its inverse is exact and a chain of rates loses
nothing before the final rounding.

```php
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\Money\{Currency, Money};

$day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
$usdToCad = ExchangeRate::ofDecimal(Currency::of('USD'), Currency::of('CAD'), '1.3316', $day, 'Bank of Canada');

$cadToUsd = $usdToCad->inverse();                        // 2500/3329
$cadToUsd->convert(Money::ofDecimal('19.99', Currency::of('CAD')))->toDecimal(); // "15.01"
$cadToUsd->toDecimal(4);                                 // "0.7510"
```

A conversion rounds once, half away from zero, to the precision of the target currency: two decimals for the dollar,
none for the yen, three for the Bahraini dinar. A decimal rate counts at most 15 digits before and after its point; an
arithmetic that would leave the native integer throws `ConversionOutOfRange` rather than turning into a float.

`then()` chains two rates: CAD → EUR then EUR → USD gives CAD → USD. The chain is as old as its oldest rate.

## Sources

A source gives the rates it publishes for a day, each from its reference currency, as `ReferenceQuotes`.
`ReferenceRates` reads any pair from them, crossed through the reference.

| Source | Reference | What it reads |
|---|---|---|
| `BankOfCanadaRateSource` | CAD | The Valet group `FX_RATES_DAILY` over the ten days before the day asked: one request, the last business day on or before it. |
| `EuropeanCentralBankRateSource` | EUR | The file of the last 90 days; an older day is unavailable. |
| `EuropeanCentralBankHistoryRateSource` | EUR | The ZIP archive of every rate since 4 January 1999, for an older day. |
| `FixedRateSource` | any | The quotes the application gives it, for every day from the day they were observed. |

Both banks are free and need no key; each takes the Symfony HTTP client. A weekend or a holiday gives the last
business day's rates, with that day's date. A series of a currency the CLDR data does not know, or without a usable
value, is left out; an answer that cannot be read at all, or a server error, throws `RateUnavailable`.

The history of the European Central Bank is a CSV file in a ZIP archive of about 600 KiB: ask it for a day older than
90 days, such as the day of an old order, and the file of the last 90 days for today. The archive is refused when it
is larger than 8 MiB or holds anything but one file, and no more than 32 MiB of it is ever inflated; a currency marked
`N/A` on a day is left out of that day.

`DailyCachedRateSource` puts a cache pool in front of a source: the rates of a past day are kept a week, those of today
an hour, so that the rates a bank publishes in the afternoon replace the morning's answer. Its name tells sources
apart in the pool and holds only letters, digits, `_` and `.`.

```php
use Phil\CurrencyDisplay\{DailyCachedRateSource, EuropeanCentralBankRateSource, ReferenceRates};

$rates = new ReferenceRates(new DailyCachedRateSource(
    new EuropeanCentralBankRateSource($httpClient),
    $cachePool,                       // Symfony\Contracts\Cache\CacheInterface
    $clock,                           // Psr\Clock\ClockInterface
    'ecb',
));
$rates->rate(Currency::of('CAD'), Currency::of('USD'), $clock->now());
```

## The indicative price

`IndicativePricing` gives the indicative price of a sale price in the visitor's currency, at today's rate. It gives
`null` — and the page shows the sale price alone — when the currencies are the same, when no rate is known, or when
the conversion leaves the native integer.

```php
use Phil\CurrencyDisplay\IndicativePricing;

$pricing = new IndicativePricing($rates, $clock);
$price = $pricing->of(Money::ofDecimal('19.99', Currency::of('CAD')), Currency::of('USD'));

$price?->sale;        // 19.99 CAD, the only price charged
$price?->indicative;  // 15.01 USD
$price?->rate;        // with its date and source
```

## The visitor's currency

`VisitorCurrency` holds the currencies the application offers to show — those its source quotes, at most — and picks
one: the visitor's own choice if it is offered, then the currency of their locale's region (`en_US` gives USD,
`fr-FR` EUR), then the sale's currency. A locale without a region, or one that is not a well-formed locale, names no
currency.

```php
use Phil\CurrencyDisplay\VisitorCurrency;

$visitor = new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR'));
$visitor->resolve($cookieValue, $request->getPreferredLanguage(), Currency::of('CAD'));
```

## Writing it for a locale

`IndicativePriceFormatter` writes both amounts, the date of the rate and its source with ICU, as parts the template
words itself: "about US$15.01, at the Bank of Canada rate of Dec 8, 2026".

When the two currencies' symbols share their sign — `$` and `$ US` in `fr_CA` — each one is written with a symbol that
names its country: the locale's own when it does, else the one of the locale's language (`$CA` in French), else the
international English one (`US$`), else the ISO code.

| Locale | Sale | Indicative |
|---|---|---|
| `fr_CA` | 19,99 $CA | 15,01 $ US |
| `en_US` | CA$19.99 | US$15.01 |
| `de_DE` | 19,99 CA$ | 15,01 US$ |
| `fr_CA`, a euro beside a dollar | 19,99 $ | 13,68 € |

## In a template

With the bundle, the filter `indicative_price` gives the sentence of the indicative price in the page's language, or an
empty string when there is none to show; `|indicative_price('EUR')` asks a currency rather than the visitor's.

```twig
<p class="price">{{ product.price.toDecimal }} {{ product.price.currency }}</p>
<p class="indicative">{{ product.price|indicative_price }}</p>
```

| Language | Sentence |
|---|---|
| English | `about US$15.01 at the Bank of Canada rate of Dec 8, 2026` |
| French | `environ 15,01 $US au taux du 8 déc. 2026 de la Banque du Canada` |

The visitor's currency is their choice in the menu, read from its cookie, then the region of the first language their
browser asks for (`Accept-Language`), then the sale's currency.

`{{ include('@PhilCurrencyDisplay/menu.html.twig') }}` writes the currency menu: a form that posts the choice to the
route `phil_currency_display_choose` and comes back to the page, without JavaScript. `currency_menu()` gives its data to
a template of the application: `currencies`, the name of each offered currency in the page's language by code, and
`selected`, the code the visitor sees. The menu changes nothing but the indicative prices: the cart, the order and the
payment stay in the sale's currency.
