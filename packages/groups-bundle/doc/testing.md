# Testing

```sh
composer test -- packages/groups-bundle/tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit/Domain` | The rules of identifiers, slugs, names and descriptions; the visibilities and roles; the entities; what a person sees of a group. |
| `tests/Unit/Application` | Creating, revising, deleting; joining, asking, inviting, approving, leaving, removing, roles, the last organizer, forgetting a person; meetings, occurrences across the change of hour, attendance and its permissions; the page and the directory; the `meetings` module. |
| `tests/Unit/Infrastructure` | One contract run against the memory and the Doctrine stores on SQLite; the creation policies over `phil/trust-levels`; the templates; the pages, rendered through the routes of `config/routes.php` with the bundle's messages, and the form of a group. |
| `tests/Unit/PhilGroupsBundleTest.php` | The configuration, the services in memory, the Doctrine mapping. |

The integration suite, under `tests/Integration`, runs the Doctrine stores on MySQL 8.4 and PostgreSQL 17, at
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them: the tables of the version before are
migrated with their rows, the next migration has nothing to do, and two identifiers that differ by case, accents or a
final space are never mixed.

The other tests need no server.

## Fuzzing

`tests/Fuzz/group-form.php` sends the form of a group text nobody wrote: the form never throws, and a form it accepts
makes a group the domain accepts too.

```sh
composer fuzz -- group-form
```

## Testing code that uses groups

Set `store: memory` in the test environment, with a `Spaces` over `Phil\Spaces\InMemorySpaceStore` and a
`Symfony\Component\Clock\MockClock` set as the clock, or build the services by hand over
`InMemoryGroupRepository` and `InMemoryMeetingRepository`.

## Benchmark

`tests/Benchmark/GroupsBundleBench.php` reads the page of a group of 500 members for one of them, and the upcoming
occurrences over three months of a group holding 100 weekly meetings, over memory stores.

```sh
composer bench -- -- --group=groups-bundle
```
