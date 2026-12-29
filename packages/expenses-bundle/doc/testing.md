# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the Doctrine repository is tested
on an in-memory SQLite database. The functional suite, under `tests/Functional`, boots an application with
FrameworkBundle, DoctrineBundle on SQLite and the bundle, then follows a claim from its draft to its payment and the
public ledger, and runs the daily command. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, two identifiers that differ by case, accents or a
final space are never mixed, and of two connections that submit and change one draft, only the first writes.

The fuzz target `expense-distance` reads any bytes as a distance: refused, or read back as the same decimal of one
place. The fuzz target `expense-receipt-name` gives any bytes as a receipt's name: refused, or valid UTF-8, trimmed,
without a path, a control or an invisible character.
