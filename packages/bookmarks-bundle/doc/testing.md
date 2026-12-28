# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the services over the memory store, the
Doctrine store on SQLite in memory, the command, and the container built from the configuration. Both stores pass the
same contract. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case, accents or a
final space are never mixed.

In the tests of an application, `store: memory` keeps the bookmarks in memory, without tables.

## The benchmark

`tests/Benchmark/BookmarksBundleBench.php` measures, over the Doctrine store on SQLite in memory with 10,000 bookmarks
of 100 members, a member's bookmarks among the 50 targets of a page of two types, and the first page of 50 of the
member's bookmarks.

```sh
composer bench -- --group=bookmarks-bundle
```
