# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the Doctrine store is tested
on SQLite in memory, and the other sites are answered by Symfony's `MockHttpClient`, their host names pinned to public
addresses so that no test resolves a name. The functional suite, under `tests/Functional`, boots a small application —
FrameworkBundle, DoctrineBundle on SQLite and the bundle — and receives, verifies, moderates and sends mentions. In the
monorepo, Infection holds the package at 100 % of covered mutants.

The suite `tests/Integration` admits mentions and starts their verification from two connections on MySQL 8.4 and
PostgreSQL 17, at `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them.

## Fuzz targets

| Target | What it checks |
|---|---|
| `webmention-link-header` | The reader of a `Link` header never fails, and gives only targets written between angle brackets |
| `webmention-source-page` | The reading of a source page never fails, but for a page too costly to read, and keeps an excerpt of 500 characters and a name of 100 at most, valid UTF-8 without control characters |

The seeds are in `tests/Fuzz/corpus/<target>`. For `webmention-source-page`, the first line of an input picks the
media type — `h` for HTML, `x` for XHTML, `t` for plain text, anything else for another type — and the rest is the
page.

```sh
composer fuzz -- webmention-link-header
composer fuzz -- webmention-source-page
```

## Testing code that uses the bundle

Set `store: memory`: the mentions stay in memory until the end of the process, and the reset of the kernel between
requests empties them. Replace the service `phil_webmention.http_client` by a `SafeHttpClient` on a `MockHttpClient` to
answer for the other sites.
