# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every bound at its
limit and one step beyond, identifiers accepted and refused, text that is not UTF-8, the percent read at the start, in
a block without text, at the end and beyond a block's text, the characters and minutes left rounded up, the quote a
position takes from the document, each way a position is found again (exact, moved before or after, on a tie, in
another block, clamped, lost), the start and completion events and their order, a completion percent below 100, a
late position from a second device, resuming, and the stored progress read back and every kind of damaged text
refused. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

`tests/Fuzz/progress.php` gives `Progress::fromString()` stored texts nobody wrote: each gives progress within its
bounds or the library's own exception, its stored text reads back to the same text, and resuming it in a small document
gives a position that document holds, or a lost one. In the monorepo, `composer fuzz` runs it from the seeds of
`tests/Fuzz/corpus/reading-progress-stored`.

## The benchmark

`tests/Benchmark/ReadingProgressBench.php` builds a book of 5,000 paragraphs and measures the document built from its
blocks, a position recorded and its progress stored again, and the last position found again once its paragraph is
gone, which searches every block. In the monorepo, `composer bench` runs it.
