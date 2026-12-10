# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the Doctrine store runs on SQLite in memory,
the container is built from the bundle alone, the forms on the form factory of `symfony/form`, and the template on a
Twig environment with the bundle's translations. It covers the workflow on the store, the rows the bundle never
writes, the export and the erasure, and the Flex recipe. In the monorepo, Infection holds the package at 100 % of
covered mutants.

The integration suite, under `tests/Integration`, runs the store on MySQL 8.4 and PostgreSQL 17 when
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` name them (`phil-dev services up`), and is skipped otherwise:
a version and a long text back whole, the workflow and its single validated version, identifiers that differ by case
kept apart — the binary collation and the MEDIUMTEXT are checked on MySQL —, and a save inside the application's
transaction. Its tables take the prefix `phil_easy_read_t_`.

```sh
eval "$(vendor/bin/phil-dev services env)"
vendor/bin/phpunit packages/easy-read-bundle/tests/Integration
```

## Testing code that uses versions

Set `store: memory` in the test environment: the versions live in the process, and no table is needed.

```yaml
# config/packages/test/phil_easy_read.yaml
phil_easy_read:
    store: memory
```

Then drive the workflow through the public `EasyRead` service, as the application does:

```php
$easyRead = static::getContainer()->get(EasyRead::class);
$version = $easyRead->draft('ana', new ContentRef('page', '7'), 'r1', Level::PlainLanguage, 'fr', new Audience('Parents', ['Long sentences']), 'Lisez la lettre.');
$easyRead->submit($version->id);
$easyRead->review('bob', $version->id, ReviewerRole::Editor, true);
```
