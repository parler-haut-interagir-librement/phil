# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every rule of the model
and every refusal with its message, the choices a reader sees — locked, hidden, used, fallback —, each effect, the
history bound, the adoption of a reading of an earlier revision, each kind of finding of the checker on graphs built
for it and on a chain of 5,000 nodes, every member of both JSON forms, and Twee read, written and read back. In the
monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz targets

- `tests/Fuzz/story.php` gives the JSON readers values nobody wrote: they give a story or a reading, or refuse with an
  exception of the library, never throw anything else nor warn. A story they give writes back to the same text, is
  checked, started and offered; a reading encodes back to what it decodes to.
- `tests/Fuzz/twee.php` gives the Twee reader sources nobody wrote: it gives a story or refuses, and a story it gives
  is checked and, when the writer accepts it, written as Twee that reads back to the same Twee.

In the monorepo, `composer fuzz` runs them from the seeds of `tests/Fuzz/corpus/story` and `tests/Fuzz/corpus/twee`.

## The benchmark

`tests/Benchmark/StoryGraphBench.php` measures the hot paths: a thousand choices taken in a row through gated
choices, the reading encoded and decoded at each step; the check of a story of ten thousand nodes and thirty thousand
choices, the largest the default limits allow; reading that story from its JSON form; and reading a Twee source of two
thousand passages. In the monorepo, `composer bench` runs it.
