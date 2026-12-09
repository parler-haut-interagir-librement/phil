# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the store `doctrine` is tested on
SQLite in memory, its table for MySQL by the SQL it generates, and the templates with Twig on the bundle's own
directory. The two stores pass the same contract, `EntryStoreContract`. In the monorepo, Infection holds the package at
100 % of covered mutants.

## The fuzz target

`timeline-date` reads dates nobody wrote: each input gives a date or `InvalidDate`, never another exception nor a
warning; a date read is written back to the same text, its first minute is not after its last, and it is said in
English and in French. Its seeds are in `tests/Fuzz/corpus/timeline-date`.

```sh
vendor/bin/phil-dev fuzz timeline-date
```
