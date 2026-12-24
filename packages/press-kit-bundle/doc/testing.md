# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel and without a network; the stores are tested in memory and
on SQLite in memory. The functional suite, under `tests/Functional`, boots a small application — FrameworkBundle,
TwigBundle and the bundle, its kits in memory — and requests the page, the archive and the files, in English and in
French. In the monorepo, Infection holds the package at 100 % of covered mutants.

## Fuzzing

The fuzz target `press-kit-document` reads stored kits from JSON nobody wrote: it never fails but with
`InvalidPressKit`, and a kit it reads is written back as the same array. Run it with `phil-dev fuzz`; its seeds are in
`tests/Fuzz/corpus/press-kit-document`.
