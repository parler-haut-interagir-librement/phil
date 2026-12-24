# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the Doctrine store runs on SQLite in
memory. The same contract runs against the memory store and the Doctrine store. In the monorepo, Infection holds the
package at 100 % of covered mutants.

## In an application's tests

Set `store: memory` in the test environment: the exchanges then live in memory for the length of the process.
