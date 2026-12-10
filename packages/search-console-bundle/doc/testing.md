# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a network or a database server: Google answers through the
mock client of Symfony behind `phil/safe-http`, and the Doctrine store is tested on SQLite in memory. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## Testing code that uses the bundle

Set `store: memory` and a clock of your own, and give each property a `token_provider` that returns a fixed token: the
copy then reads a mock HTTP client named in `http_client`, and the figures stay in memory until the end of the process.
