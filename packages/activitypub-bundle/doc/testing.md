# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the other servers answer through Symfony's
`MockHttpClient`, their hosts pinned to public addresses, the databases are SQLite in memory, and the RSA keys of the
tests are made once per process. The reading of the RFC 9421 signatures is checked against the vector of section 4.3
of the RFC. In the monorepo, Infection holds this suite at 100 % of covered mutants.

The functional suite, under `tests/Functional`, boots two whole applications on `http://localhost`, which follow, reply,
announce, change their key and leave; their requests go from one kernel to the other without a socket.

The integration suite, under `tests/Integration`, runs what the unit suite asks of the stores on real servers, each
skipped without its variable:

| Variable | Server |
|---|---|
| `PHIL_TEST_MYSQL_URL` | MySQL |
| `PHIL_TEST_MARIADB_URL` | MariaDB |
| `PHIL_TEST_POSTGRESQL_URL` | PostgreSQL |

`phil-dev services up` starts MySQL and PostgreSQL. No test talks to a server of the Fediverse yet.

## Fuzzing

Five parsers read what strangers send, and are fuzzed by `phil-dev fuzz` from the seeds of `tests/Fuzz/corpus`:

| Target | What it checks |
|---|---|
| `activitypub-signature-header` | A `Signature` header refused, or read with a key, a signature and lowercase signed headers, never empty. |
| `activitypub-message-signature` | The `Signature-Input` and `Signature` headers of RFC 9421 refused, or read and written back the same. |
| `activitypub-activity` | A body refused with `InvalidDocument`, or read as an activity whose id and actor are https addresses. |
| `activitypub-note` | A text refused with `InvalidDocument`, or read from the server of its author, its mentions being https addresses. |
| `activitypub-remote-actor` | An actor refused with `InvalidDocument`, or read as the one of its address, whose key is its own. |

## In an application

Set `delivery: memory` and `store: memory`: the deliveries are kept in `InMemoryDeliveryQueue::$deliveries`
instead of leaving, and everything but the keys of the `KeyRing` is emptied
between requests by `kernel.reset`.
