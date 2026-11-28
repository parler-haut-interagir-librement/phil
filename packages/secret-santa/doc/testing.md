# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. Randomness comes from seeded
engines, so every test gives the same result on every run. It checks that every allowed single loop and every allowed
complete draw of four people comes out, that the order of the participants changes nothing, the exact draws of a fixed
seed, each step of a repair and the givers it names, the bounds of every value, and every refusal of the codec. In the
monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

`tests/Fuzz/codec.php` gives the codec values nobody wrote: it must give a draw or rules, or refuse with
`InvalidEncoding`, never throw anything else nor warn. A draw it gives is encoded and decoded again, then mended after
a withdrawal and a late arrival; rules it gives draw their own participants under each policy. In the monorepo,
`composer fuzz` runs it from the seeds of `tests/Fuzz/corpus/codec`.

## The benchmark

`tests/Benchmark/DrawerBench.php` measures a draw of a thousand participants in households of four, the most one draw
holds; the same thousand with half of them in one group, where every shuffle fails and the matching and the joining of
loops do the work; a withdrawal mended; and a stored draw of a thousand decoded. In the monorepo, `composer bench` runs
it.
