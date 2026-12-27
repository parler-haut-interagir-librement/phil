# Testing

## The package's tests

| Directory | What it runs |
|---|---|
| `tests/Unit` | The rules, the listener and the table on SQLite, without a kernel |
| `tests/Functional` | An application: pages, errors, fragments, accounts, caches, a host per language |
| `tests/Integration` | The table on MySQL, MariaDB and PostgreSQL, at `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL` and `PHIL_TEST_POSTGRESQL_URL`; skipped without them |
| `tests/Browser` | The switcher and the offer in Chrome, with the keyboard and axe-core; skipped without a chromedriver |

## Testing an application

A test chooses its language as a browser does: by the address of the page, by the header `Accept-Language`, or by the
cookie `phil_locale`.

```php
$client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA']);
self::assertSelectorExists('html[lang="fr"]');
```

The switcher's form needs the header a browser writes:

```php
$client->request('POST', '/locale/choose', ['locale' => 'en', '_target' => '/'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
self::assertResponseRedirects('/');
```
