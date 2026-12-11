# Configuration

The options of the bundle, under `phil_currency_display`, with their defaults:

```yaml
phil_currency_display:
    enabled: true
    source: bank_of_canada
    source_service: null
    offered: [CAD, USD, EUR]
    cache_pool: cache.app
    http_client: http_client
    cookie: phil_currency
```

| Option | Default | What it sets |
|---|---|---|
| `enabled` | `true` | Whether the bundle registers its services. |
| `source` | `bank_of_canada` | The central bank of the rates: `bank_of_canada`, `european_central_bank` (the last 90 days) or `european_central_bank_history` (every day since 1999). |
| `source_service` | `null` | The id of a service implementing `ReferenceRateSource`, such as a `FixedRateSource`, used in place of the bank. |
| `offered` | `[CAD, USD, EUR]` | The ISO 4217 codes of the currencies of the menu, the first one selected when nothing is known of the visitor. At least one, each known to the CLDR data. |
| `cache_pool` | `cache.app` | The cache pool that keeps the answers of the source for the day: an hour for today, a week for a past day. |
| `http_client` | `http_client` | The HTTP client that asks the bank. |
| `cookie` | `phil_currency` | The name of the cookie that keeps the visitor's choice a year: 1 to 64 letters, digits, `_` or `-`. |

Offer only currencies the source quotes: an offered currency without a rate shows the sale price alone.

## Services

| Service | Public | Role |
|---|---|---|
| `Phil\CurrencyDisplay\ExchangeRates` | yes | The rates of the source, cached for the day, any pair crossed through its reference. |
| `Phil\CurrencyDisplay\IndicativePricing` | yes | The indicative price of a sale price, or `null`. |
| `Phil\CurrencyDisplay\VisitorCurrency` | yes | The offered currencies, and the one to show a visitor. |
| `Phil\CurrencyDisplay\IndicativePriceFormatter` | yes | Both amounts, the date and the source written for a locale. |
| `Phil\CurrencyDisplay\Http\CurrencyChoiceController` | yes | The answer of the menu, at the route `phil_currency_display_choose`. |

## The sentences

The filter's sentences are the translations of the `phil_currency_display` domain, in English and French in the
package. An application rewords one, or adds a language, with its own file of the same keys, such as
`translations/phil_currency_display.fr.yaml`:

| Key | Placeholders | English |
|---|---|---|
| `phil_currency_display.indicative.bank_of_canada` | `%indicative%`, `%date%`, `%sale%` | about %indicative% at the Bank of Canada rate of %date% |
| `phil_currency_display.indicative.european_central_bank` | `%indicative%`, `%date%`, `%sale%` | about %indicative% at the European Central Bank rate of %date% |
| `phil_currency_display.indicative.other` | `%indicative%`, `%date%`, `%sale%`, `%source%` | about %indicative% at the %source% rate of %date% |
| `phil_currency_display.menu.label` | | Currency |
| `phil_currency_display.menu.submit` | | Show prices |

`other` words the rates of a source the package does not name, such as a `FixedRateSource` of the application: its
`%source%` is the name its quotes carry.

## The menu

The menu posts `currency` and `return`, the page to go back to, to its route. An offered currency is kept in the
cookie a year, `HttpOnly`, `SameSite=Lax`, and `Secure` over HTTPS; any other value removes the cookie. The visitor goes
back to `return` when it is a path of the site, to `/` otherwise: an address of another site, `//host` or `/\host`, or
a path holding a control character, is never followed. The form carries no CSRF token: a forged one changes a display
preference at most.
