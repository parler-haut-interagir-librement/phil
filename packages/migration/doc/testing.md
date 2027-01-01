# Testing

| Area | What is covered |
|---|---|
| `Announcements`, `Release`, `News` | Notes and news by migration, the order of the run, locales, a note or news told once, what is refused, clearing |
| `Channel`, `Messages` | Notes and news of a locale, headings and links, titles numbered and their room, the cut at a space, lengths in characters, the bounds of a channel |
| `Announcer`, `ChatterPublisher` | Every channel told, a refused message that does not lose the next ones, one error per channel with how many are missing, the transport of the chat message |
| `AnnouncingMigrationFactory`, `AnnouncingMigrator`, `AnnouncingMigration` | Real Doctrine migrations on SQLite in memory: one announcement per run, a skipped migration and a plain one, a dry run, a failed run with and without all or nothing, nothing to run, notes left by an earlier attempt, a migration not given the announcements |
| What waits, in `AnnouncingMigrator` | A failed run then one that succeeds, the order of the versions, a migration run again or reverted, a run down, a dry run, a failure to keep or to take, logged |
| `DbalPendingAnnouncements` | On MySQL 8.4, MariaDB 11.8, PostgreSQL 17 and an SQLite file: a deployment that fails after an `ALTER TABLE`, tried again on another connection; the table created then dropped; a transaction left open, a schema filter, a primary and its replica, a database in memory |

The tests on a server read its address in the environment, and are skipped without it:

```sh
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_MARIADB_URL='mysql://phil:phil@127.0.0.1:13307/phil_test?serverVersion=11.8.10-MariaDB' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/migration/tests
```

## Benchmarks

The subjects under `tests/Benchmark` measure the hot paths at several sizes. From the monorepo root:

```sh
composer bench -- packages/migration/tests/Benchmark
```
