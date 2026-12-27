# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the rules of the rides, of the
seats and of the waiting list on the real repository with SQLite in memory, the pages on the real templates and catalogs,
the configuration, the notifications, the privacy requests and the recipe.

The functional suite, under `tests/Functional`, boots a small application and goes through the pages: a ride offered, asked
for, accepted and cancelled, the team that proposes a place, and the number of queries of each list.

The integration suite, under `tests/Integration`, runs the storage on MySQL 8.4 and PostgreSQL 17, with two processes
that want the last seat at once. It reads its servers from `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is
skipped without them. The tables of the version before are migrated with their rows, the next migration has nothing to
do, and two identifiers that differ by case are never mixed.

The browser suite, under `tests/Browser`, goes through the pages from the keyboard in a Chrome 320 pixels wide, with
axe-core. It needs a chromedriver of the version of Chrome, and is skipped without one.
