# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: a recording texter stands for the
transport, and the table of the consents lives in SQLite in memory. The suite `tests/Integration` runs the table on
MySQL 8.4 and PostgreSQL 17, at `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, with a START and a STOP on two
connections at once, and is skipped without them. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The fuzz target `sms-text` gives any bytes to the segment counter and the keyword reader; `phil-dev fuzz sms-text`
runs it from the seeds under `tests/Fuzz/corpus`.

## Testing code that sends texts

Give `SmsSender` a texter that records what it is given, or use the `null://null` transport of `symfony/notifier`, and
a `Consents` on an `InMemoryConsentStore` and a `MockClock`:

```php
$consents = new Consents(new InMemoryConsentStore(), new MockClock());
$sender = new SmsSender($texter, $consents);
```
