# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network; the stores of the `doctrine` kind run on SQLite
in memory. The functional suite, under `tests/Functional`, boots a small application — Doctrine on SQLite, Twig,
Symfony Security by HTTP Basic, a KMS in memory — and requests both pages in English and French. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## In an application

Set `store: memory` in the test environment to keep the information without a database, and name a test KMS such as
`Symfony\Component\KeyManagement\Test\InMemoryKms` in `access_needs.kms`.
