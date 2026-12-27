# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every policy setting at
its limits and one step beyond, every ticket identifier and state with its times, every refusal and its order, calls by
seats with and without filling the gaps, boarding groups up to the last one, calls out of turn, every transition allowed
and refused, the return window at its last second, requeues up to the policy's limit, estimates on the configured and
the measured pace at the edges of the window, reminders by position, by wait and by group, clocks behind, steps back and
their limit, under two requests at once and over random lines where nobody may gain a place, restored lines and each
refusal, the figures by day and their CSV, ticket codes typed every way, and every refusal of the codec, with its size
and depth limits. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

`tests/Fuzz/codec.php` gives the codec stored lines nobody wrote: each is decoded or refused with `InvalidEncoding`,
never anything else; a line it gives encodes to the same JSON twice, its waiting tickets are estimated, reminded,
expired and called without throwing, and a step back leaves a line that decodes. In the monorepo, `composer fuzz` runs
it from the seeds of `tests/Fuzz/corpus/virtual-queue-line`.

## The benchmark

`tests/Benchmark/VirtualQueueBench.php` builds a line of 5,000 tickets in groups of 500, a fifth of them served, and
measures one request on it: decoding, an estimate for the last ticket, the reminders due, and a call saved back. In the
monorepo, `composer bench` runs it.
