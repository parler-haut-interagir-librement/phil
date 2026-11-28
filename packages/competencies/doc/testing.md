# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

## The fuzz targets

`tests/Fuzz/csv-reader.php` and `tests/Fuzz/case-reader.php` give the two readers files nobody wrote, from the seeds of
`tests/Fuzz/corpus/<target>`: whatever they read, they give a framework or refuse with `InvalidImport`, never throw
anything else nor warn, and a framework they give is evaluated without throwing. In the monorepo, `composer fuzz` runs
them.

## The benchmark

`tests/Benchmark/ProficiencyBench.php` measures the two hot paths: the state of every competency of a framework of
5 460 competencies, six levels deep, for a person holding 2 048 ratings, and reading a CASE package of 1 364 items. In
the monorepo, `composer bench` runs it.
