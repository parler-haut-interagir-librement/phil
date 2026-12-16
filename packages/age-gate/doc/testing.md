# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

The fuzz target `age-gate-signals`, in `tests/Fuzz`, reads any bytes as a visitor's answer, a bracket key and a
stored signal, and verifies that each is refused with `InvalidAgeSignal` or read back exactly as it was written, and
that a bracket offered never leaves a gate undetermined.

## Testing code behind a gate

Give `AgeDeclarations` an `InMemoryAgeSignalStore` and a `Symfony\Component\Clock\MockClock`: the answers and their
moment are then those of the test.
