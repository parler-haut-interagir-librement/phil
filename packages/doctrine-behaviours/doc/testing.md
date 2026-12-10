# Testing

| Area | What is covered |
|---|---|
| Timestamps and blame | Entities stamped and blamed as they are persisted and updated, the clock's moment read back in UTC, nobody known, given values kept, entities without a behaviour left alone |
| Soft delete | A removal kept as a date, the original data the unit of work keeps, the filter on and off, restoring, a second removal deleting for good, an entity with a `deletedAt` of its own left visible; a soft-deleted row that blocks a sign-up with the same address on its unique constraint until it is erased or purged, a partial unique index that leaves it out, and `find()` that serves it from the identity map past the filter |
| Deactivation | Switching off and on, the date kept in step, given dates kept, the filter on and off, an entity with no column of its own left visible |
| Owner | The identifiers refused and accepted, the owner given on persist, kept on update, transferred, nobody known, the eraser over tables and subclasses |
| Publication | The state machine with its dates, a transition refused, a date given kept, other subjects and places left alone |
| Slug | Made once, numbered, given slugs made unique, regenerated, rows hidden from the filters counted, cut to the column, inherited tables, every number taken, the last number tried |
| Versions | The fork after a freeze, what does not fork, freezing what is pending, the list and its limit, going back, the right to do it, an unknown number, unmapped state, personal fields left out, sealed under their context or kept, a sealed field without a cipher; the algorithm written beside a sealed value and bound to its context, a former cipher that opens and never seals, an unknown, swapped or malformed name refused, two ciphers of one name, a value sealed before the name opened by the first cipher that opens it |
| Erasure | The blame and the owner over every entity manager, once per connection, one transaction per connection rolled back on failure, stale entities detached and cache regions evicted; the versions of a person redacted in the raw row, by owner, by blame and by who froze them, a second run, going back refused to a redacted or older version, one record redacted, the versions written before stripped by batches, a sealed value kept; no name written while the blame is suspended, nested and failing spans; a soft-deletable row kept whole by a first removal and purged |
| Collation | The keys of each behaviour in `utf8mb4_bin` in the schema generated for MySQL and MariaDB, the default collation on SQLite, a field mapped under another type or not mapped left alone, the options a field already has kept |
| Dated identifier | A UUID v7 of the clock's time, a given one kept, anything else refused, creation order, the key order of time across years and months, a period found between the boundaries of its first millisecond and of the first after it |
| Positions | The end of the group for a record without position, given positions kept, groups of columns, enums and relations, moves before, after, first and last, the rows locked before each move, loaded records following, the groups refused |
| Translation | Rows created empty, never copied, read along a chain whole, pending and removed rows, the locales of a record, a list in one query per class and per chunk, the unique index, slugs and versions per locale, the mappings and translations refused |
| Trees | Paths of identifiers from the database and from the caller, roots, children, descendants, ancestors, the hierarchy and its order, branches moved with loaded and unloaded descendants, moves in one flush, LIKE wildcards in identifiers, escaped in the query so that another branch is never loaded, nodes without a path, the places refused |

```sh
vendor/bin/phpunit packages/doctrine-behaviours/tests
```

## Real servers

`tests/Integration` runs what depends on a database, the spelling of true, a moment written and read back in UTC,
the `IN` of the slugs, JSON state, `guid` keys and a period found by them, the eraser, the versions of an owner redacted in their JSON column, translations read along a chain and kept one per locale,
and moves that wait for each other in one group but not across groups, against MySQL and PostgreSQL, when
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` are set. Without them the tests are skipped.

```sh
vendor/bin/phil-dev services up
eval "$(vendor/bin/phil-dev services env)"
vendor/bin/phpunit packages/doctrine-behaviours/tests/Integration
```

## Benchmarks

The phpbench subjects under `tests/Benchmark` measure the hot paths at several sizes. From the monorepo root:

```sh
composer bench -- packages/doctrine-behaviours/tests/Benchmark
```
