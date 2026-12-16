# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: both stores, on SQLite in
memory and in PHP memory, the Twig functions on the real templates and catalogs, the offer's form and its answer, the
configuration, the privacy requests and the recipe. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The functional suite, under `tests/Functional`, boots a small application with FrameworkBundle, DoctrineBundle,
SecurityBundle and TwigBundle: the table from the ORM's schema, a page that uses every function, and the offer
accepted and declined through its form, as a browser without JavaScript posts it.

A test that needs a real server reads its URL from an environment variable and is skipped without it:
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` run the store on MySQL 8.4 and PostgreSQL 17 — the booleans of
each driver, the first row written inside the application's transaction, identifiers apart by case and accent.

## Testing an application

Set `store: memory` in the test environment. A test that signs a member in sees the offer until it answers it; to
skip it, save a zone in the store first through `AccountTimeZoneStoreInterface`.
