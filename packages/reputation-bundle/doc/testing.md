# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit` | The changes, their lock, their transaction and their events; the cached standings; what a reader sees of a history; the ledger on SQLite, compared with the one in memory; the configuration, the recipe and the translations. |
| `tests/Functional` | The bundle in an application that has phil/qa-bundle, phil/trust-levels-bundle, phil/moderation-bundle and phil/privacy-bundle: every page, for everyone who may and may not open it, and each link. |
| `tests/Integration` | The ledger on MySQL 8.4 and PostgreSQL 17, and four processes that recognize at the same instant. |
| `tests/Browser` | The pages in Chrome: a correction with the keyboard and without JavaScript, every page 320 pixels wide, checked by axe-core in English and in French. |

The integration suite reads `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them. MariaDB
is not tried yet.

## Testing an application

Without a database, keep the ledger in memory:

```yaml
# config/packages/phil_reputation.yaml
when@test:
    phil_reputation:
        store: memory
        cache: { pool: ~ }
```

```php
self::getContainer()->get(Recognitions::class)->recognize('helpful', 'member-2', 'member-1', 'answer:42');
self::assertSame(11, self::getContainer()->get(Standings::class)->of('member-1')->points);
```

The memory lives as long as the kernel: a test client that makes several requests calls `disableReboot()` first. The
page of the serial votes stays empty with this store.

Test your `SubjectDirectoryInterface` above all: a contribution made private or deleted, read by its author, by a
moderator and by someone else.
