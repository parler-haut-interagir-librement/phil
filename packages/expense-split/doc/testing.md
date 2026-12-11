# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks that the shares of each
method add up to the expense, the conversions on both sides of half a unit and at the integer limit, the statements
and settlement plans of a group with a dispute, and each refusal of the stored form with its place. In the monorepo,
Infection holds the package at 100 % of covered mutants.

The fuzz target `expense-split-json`, in `tests/Fuzz`, reads any bytes as a stored group and verifies that they are
refused with `InvalidGroup`, or read into a group whose writing reads back to the same writing, and whose balances add
up to zero.

## Testing code that uses a group

Build groups with `Group::of()`, or read them with `GroupJson::decode()`, and pass every day and moment explicitly: no
method reads the clock. Only `SecretLink::issue()` draws random bytes; give `fromToken()` a fixed token instead.
