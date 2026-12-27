# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit` | The rights and the changes, each refused on an older state; the store on SQLite; every page through its route and its template, for everyone who may and may not open it; the configuration, the services and the recipe. |
| `tests/Functional` | The bundle in an application whose spaces are the groups of phil/groups-bundle, described by the class of [Installation](installation.md). |
| `tests/Integration` | The store on MySQL 8.4 and PostgreSQL 17, and four processes that change one space at the same instant. |
| `tests/Browser` | The pages in Chrome: with the keyboard and without JavaScript, 320 pixels wide, checked by axe-core in English and in French. |

The integration suite reads `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them. MariaDB is
not tried yet.

## Testing an application

Without a database, keep the choices in memory:

```yaml
# config/packages/phil_spaces.yaml
when@test:
    phil_spaces:
        store: memory
```

Then turn on what the test needs:

```php
self::getContainer()->get(Spaces::class)->enable(new SpaceRef('group', $groupId), 'forum');
```

The memory lives as long as the kernel: a test client that makes several requests calls `disableReboot()` first.

Test your `SpaceKindInterface` above all: a stranger, a member and a manager, each on a space of theirs and on another.
