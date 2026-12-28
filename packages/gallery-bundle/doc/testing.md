# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
node --test tests/js
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the clock is Symfony's `MockClock`,
the albums are kept in memory or by Doctrine on SQLite in memory, and one contract holds both repositories to the same
behaviour. The capture dates are read from JPEG images the tests write, with their EXIF. The computations of the
Stimulus controller run under Node's test runner. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The integration suite, under `tests/Integration`, runs the Doctrine storage on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case or accents are
never mixed.

## Fuzzing

The fuzz target `gallery-smart-rule` reads any bytes as the JSON of a stored smart rule: refused with
`InvalidGallery`, or read as a rule that writes itself back the same. Its seeds live in
`tests/Fuzz/corpus/gallery-smart-rule`.

```sh
vendor/bin/phil-dev fuzz gallery-smart-rule
```
