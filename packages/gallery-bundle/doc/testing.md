# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
node --test tests/js
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network: the clock is Symfony's `MockClock`,
the albums are kept in memory or by Doctrine on SQLite in memory, and one contract holds both repositories to the same
behaviour. The capture dates are read from JPEG images the tests write, with their EXIF. The computations of the
Stimulus controller run under Node's test runner. In the monorepo, Infection holds the package at 100 % of covered
mutants.

## Fuzzing

The fuzz target `gallery-smart-rule` reads any bytes as the JSON of a stored smart rule: refused with
`InvalidGallery`, or read as a rule that writes itself back the same. Its seeds live in
`tests/Fuzz/corpus/gallery-smart-rule`.

```sh
vendor/bin/phil-dev fuzz gallery-smart-rule
```
