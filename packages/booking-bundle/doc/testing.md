# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the appointments, the links,
the proposals, the deposits and the packages on the real `Reservations` of `phil/reservation-bundle` with SQLite in
memory, the pages on the real templates, forms and catalogs, the configuration, the privacy requests and the recipe.

The functional suite, under `tests/Functional`, boots a small application, once with every optional bundle and once with
none, and goes through the pages: an appointment booked, moved and cancelled, a deposit, a hold that expires, questions,
a package, a private link and a proposal.

The integration suite, under `tests/Integration`, runs the storage on MySQL 8.4 and PostgreSQL 17, with several
processes that want the same time, link, proposal or session at once, or pay a deposit while the appointment is
cancelled. It reads its servers from `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them.
The tables of the version before are migrated with their rows, the next migration has nothing to do, and two identifiers
that differ by case, accents or a final space are never mixed.

The browser suite, under `tests/Browser`, goes through the pages from the keyboard in a Chrome 320 pixels wide, with
axe-core, then books in the frame of another site. It needs a chromedriver of the version of Chrome, and is skipped
without one.

## Fuzzing

The fuzz target `booking-planning` reads any bytes as a plan of up to 32 sessions and up to three rooms, and checks
that a shortage is reported exactly when more rooms are needed than planned, that each lacks at least one room and
names a session, and that a room's time lies between its longest engagement and the sum of them all.

```sh
vendor/bin/phil-dev fuzz booking-planning
```
