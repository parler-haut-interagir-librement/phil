# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

Each file of `tests/Fixtures` is PHP code before and after the rules, around a line of dashes; a file without that line
stays as it is. The `composer.json` files beside them give the versions installed: every rule is tried at the version it
is for, and before it.
