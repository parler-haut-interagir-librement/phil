# Testing

## The package's tests

The tests are PHPUnit tests in `tests/Unit`, run from the root of the monorepo with `composer test`, or on their own:

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

They run without a kernel, a database or a network. `tests/Support/Decoder` reads the modules back, written apart from
the encoders: it reads the symbols of a Code 128 and follows its code sets, checks its check symbol, and reads the
digits of an EAN/UPC by its own tables. The tests read every drawn code back through it, and check that each Code 128
has the fewest symbols against a search over every way of writing the text. The PNG tests need the GD extension and
are skipped without it. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz targets

Two fuzz targets run under `composer fuzz`:

- `gs1` reads any bytes as GS1 data, as a legend, as a Digital Link and as a scan: each refuses them with
  `InvalidBarcode` or reads elements whose data and legend read back to the same elements;
- `code128` encodes any bytes as a Code 128: refused with `InvalidBarcode`, or read back to the same text.

Their seeds are in `tests/Fuzz/corpus`.

## The benchmark

`tests/Benchmark/BarcodeBench` reads a GS1 scan, encodes an EAN-13 and a GS1-128, and draws an SVG:

```sh
composer bench -- packages/barcode/tests/Benchmark
```
