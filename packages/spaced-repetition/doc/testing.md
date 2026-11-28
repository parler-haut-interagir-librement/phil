# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every formula against
its published expression and the worked figures of the default weights — 90 % of recall after `stability` days, the
interval equal to the stability at a retention of 90 % —, every transition of the four states, the steps, the spread
at both ends of its range, the bounds of every value and every refusal of the codec. In the monorepo, Infection holds
the package at 100 % of covered mutants.

## The fuzz target

`tests/Fuzz/codec.php` gives the codec values nobody wrote: it must give a card or a log, or refuse with
`InvalidEncoding`, never throw anything else nor warn. A card it gives is then previewed, reviewed and queued, and every
outcome encoded and decoded again. In the monorepo, `composer fuzz` runs it from the seeds of `tests/Fuzz/corpus/codec`.

The fuzzer writes the inputs it finds next to the seeds, named after the md5 of their content, and may replace a seed
with a shorter input that reaches the same code. `tests/Fuzz/corpus/.gitignore` keeps those inputs out of git: only
the files named `seed-*` are versioned, a found input worth keeping is renamed `seed-<n>.txt`, and
`git restore tests/Fuzz/corpus` brings back a replaced seed.

## The benchmark

`tests/Benchmark/SchedulerBench.php` measures the hot paths of a busy course: a hundred thousand reviews in a row, as a
replay under new weights does; the queue of a learner holding a hundred thousand cards, the most one call reads by
default; and decoding ten thousand stored cards. In the monorepo, `composer bench` runs it.
