# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network. The stores run the same contract in memory and
on SQLite in memory, through DBAL. The suite checks the schedule across short months, leap years and a time zone behind
UTC, the deadline on and past an instalment, the end of the correction period to the second, the plans opened on the
deferred sales and payments of `phil/commerce-bundle`, and each refusal with its reason. In the monorepo, Infection
holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the store of the plans on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two order numbers that differ by case are never
mixed.

The fuzz target `schedule`, in `tests/Fuzz`, reads any total, count, interval and start, and verifies that the terms
are refused, or give a schedule that sums to the total, whose instalments differ by one cent at most, the larger first,
and fall in order from the start.

## Testing code that uses the bundle

Build terms with `ConfiguredTerms` and the arrays of the configuration, and keep the plans in `InMemoryPaymentPlans`,
or set `store: memory`. Pass every moment explicitly: no class reads the clock.
