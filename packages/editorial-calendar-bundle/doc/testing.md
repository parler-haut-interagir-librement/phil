# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: planning, batches,
publications and their failures on the real repositories with SQLite in memory, the days the clocks change, the rights,
the streams, and every option of the configuration.

The functional suite, under `tests/Functional`, boots a small application: the pages in English and in French, who sees
each of them, what a person wrote escaped, an idea taken to a published batch without JavaScript, the secret addresses
of accounts disabled or without the right, and the number of queries.

The integration suite, under `tests/Integration`, runs the storage on MySQL 8.4 and PostgreSQL 17, with several
processes that publish, change or join the same batch at the same instant. It reads its servers from
`PHIL_TEST_MYSQL_URL`, which may name a MariaDB server, and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them.

The browser suite, under `tests/Browser`, opens every page in a headless Chrome 320 pixels wide with axe-core, and moves
an item with the events of a drag. It is skipped without chromedriver. A drag by a real pointer, and a screen reader,
are for a person to try.

## In your application

Name a `ContentPublisher` of the tests that notes the items it is given, and freeze the service `clock` with the
`MockClock` of `symfony/clock`: `Publications::publishDue()` then publishes what is due at that moment, without the
command.
