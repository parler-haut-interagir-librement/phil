# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the Doctrine repository is tested
on an in-memory SQLite database. The functional suite, under `tests/Functional`, boots an application with
FrameworkBundle, DoctrineBundle on SQLite and the bundle, then follows a subscription's paid period to the member card's
address. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `membership-card-code` reads any bytes as a scanned card code: refused, or read back as 32 lowercase
hexadecimal digits.
