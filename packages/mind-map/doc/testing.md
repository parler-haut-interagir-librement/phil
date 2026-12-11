# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It writes each format and reads
it back, and reads files as other tools write them. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The fuzz target `mind-map-files`, in `tests/Fuzz`, reads any bytes as each format the library reads and verifies
that they are refused with `InvalidMindMap`, or read into a map whose writing reads back to the same writing.

## Testing code that uses a map

Build the map in the test with the `Topic` and `MindMap` constructors, or read it with `MindMapJson::decode()`, and
compare what `MindMapJson::encode()` writes. Pass the readers and `CanvasExport` a seeded randomizer, such as
`new Randomizer(new Mt19937(1))`, so that the ids they draw are the same at each run.
