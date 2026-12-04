# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the goals' table lives in SQLite in memory,
created from the mapping, and a DBAL middleware plays the request that inserts a goal's row first. The functional
suite, under `tests/Functional`, boots a small application with FrameworkBundle, Messenger, DoctrineBundle on SQLite
and TwigBundle. In the monorepo, Infection holds the package at 100 % of covered mutants.

## In an application

Give the `clock` service a `Symfony\Component\Clock\MockClock` in the test environment to move the days of the goals
that count days, and alias `GoalStateRepositoryInterface` to a store in memory when a test needs no database.

## Benchmark

`tests/Benchmark/MilestonesBundleBench.php` measures a count toward a goal of 200 milestones under its lock on SQLite,
and the reading of where it stands:

```sh
composer bench -- -- --group=milestones-bundle
```
