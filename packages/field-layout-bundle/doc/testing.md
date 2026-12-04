# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel: the form type on a form factory of its own, the sources on
temporary files, the context on stub providers. The functional suite, under `tests/Functional`, boots a kernel with
FrameworkBundle, TwigBundle and the validator, renders the form and submits it. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The lock controller runs under the test runner of Node.js, Stimulus resolved to a stub:

```sh
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

## Benchmarks

`tests/Benchmark/FieldLayoutTypeBench.php` measures the paths of an edit page on a layout of a hundred placements in
five tabs, a third shown under a condition and a third locked under one: the layout read from its YAML text, read again
from the cache of a worker, its form built and viewed, and its form built and submitted.

## Fuzzing

The fuzz target `layout-file` reads any text as YAML and as JSON: each is read as a layout, or refused as an
`UnreadableLayout` or by the library, never with another error.

```sh
composer fuzz -- layout-file --budget=60
```
