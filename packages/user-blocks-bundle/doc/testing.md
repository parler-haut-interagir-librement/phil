# Testing

## The bundle's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the store, the privacy module and the bundle
run on SQLite in memory. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the store and the privacy module on MySQL 8.4 and PostgreSQL 17:
instants in UTC, a save that changes nothing inside the application's transaction, keys apart by case and accent, the
binary collation on MySQL, a filter with accents, the three questions of the library, the purge, a member exported and
erased. Each test reads its server from `PHIL_TEST_MYSQL_URL` or `PHIL_TEST_POSTGRESQL_URL` and is skipped without it;
in the monorepo, `phil-dev services up` starts both servers and `phil-dev services test` runs the suite against them.

`tests/Benchmark/UserBlocksBundleBench.php` measures a mention, a notification to 1,000 recipients and a member's page
over the Doctrine store ([Storage](storage.md#speed)).

## Testing code that asks UserBlocks

Use the `memory` store in the test environment, and take measures through the service itself:

```yaml
# config/packages/test/phil_user_blocks.yaml
phil_user_blocks:
    store: memory
```

```php
$blocks = static::getContainer()->get(Phil\UserBlocks\UserBlocks::class);
$blocks->block('member-1', 'member-2');

// then check that member-2 cannot reply to member-1
```

Outside a kernel, build `new UserBlocks(new InMemoryUserBlocksStore(), new MockClock())` from phil/user-blocks and
symfony/clock: a `MockClock` moved forward ends the measures that end.
