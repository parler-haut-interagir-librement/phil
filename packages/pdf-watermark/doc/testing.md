# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. `tests/Fixtures/PdfBuilder` writes
the PDFs it reads: with a classic cross-reference table, with a cross-reference stream and object streams, with PNG
predictors, or hybrid. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

The fuzz target `pdf-stamp`, run by `phil-dev fuzz`, gives `Watermarker` any bytes, from the seeds of
`tests/Fuzz/corpus/pdf-stamp`: it must return a PDF that starts with those bytes, or throw `UnreadablePdf`, never
another error, a warning, a loop or a memory blow-up.

## Testing code that stamps

`Watermarker` is final and needs no double: give it a small PDF and check what it returns. The stamped PDF starts with
the original bytes, and holds the mark under `/Watermark`:

```php
$stamped = new Watermarker()->stamp($pdf, Mark::of('Zoé'));

self::assertStringStartsWith($pdf, $stamped);
```

To look at the result, open it in a viewer; on macOS, `qlmanage -t -s 800 -o . stamped.pdf` renders its first page
with its rotation.
