# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the rules of the podcasts and
of the episodes on the real repositories with SQLite in memory, the feeds, the import of a feed served from memory, the
files, the downloads, every option of the configuration, and the recipe.

The functional suite, under `tests/Functional`, boots a small application: the pages in English and in French, what a
person wrote escaped, an episode that is closed answering like one that does not exist, the private feeds, an audio file
sent by parts, and the number of queries.

The integration suite, under `tests/Integration`, runs the storage on MySQL 8.4 and PostgreSQL 17, with up to twenty
processes that count a download, issue a private feed or take a slug at the same instant. It reads its servers from
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them.
