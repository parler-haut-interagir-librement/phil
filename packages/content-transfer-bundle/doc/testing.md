# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the tables on SQLite in
memory, two imports of the same item at once, the pull through phil/safe-http on a mock client, the export, the
commands, the configuration and the recipe. In the monorepo, Infection holds the package at 100 % of covered mutants.

A test that needs a real server reads its URL from an environment variable and is skipped without it:
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` run the tables on MySQL 8.4 and PostgreSQL 17 — identifiers apart
by case, accent and trailing spaces, a package of several megabytes, a transfer imported then received again as updates.

## Testing an application

Set `store: memory` in the test environment. A target site in memory, the application's own fixture, receives a
package built by `Phil\ContentTransfer\Exporter` and `PackageJson::encode()` through `ContentTransfers::receive()`; a
pull is tested with a `SafeHttpClient` on Symfony's `MockHttpClient`, its host resolved to a public address by the
client's `resolve` argument.
