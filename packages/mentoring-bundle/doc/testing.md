# Testing

| Area | What is covered |
|---|---|
| `Program`, `Profile`, `Mentorship`, `Meeting`, `Note` | Every value and its refusal, the bounds, the states and their changes, who reads a note |
| `Matcher` | The order by shared topics, load and identifier, each reason a mentor is left out, criteria left empty, the limit |
| `Mentoring` | Each method on repositories in memory: the locks and their order, each refusal, proposing twice, the capacity, the agreement, the follow-up, notes and who reads them, forgetting a person, the events and their order |
| Doctrine repositories | SQLite in memory: what is kept, moments stored and read in UTC in a process of another zone, each query's filters and order, the cascade of a program removed, the lock committed, rolled back, nested and reading the profile again |
| The bundle | Its services and options, their bounds, the mapping, the recipe, and a kernel on SQLite with a listener of the events |

Infection holds the bundle at 100 % of mutants killed.

```sh
vendor/bin/phpunit packages/mentoring-bundle/tests
```

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case, accents or a
final space are never mixed.

The other tests need no server: SQLite runs in memory.

## Benchmark

`tests/Benchmark/MatcherBench.php` ranks the 1,000 open mentors a suggestion reads at most, each with five topics and
two languages, for a mentee who seeks three topics: about 1.7 ms on a laptop.

```sh
composer bench
```
