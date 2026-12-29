# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the clock is Symfony's `MockClock`,
the invoices are kept in memory or by Doctrine DBAL on SQLite in memory, and one contract holds both repositories to the
same behaviour. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The tests on a server

`tests/Integration` makes two changes of one invoice at once, the second in a process of its own, on MySQL, PostgreSQL
and MariaDB. Each server is read from its variable, and its tests are skipped without it: `PHIL_TEST_MYSQL_URL`,
`PHIL_TEST_POSTGRESQL_URL` and `PHIL_TEST_MARIADB_URL`. They drop and create the table of the invoices: name a database
that holds nothing else.

```sh
PHIL_TEST_MYSQL_URL='mysql://user:password@127.0.0.1:3306/invoicing_test?serverVersion=8.4' vendor/bin/phpunit --no-configuration tests/Integration
```

## Fuzzing

The fuzz target `invoicing-document` reads any bytes as the JSON of a stored invoice: refused with `InvalidInvoice`
alone, or read as an invoice that writes itself back the same and never owes less than nothing. Its seeds live in
`tests/Fuzz/corpus/invoicing-document`.

```sh
vendor/bin/phil-dev fuzz invoicing-document
```
