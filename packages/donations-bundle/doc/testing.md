# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network. The stores run the same
contract in memory and on SQLite in memory, through DBAL. The suite checks the bar on both sides of 30 %, the due dates
of pledges across short months, leap years, the turn of the year and a time zone behind UTC, the refunds taken line by
line, and each refusal with its reason. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `donation-line`, in `tests/Fuzz`, reads any string as the sellable identifier of a gift's line, as a
cart sends it, and verifies that it is refused, or read into a line that writes the same identifier back.

The functional suite, under `tests/Functional`, boots a small shop, with every optional package and without each, and
follows gifts from the cart to the mails, the tax receipts, the refunds and the erasure, and a pledge through the
subscriptions that charge it, paused and resumed across a change of clocks. It runs from an application, such as the
monorepo, and is skipped in the package installed on its own.

The integration suite, under `tests/Integration`, runs the stores on MySQL 8.4 and PostgreSQL 17, with several
processes that refund, change or tell of the same gifts at once. It reads its servers from `PHIL_TEST_MYSQL_URL` and
`PHIL_TEST_POSTGRESQL_URL`, and is skipped without them.

## Testing code that uses the bundle

Build funds with `ConfiguredFunds` and the arrays of the configuration, and keep the gifts and pledges in
`InMemoryDonations` and `InMemoryPledges`. Pass every moment explicitly: the domain never reads the clock.
