# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

The fuzz target `document-preview-format`, in `tests/Fuzz`, reads any input as the first bytes of a file under each
name the package knows, and checks that it is refused with null alone, and given a format only when it is the one its
name names and its bytes carry the signature of that format. The target `document-preview-image-size` reads any input
as the header of a page image, and checks that it gets a size only as a PNG or a JPEG, never a size of zero, and never
an error.

The Gotenberg generator is tested twice: against Symfony's `MockHttpClient` in the unit suite, and against a real
Gotenberg 9 in `tests/Integration`, given by `PHIL_GOTENBERG_URL`: a DOCX converted, its pages counted and drawn, then
kept on disk and rendered from the store.

The decisions of the Stimulus controller, kept in `assets/src/viewer.js`, are tested under Node's test runner:

```sh
node --test tests/js
```

A test that needs a real server — MySQL, PostgreSQL, Gotenberg — reads its URL from an environment variable and is
skipped without it: `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` and `PHIL_GOTENBERG_URL`.

A test that calls an HTTP service is marked `#[UseRecord]` and replays the HAR file committed beside it, offline;
`SYMFONY_HTTP_RECORDER=record` records it again against the real service, with its secrets masked.
