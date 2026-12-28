# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the editing of series and the reading are
played over the memory store, over a store that keeps copies, and over the Doctrine store on SQLite in memory, each
check reading again from the tables; the stores pass one contract; the container is built from the configuration and
compiled. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case, accents or a
final space are never mixed.

In the tests of an application, `store: memory` keeps the series in memory, without tables.

## The benchmark

`tests/Benchmark/SeriesBundleBench.php` measures, over the Doctrine store on SQLite in memory, a series opened by drip
of 1,000 entries in 10 seasons, of which a member read 500: its table of contents, the previous and next entries of one
of them, and the member's progress.

```sh
composer bench -- --group=series-bundle
```
