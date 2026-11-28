# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: every sort is checked on worked
figures — a score of 8 weighs exactly 1, a half-life halves it —, with the bump window, the horizon, the periods, the
tie-breakers and the bounds. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The benchmark

`tests/Benchmark/RankerBench.php` measures the hot paths of a busy community: sorting a hundred thousand entries — the
most one call accepts by default — by Hot and by Best, and computing ten thousand Active keys one by one, as a batch
refresh does. In the monorepo, `composer bench` runs it.
