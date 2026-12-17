# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the DBAL store is tested on SQLite in
memory, against the same contract as the memory store, and the calendar through in-memory repositories of its events
and venues; the commerce integration through orders of `phil/commerce-bundle` held in the test itself. In the
monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

`convention-tabletop-events` gives any input to `TabletopEventsReader`: it returns a programme or refuses the input
with `InvalidImport`, nothing else. Its corpus, a page of events, is under `tests/Fuzz/corpus`.

```sh
composer fuzz -- convention-tabletop-events
```

## In an application

Set `store: memory` in the test environment: the programme then lives in the container and is emptied between
requests. A clock of your own, `clock: 'test.clock'` with Symfony's `MockClock`, makes the order of the waiting lists
predictable.
