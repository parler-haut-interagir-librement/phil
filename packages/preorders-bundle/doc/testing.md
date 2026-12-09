# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the Doctrine store is tested
on SQLite in memory, against the same contract as the store in memory, and the commerce adapter against the real
deferred sales of phil/commerce-bundle, kept in memory. In the monorepo, Infection holds the package at 100 % of
covered mutants.

The package reads no text from strangers beyond what the commerce core already checked, and keeps no parser of its
own: it declares no fuzz target.

## Testing code that uses the bundle

Set `store: memory`: the releases and pre-orders stay in memory until the end of the process, and the reset of the
kernel between requests empties them. Give the clock service a `Symfony\Component\Clock\MockClock` to move to the
lock and to the release.
