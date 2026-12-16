# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the store on SQLite in
memory, the pages on the real templates, routes and catalogs with the library in memory, the configuration, the
expiry, the privacy requests and the recipe. In the monorepo, Infection holds the package at 100 % of covered mutants.

The functional suite, under `tests/Functional`, boots a small application with FrameworkBundle, DoctrineBundle,
SecurityBundle and TwigBundle: the table from the ORM's schema, an offer made and accepted through the forms, a forced
transfer, and a session that is not fresh sent to sign in again before an offer, then back to the page.

A test that needs a real server reads its URL from an environment variable and is skipped without it:
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` run the store on MySQL 8.4 and PostgreSQL 17 — instants, the
unique index inside a transaction, identifiers apart by case and accent, the library's whole round.

## Testing an application

Set `store: memory` in the test environment, and register `Phil\OwnershipTransfer\InMemoryOwnerRegistry` as the
owner registry: `own()` gives a resource its owner, `roleOf()` reads the role a former owner kept. A test that signs a
member in with `KernelBrowser::loginUser()` has no proof of a recent sign-in: it signs in through the firewall's form to
reach the page of a resource.
