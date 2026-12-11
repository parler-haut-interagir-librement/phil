# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the answers of both banks are
replayed from the files of `tests/Fixture` through Symfony's `MockHttpClient`. The functional suite, under
`tests/Functional`, boots a small application with FrameworkBundle and TwigBundle, renders a product page with the
filter and the menu, and posts the menu's choice. In the monorepo, Infection holds the
package at 100 % of covered mutants.

Three fuzz targets live in `tests/Fuzz`:

- `currency-display-rates` reads any bytes as a rate, a visitor's choice and a locale, and verifies that a rate is
  refused or kept as a positive exact ratio, that its inverse undoes it, and that the visitor is shown an offered
  currency or the sale's;
- `currency-display-sources` reads any bytes as the answer of either bank, its XML, JSON or ZIP archive, and verifies
  that the source gives rates of positive ratios on or before the day asked, or `RateUnavailable`, never another
  error nor a warning;
- `currency-display-return` reads any bytes as the page to go back to after the menu, and verifies that it is kept
  only when a browser reads it as a path of the site.

## Testing code that shows indicative prices

Give `IndicativePricing` a `ReferenceRates` over a `FixedRateSource` and a `Symfony\Component\Clock\MockClock`: the
rates and the day are then those of the test.
