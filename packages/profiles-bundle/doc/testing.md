# Testing

```sh
composer test -- packages/profiles-bundle/tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit/Domain` | The rules of members, names, texts and keys; the audiences and the viewers; the field definitions; the entities. |
| `tests/Unit/Application` | Creating, renaming, the parts, the fields, erasing; the page for each viewer; the directory and its filters; the structured data; the history of names; the verification of the links. |
| `tests/Unit/Infrastructure` | One contract run against the memory and the Doctrine stores on SQLite; the access over `phil/user-blocks`; the reader of `rel="me"` links; the HTTP checker over Symfony's mock client. |
| `tests/Unit/PhilProfilesBundleTest.php` | The configuration, the services in memory, the Doctrine mapping. |

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case, accents or a
final space are never mixed.

The other tests need no server and no network.

## Testing code that uses profiles

Set `store: memory` in the test environment, with a `Symfony\Component\Clock\MockClock` set as the clock, or build the
services by hand over `InMemoryProfileRepository`. For the verification of the links, name a checker of your own in
`link_verification.checker`, or give the bundle's checker a `MockHttpClient`.

## Fuzzing

The reader of `rel="me"` links has a fuzz target, `tests/Fuzz/rel-me.php`, run on any HTML:

```sh
composer fuzz -- rel-me
```

## Benchmark

`tests/Benchmark/ProfilesBundleBench.php` reads the page of a profile that fills fifty fields, a page of the directory
filtered on a field among 2,000 listed profiles, and the `rel="me"` links of a page of 512 KiB, over a memory store.

```sh
composer bench -- -- --group=profiles-bundle
```
