# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network; the `doctrine` store is tested on SQLite in
memory, against the same contract as the `memory` store. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## The fuzz target

`trade-in-document` reads any input as a stored trade-in: it is refused with `InvalidTradeIn` alone, or read as a
trade-in that writes itself back the same and never pays less than it offered. Its corpus, one document per status, is
under `tests/Fuzz/corpus`.

```sh
composer fuzz -- trade-in-bundle
```
