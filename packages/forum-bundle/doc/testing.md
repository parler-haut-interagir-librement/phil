# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the Doctrine store runs on SQLite in memory,
against the same contract tests as the memory store, and the container is built from the bundle alone. In the
monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine store on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two members who differ by case, accents or a final
space are never mixed.

## Testing code that uses the forums

Set `store: memory` in the test environment:

```yaml
# config/packages/test/phil_forum.yaml
phil_forum:
    store: memory
    moderators: ['test-moderator']
```

```php
$forums = static::getContainer()->get(Forums::class);
$forums->create('general', 'General');
$thread = static::getContainer()->get(Threads::class)->start('member-1', 'general', 'Hello', null, 'Text.');
```

The memory store lives as long as the container: each test that boots a new kernel starts with no forum. The clock is
the service `phil_forum.clock`, taken from Symfony's global clock when the container first needs it: call
`Symfony\Component\Clock\Clock::set(new MockClock(...))` before the kernel boots, then move that mock clock for slow
mode, timers and archiving.
