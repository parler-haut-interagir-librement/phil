# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/currency-display` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Security

- The document type of the file of the European Central Bank written in UTF-16 or UTF-32 is refused too: it escaped
  the check, which looks for `<!DOCTYPE` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text.

## 0.1.3-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.2-alpha - 2026-12-18

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.

## 0.1.0-alpha - 2026-12-11

### Added

- `ExchangeRate`: a rate kept as an exact ratio, read from a decimal of at most 15 digits on either side of its point;
  its exact inverse, a chain through a middle currency, a conversion rounded once half away from zero to the
  precision of the target currency, and the rate written as a decimal.
- The `ExchangeRates` and `ReferenceRateSource` ports, `ReferenceQuotes` and `ReferenceRates`: any pair crossed
  through the reference currency of a source.
- `BankOfCanadaRateSource`: the Valet group `FX_RATES_DAILY`, the last business day on or before the day asked.
- `EuropeanCentralBankRateSource`: the reference rates of the last 90 days, read without a DTD nor network access.
- `EuropeanCentralBankHistoryRateSource`: every reference rate since 1999, from the ZIP archive of its CSV file,
  refused above 8 MiB, with more than one file or above 32 MiB inflated.
- `FixedRateSource`, for rates set by the application.
- `DailyCachedRateSource`: one answer per day in a cache pool, a week for a past day, an hour for today.
- `IndicativePricing` and `IndicativePrice`: the indicative price beside the sale price, or nothing.
- `VisitorCurrency`: the visitor's choice, then the region of their locale, then the sale's currency; `offers()` and
  `offered()` for a menu.
- `IndicativePriceFormatter` and `FormattedIndicativePrice`: both amounts, the rate's date and its source written
  with ICU, two dollars side by side each named by its country.
- `CurrencyDisplayException`, `InvalidRate`, `RateUnavailable` and `ConversionOutOfRange`.
- `PhilCurrencyDisplayBundle`: the source of the configuration (Bank of Canada, European Central Bank, its history or
  a service of the application) cached for the day, and the `ExchangeRates`, `IndicativePricing`, `VisitorCurrency`
  and `IndicativePriceFormatter` services; its Flex recipe.
- The Twig filter `indicative_price`: the indicative price in a sentence of the page's language, from the
  translations of the `phil_currency_display` domain, in English and French, which an application may replace.
- The currency menu: `currency_menu()`, the template `@PhilCurrencyDisplay/menu.html.twig` and
  `CurrencyChoiceController`, which keeps the choice a year in a cookie and goes back to a path of the site only.
- The fuzz targets `currency-display-rates`, `currency-display-sources` and `currency-display-return`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
