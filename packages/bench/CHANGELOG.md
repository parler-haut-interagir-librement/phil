# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/bench` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- The discovery of the `*Bench.php` files, and the attributes that set a benchmark: `Revs`, `Iterations`,
  `Warmup`, `ParamProviders`, `BeforeMethods`, `AfterMethods`, `Groups` and
  `WorkerMode`. A PHPBench annotation left in a docblock
  is refused.
- `IsolatedWorker`: one PHP process per iteration, with a warm-up, `hrtime()` and the peak of the memory; an
  exception, a fatal error or a process past its timeout fails one subject only.
- `Series` and `Statistics`: the mode of the times, estimated as PHPBench does, their mean and their relative deviation.
- `BenchmarkRunner`: a whole new series when the first is unstable, the steadiest one kept.
- The command `phil-bench run`, with a filter, groups, and options that replace the attributes; `--revs` leaves one
  request to each tenant of a subject in worker mode.
- `Report\TableReport` and `Report\JsonReport`: a table for each class, or one JSON document with `--format=json`.
- `--baseline` and `--compare`: a baseline per machine, PHP version and settings, compared with the exact Mann-Whitney
  test and a tolerance; a run with other `--ini` settings leaves the baseline of the first ones alone; both raise a
  subject to five iterations, without which the test proves nothing.
- `Contract\CountsQueries`: the SQL queries of a call, whose rise is a regression.
- `WorkerMode`: one process answers every request, for each tenant in turn, with the services reset in between; the
  memory a request retains is measured.
- `PHPUnit\BenchmarkBudgets` and `PHPUnit\Budget`: a test fails when a subject goes over its queries, memory or time.
