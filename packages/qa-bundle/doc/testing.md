# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network. The repository tests run the same contract
against the memory store and against Doctrine on SQLite in memory. In the monorepo, Infection holds the package at
100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case, accents or a
final space are never mixed.

The benchmark, under `tests/Benchmark`, reads the page of a question holding the most answers it may, sorted by votes,
and the Hot listing of a section of 1,000 questions, over the memory store.

## Testing code that uses the bundle

Set `store: memory` in the test environment: the services then keep everything in memory, and nothing outlives the
process. Give the services a `Symfony\Component\Clock\MockClock` as `phil_qa.clock` to move time, for the Hot keys and
the reminders.

```yaml
# config/packages/test/phil_qa.yaml
phil_qa:
    store: memory
```
