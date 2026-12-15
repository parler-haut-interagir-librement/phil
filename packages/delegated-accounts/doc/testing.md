# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks each status of a
delegation at the edges of its window, the rights a grantor lacks and the withheld ones, contexts, guardians and the
hand-over, switches with their chain, their limit and their fallback, and the delegations ending during a shift. In
the monorepo, Infection holds the package at 100 % of covered mutants.

The package reads no untrusted bytes, so it has no fuzz target.

## Testing code that uses the delegations

Use `InMemoryDelegationStore` and `InMemoryActingStore`, implement `Contract\Minors` with a map, and pass every moment
explicitly: no method reads the clock.
