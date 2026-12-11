# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the payouts are built in the tests,
and the receipts are those of phil/commerce-bundle, issued from orders the tests place. In the monorepo, Infection
holds the package at 100 % of covered mutants.

## Fuzzing

The fuzz target `accounting-csv` writes an entry whose narration is any text the bundle takes as CSV, and reads it back
with a CSV reader: every row has its seven cells, the narration comes back as written, and no cell a spreadsheet would
run is left. Its seeds live in `tests/Fuzz/corpus/accounting-csv`.

```sh
vendor/bin/phil-dev fuzz accounting-csv
```
