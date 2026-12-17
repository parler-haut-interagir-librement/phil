# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the stores on SQLite in memory, the pages on
real Twig, routing and translation. The functional suite, under `tests/Functional`, boots a small application with
FrameworkBundle and TwigBundle, opens a link through the kernel and stops its password form at the rate limiter. In
the monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

`share-links-bundle-cookie` reads any bytes as the password cookie of a link and as the readable prefix of its
address: a cookie gives a password only when it was sealed for that link, and a prefix is refused or reads back as it
was given, never with an error.

```sh
composer fuzz -- share-links-bundle-cookie
```

## The servers

A test that needs a real server — MySQL, PostgreSQL, Gotenberg — reads its URL from an environment variable and is
skipped without it: `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` and `PHIL_GOTENBERG_URL`.
