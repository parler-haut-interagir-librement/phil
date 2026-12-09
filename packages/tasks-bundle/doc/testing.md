# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the services over the memory store,
the DBAL store on SQLite in memory, the tables and the container built from the configuration. Both stores pass the
same contract, `RepositoryContract`. In the monorepo, Infection holds the package at 100 % of covered mutants.

In the tests of an application, `store: memory` keeps the boards and tasks in memory, without tables, and empties them
between two requests.

## The benchmark

`tests/Benchmark/TasksBundleBench.php` measures, over the DBAL store on SQLite in memory, a board of 500 tasks in four
columns read whole, the open tasks of a member assigned to 50 of them, and a task moved to the top of another column,
which renumbers both columns.

```sh
composer bench -- --group=tasks-bundle
```
