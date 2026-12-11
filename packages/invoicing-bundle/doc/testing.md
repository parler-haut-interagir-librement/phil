# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the clock is Symfony's `MockClock`,
the invoices are kept in memory or by Doctrine DBAL on SQLite in memory, and one contract holds both repositories to the
same behaviour. In the monorepo, Infection holds the package at 100 % of covered mutants.

## Fuzzing

The fuzz target `invoicing-document` reads any bytes as the JSON of a stored invoice: refused with `InvalidInvoice`
alone, or read as an invoice that writes itself back the same and never owes less than nothing. Its seeds live in
`tests/Fuzz/corpus/invoicing-document`.

```sh
vendor/bin/phil-dev fuzz invoicing-document
```
