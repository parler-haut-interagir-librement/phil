# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every type with the
inputs it accepts and refuses, every bound at its limit and one step beyond, defaults, missing and unknown values,
every operator, function and aggregate of the formula language with `null` and values of the wrong kind, every parse
error and its offset, the limits of a formula, the order of formulas and their cycles, the visibility rules of
formulas, kits by category and on request with their conflicts, exposures for each audience and permission, stored
values and secrets read back, and every refusal of the codec. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## The fuzz targets

`tests/Fuzz/formula.php` gives the parser sources nobody wrote: each is parsed or refused with `InvalidFormula`, whose
offset lies inside the source, and a parsed formula is computed on values and related records of every kind —
integers at their limits, huge floats, booleans, `null` — without throwing nor giving a number that is not finite.

`tests/Fuzz/codec.php` gives the codec stored definitions nobody wrote, as a field set and as a kit list: each is
decoded or refused with `InvalidEncoding`, never anything else; a definition it gives encodes to the same JSON twice,
and a field set validates an empty input.

In the monorepo, `composer fuzz` runs them from the seeds of `tests/Fuzz/corpus/formula` and `tests/Fuzz/corpus/codec`.

## The benchmark

`tests/Benchmark/CustomFieldsBench.php` validates a record of a hundred fields — texts, decimals, dates, choices and
twenty chained formulas —, the same record with the aggregates of a thousand related records, and decodes that field
set from its JSON. In the monorepo, `composer bench` runs it.
