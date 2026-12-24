# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

Four fuzz targets live in `tests/Fuzz`:

- `dictionary-spelling` checks any bytes as a typed word and verifies that the check ends without an error, keeps
  the word as typed, and offers only listed words within two edits of it;
- `dictionary-ipa` checks any bytes as a pronunciation: refused only when not UTF-8, and each unexpected sign named
  within its own cluster;
- `dictionary-hunspell` reads any bytes as a Hunspell affix file: read or refused with `InvalidLexicalData`, and the
  words then checked and corrected without an error;
- `dictionary-wiktextract` reads any bytes as a line of a Wiktextract dump: an entry linking to its page, or a
  rejection, never an error.

A test that needs a real server — MySQL, PostgreSQL, Gotenberg — reads its URL from an environment variable and is
skipped without it: `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` and `PHIL_GOTENBERG_URL`.

A test that calls an HTTP service is marked `#[UseRecord]` and replays the HAR file committed beside it, offline;
`SYMFONY_HTTP_RECORDER=record` records it again against the real service, with its secrets masked.
