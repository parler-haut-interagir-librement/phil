# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the Doctrine store runs on SQLite in memory,
against the same contract tests as the memory store; the services run over the idea box of phil/ideas-bundle in
memory, and over a roadmap store that hands out copies, so that a change not saved is lost as it would be in a
database; two editors linking at once are played by a store that links first for the other; and the container is built
from the bundle alone. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine storage on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case or accents are
never mixed.

## Testing code that uses the roadmap

Set `store: memory` for both bundles in the test environment:

```yaml
# config/packages/test/phil_roadmap.yaml
phil_ideas:
    store: memory
phil_roadmap:
    store: memory
    editors: ['test-editor']
```

```php
$item = static::getContainer()->get(Roadmap::class)->plan('test-editor', 'product', 'Dark mode');
static::getContainer()->get(Links::class)->link('test-editor', $item->id(), $idea->id());
```

The memory stores live as long as the container: each test that boots a new kernel starts with an empty roadmap. The
clock is the service `phil_roadmap.clock`, taken from Symfony's global clock when the container first needs it: call
`Symfony\Component\Clock\Clock::set(new MockClock(...))` before the kernel boots.
