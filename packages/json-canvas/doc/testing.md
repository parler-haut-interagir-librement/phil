# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It reads a file as Obsidian
writes it and verifies that it is written back byte for byte. In the monorepo, Infection holds the package at 100 %
of covered mutants.

The fuzz target `json-canvas-documents`, in `tests/Fuzz`, reads any bytes as a `.canvas` file and verifies that they
are refused with `InvalidCanvas`, or read into a canvas whose writing, indented or compact, reads back to the same
writing.

## Testing code that uses a canvas

Build the canvas in the test with its constructors, or read it from a fixture file with `JsonCanvas::decode()`, and
compare what `JsonCanvas::encode()` writes, or `Canvas::toArray()`.
