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

The integration suite, under `tests/Integration`, runs the store of the access needs on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two participants who differ by case, accents or a
final space are never mixed.

## In an application

Set `store: memory` in the test environment to keep the information without a database, and name a test KMS such as
`Symfony\Component\KeyManagement\Test\InMemoryKms` in `access_needs.kms`.
