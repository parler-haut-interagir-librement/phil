# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the DBAL store runs on SQLite in memory, against
the same contract tests as the memory store; the services run over phil/poll-bundle in memory, with its policy
decorated, a mock clock and a lot drawn from a fixed seed; two writers at once are played by a store whose writes fail
on demand, and the bundle's configuration is loaded alone. The integration suite, under `tests/Integration`, builds a
container from the two bundles and runs an election from its announcement through its primary to its result. A fuzz
target reads the values a manager or a candidate types. In the monorepo, Infection holds the package at 100 % of covered
mutants.

## Testing code that runs elections

Set `store: memory` for both bundles in the test environment:

```yaml
# config/packages/test/phil_elections.yaml
phil_poll:
    store: memory
phil_elections:
    store: memory
    managers: ['test-manager']
    scrutineers: ['test-scrutineer']
```

```php
$clock = new MockClock('2027-01-01 00:00 UTC');
Clock::set($clock);
$election = static::getContainer()->get(Elections::class)->create('test-manager', 'forum', 'Moderators', 1, $schedule);
static::getContainer()->get(Elections::class)->announce('test-manager', $election->id());
$clock->modify('2027-01-04 00:00 UTC');
static::getContainer()->get(ElectionCycle::class)->advance($election->id());
```

The memory stores live as long as the container: each test that boots a new kernel starts with no election. The clock
is the service `phil_elections.clock`, taken from Symfony's global clock when the container first needs it: call
`Symfony\Component\Clock\Clock::set(new MockClock(...))` before the kernel boots, and move it to step through the
schedule.
