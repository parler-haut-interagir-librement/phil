# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every bound at its
limit and one step beyond, every unsafe character of a text, every kind of link target accepted and refused, periods
at their first and last instant across time zones, every condition of an audience alone and together, paths at and
beside a segment boundary, language variants, the fingerprint against what changes it and what does not, the board's
placements and each refusal, the choice among levels and within a level, the next change, and dismissals added,
replaced, dropped past the limit, pruned and read back from damaged texts. In the monorepo, Infection holds the
package at 100 % of covered mutants.

## The fuzz target

`tests/Fuzz/dismissals.php` gives `Dismissals::fromString()` stored texts nobody wrote: each gives dismissals without
throwing and within the limit of keys, their stored text reads back to the same keys, and their keys check against
announcements built from them. In the monorepo, `composer fuzz` runs it from the seeds of
`tests/Fuzz/corpus/announcement-bar-dismissals`.

## The benchmark

`tests/Benchmark/AnnouncementBarBench.php` builds a full board of 500 targeted announcements and measures one page on
it: a visitor's 50 dismissals read from their stored text, the announcement chosen, every announcement shown listed and
the dismissals pruned, and the next change. In the monorepo, `composer bench` runs it.
