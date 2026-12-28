# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs on SQLite in memory, without a kernel or a network: the stores, the
controllers on a real Twig and router, the Mailer notifier on a transport that records, the privacy module and the
configuration. The functional suite, under `tests/Functional`, boots a kernel with FrameworkBundle, SecurityBundle,
TwigBundle and DoctrineBundle on a SQLite file, and follows a request from the member's page to the guardian's answer,
then the handover after the clock moves. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine storage on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case or accents are
never mixed.

The fuzz target `guardian-identifier`, run by `phil-dev fuzz`, gives any bytes as a guardian's address and checks that
each is named by `guardian-` and 64 hexadecimal digits, the same as the address in lowercase.

## An application's tests

The library reads the time from the service `clock`: in a test, Symfony's `MockClock` moves it to the day a request
expires or a member reaches the age of consent.

```php
$clock = self::getContainer()->get('clock');
$clock->modify('+15 days');
```

With `mailer.dsn: 'null://null'`, `assertEmailCount()` and `getMailerMessage()` read the confirmation, and the link
holds the token to open.
