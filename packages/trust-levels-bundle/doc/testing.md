# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the Doctrine stores run on SQLite in memory,
the locks on symfony/lock's in-memory store, and the container is built from the bundle alone. It covers the export
and the erasure, the notices, and the Flex recipe. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The integration suite, under `tests/Integration`, runs the stores and the erasure on MySQL 8.4 and PostgreSQL 17 when
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` name them (`phil-dev services up`), and is skipped otherwise:
instants in UTC to the second, a save that changes nothing, keys that differ by case or accent kept apart — the
binary collation is checked on the server —, a pseudonym recorded twice inside the application's transaction, and a
member exported then erased twice. Its tables take the prefix `phil_trust_it_`.

```sh
eval "$(vendor/bin/phil-dev services env)"
vendor/bin/phpunit packages/trust-levels-bundle/tests/Integration
```

## Testing code that checks trust

Set `store: memory` in the test environment, and grant the level a test needs by hand:

```yaml
# config/packages/test/phil_trust_levels.yaml
phil_trust_levels:
    store: memory
    lock: { factory: ~ }
```

```php
static::getContainer()->get(Evaluations::class)->grant('member-7', 'regular', 'test', 'The test needs a trusted member');
```

The memory store lives as long as the container: each test that boots a new kernel starts with every member at the
entry level.
