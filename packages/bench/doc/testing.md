# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The suite, under `tests/Unit`, needs no server. The tests of `IsolatedWorker` start PHP processes, some of which fail on
purpose. In the monorepo, Infection holds the package at 100 % of covered mutants.

`vendor/bin/phil-bench run tests/Benchmark` measures the package with itself.
