# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the Doctrine repository is tested
on an in-memory SQLite database. The functional suite, under `tests/Functional`, boots an application with
FrameworkBundle, DoctrineBundle on SQLite and the bundle, then follows a claim from its draft to its payment and the
public ledger, and runs the daily command. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `expense-distance` reads any bytes as a distance: refused, or read back as the same decimal of one
place. The fuzz target `expense-receipt-name` gives any bytes as a receipt's name: refused, or valid UTF-8, trimmed,
without a path, a control or an invisible character.
