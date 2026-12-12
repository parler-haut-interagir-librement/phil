# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database, a hub or a network: the Mercure adapter is
tested with the `MockHub` of `symfony/mercure`. In the monorepo, Infection holds the package at 100 % of covered
mutants.

Two fuzz targets live in `tests/Fuzz`:

- `collab-whiteboard-operations` reads any bytes as an operation and verifies that they are refused with
  `InvalidWhiteboard`, or read into an operation that reads back the same and applies to a board within the limits
  or is refused there with `InvalidWhiteboard` alone;
- `collab-whiteboard-png` reads any bytes as a PNG export and verifies that they are refused with
  `InvalidWhiteboard`, or read into a board that a new export of the same image carries unchanged.

## Testing code that uses a board

Build the `Collaboration` on an `InMemoryWhiteboardStore` and a `WhiteboardUpdates` of the test that keeps what it
receives, then compare the stored scene, written by `WhiteboardFile::encode()`, and the updates.
