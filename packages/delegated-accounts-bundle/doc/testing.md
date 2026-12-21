# Testing

## The bundle's tests

`tests/Unit` checks the configuration and the services it gives, the refusals of a bad table name, withheld right,
chain limit or lifetime, both DBAL stores on SQLite in memory — every field of a delegation read back to the
microsecond, the replacement of a row, the order of the lists, the window of the delegations ending during a shift,
the session id kept as its hash, the purge, and the refusal of a corrupted row —, the instants and their bounds, the
adapter of the identity provider's port, the switch listeners and the purge command.
`tests/Integration` runs the same store tests on MySQL 8.4 and PostgreSQL 17, when `PHIL_TEST_MYSQL_URL` and
`PHIL_TEST_POSTGRESQL_URL` name them; `vendor/bin/phil-dev services test` starts them and sets both.
`tests/Functional` boots a small application — FrameworkBundle, DoctrineBundle with the ORM on SQLite and this
bundle —, creates both tables from the schema the ORM generates, lets a parent act for their child and checks what
the identity provider's port answers before and after the revocation, then runs the purge.

From the monorepo root:

```sh
vendor/bin/phpunit packages/delegated-accounts-bundle/tests
```

The bundle is held to 100 % covered mutation score by Infection, like the library.

## Testing an application

In the test environment, keep both stores in memory and the time in hand:

```yaml
when@test:
    phil_delegated_accounts:
        store: memory
        acting_store: memory
        clock: test.clock
```

The delegations then last as long as the kernel: each test grants the ones it needs.
