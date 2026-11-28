# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the service is tested with the
in-memory store, a mock clock and a recording event dispatcher, and the grader on worked figures. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## The benchmark

`tests/Benchmark/PeerReviewBench.php` measures the two heavy calls of a large course: allocating three reviewers to each
of a thousand works with fifty declared conflicts, and grading the three thousand assessments that follow on a rubric of
five criteria. In the monorepo, `composer bench` runs it.
