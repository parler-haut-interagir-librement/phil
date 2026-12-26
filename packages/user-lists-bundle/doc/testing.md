# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | What it runs |
|---|---|
| `tests/Unit` | Without a kernel or a network: the configuration, the rules, the pages with their routes and templates, the privacy requests on SQLite in memory |
| `tests/Functional` | The pages through a kernel, its firewall and its session, and the rule `followed` on phil/follow-bundle, as the [extension points](extension-points.md) show it |
| `tests/Integration` | The count of the lists of others on MySQL 8.4 and PostgreSQL 17, read from `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`; skipped without them |
| `tests/Browser` | The pages in a headless Chrome 320 pixels wide, with the keyboard, in English and in French, checked by axe-core; skipped without a chromedriver |

The library's own tests cover its store on both servers.

## In an application

`store: memory` keeps the lists in the worker's memory, for functional tests, without tables.
