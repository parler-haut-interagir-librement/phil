# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the Doctrine store runs on SQLite in memory,
against the same contract tests as the memory store; the services run over a store that hands out copies, so that a
change not saved is lost as it would be in a database; a consultation runs from its opening to its result on
phil/poll-bundle in memory; and the container is built from the bundle alone. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine store on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two members who differ by case, accents or a final
space are never mixed.

## Testing code that uses the ideas

Set `store: memory` in the test environment:

```yaml
# config/packages/test/phil_ideas.yaml
phil_ideas:
    store: memory
    moderators: ['test-moderator']
```

```php
$ideas = static::getContainer()->get(Ideas::class);
$idea = $ideas->submit('member-1', 'product', 'A dark theme for the editor', 'Text.');
static::getContainer()->get(Supports::class)->support('member-2', $idea->id());
```

The memory store lives as long as the container: each test that boots a new kernel starts with no idea. The clock is
the service `phil_ideas.clock`, taken from Symfony's global clock when the container first needs it: call
`Symfony\Component\Clock\Clock::set(new MockClock(...))` before the kernel boots, then move that mock clock for the
Hot keys and the closing of the consultations.
