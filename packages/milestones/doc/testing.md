# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every bound at its
limit and one step beyond, identifiers accepted and refused, thresholds and percents near a huge threshold, the day of
a goal around its start, at midnight, across time zones and changes of offset, the order of milestones, advancing at
and below a threshold, events given once, a counter going down, unlocks by administration, closing, the progress of a
goal at each stage, hidden milestones and reward terms, the stored unlocks read back and every kind of damaged text
refused, and production thresholds around their deadline. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## The fuzz target

`tests/Fuzz/unlocks.php` gives `Unlocks::fromString()` stored texts nobody wrote: each gives unlocks within the limit
or the library's own exception, their stored text reads back to the same unlocks, and a goal built from their
identifiers is complete. In the monorepo, `composer fuzz` runs it from the seeds of
`tests/Fuzz/corpus/milestones-unlocks`.

## The benchmark

`tests/Benchmark/MilestonesBench.php` builds a goal of 200 milestones and measures its stored unlocks read back, the
counter advanced and the unlocks stored again, and the progress a goal page shows. In the monorepo, `composer bench`
runs it.
