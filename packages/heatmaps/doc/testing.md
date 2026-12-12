# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the recorder is tested with the
`MockClock` of `symfony/clock`. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `heatmaps-contribution-json`, in `tests/Fuzz`, reads any bytes as a beacon and verifies that they are
refused with `InvalidContribution` alone, or read into a path, at most the allowed clicks, each two fractions of the
page, and a scroll band of the page.

## Testing code that uses a map

Keep the counts in an `InMemoryHeatmapStore`, record contributions with a `MockClock` set in the period you read, and
compare the cells of the `ClickHeatmap` and the steps of the `ScrollHeatmap`.
