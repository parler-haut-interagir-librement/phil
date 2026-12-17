# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the store on SQLite in
memory, the reads on a mock HTTP client behind phil/safe-http and a resolver of the test, the pages on the real
templates, routes and catalogs with the library in memory, the configuration, the rechecks and their grace, the privacy
requests and the recipe. In the monorepo, Infection holds the package at 100 % of covered mutants.

The functional suite, under `tests/Functional`, boots a small application with FrameworkBundle, DoctrineBundle,
SecurityBundle and TwigBundle: the tables from the ORM's schema, an account declared automated then taken off, a domain
proven by its record, a private address never read, a mark granted by a verifier and refused to another member, a
member without a recent sign-in sent to sign in again. Its environment `integrations` adds phil/well-known-bundle and
phil/organizations-bundle: the proof file served, the application's own `_marks.html.twig` showing an organization by
its name. The store is also raced in the unit suite, a DBAL middleware taking places between its read and its insert.

A test that needs a real server reads its URL from an environment variable and is skipped without it:
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` run the store on MySQL 8.4 and PostgreSQL 17 — instants, the
unique index inside a transaction, identifiers apart by case and accent, the longest claim, fifty standing marks a
subject, the purge of the expired challenges, the library's whole round.

## Testing an application

Set `store: memory` in the test environment, and give `dns.resolver` a service of the test that answers the records it
was given. The reads go through the application's `http_client`: a `MockHttpClient` in its place answers the pages, but
phil/safe-http still resolves the host first, so the test uses a host the system resolves, or a public IP.
