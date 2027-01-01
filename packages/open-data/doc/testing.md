# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks the form of the datasets,
fields and cells at their edges, the order of the checks of a publication, the suppression of small counts and the
complementary suppression on tables of one and two dimensions, the versions withdrawn once the threshold has risen, the
withdrawal by the review of each status of the register, the CSV written and neutralised, and the Data Package, DCAT
and schema.org descriptions. In the monorepo, Infection holds the package at 100 % of covered mutants.

The package writes cells it did not choose to a file other programs open. Its fuzz target, `open-data-csv`, checks
that any bytes given as a text, integer, number or date cell are refused by the field, or written to a CSV file that
reads back as given, a would-be formula behind an apostrophe:

```sh
vendor/bin/phil-dev fuzz open-data-csv
```

## Testing code that publishes open data

Use `InMemoryVersionStore` and `InMemoryAnonymizationStatuses`, set the status of a line with `set()`, and pass every
moment explicitly: no method reads the clock.
