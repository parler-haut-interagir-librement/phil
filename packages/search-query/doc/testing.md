# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Area | What is covered |
|---|---|
| Words, phrases, exclusions | Spaces of every width, punctuation, each pair of quotation marks, marks never closed, what touches an exclusion |
| Filters and labels | Each kind of value and its bounds, comparisons and ranges, `today` late in the evening, options, what is left out and why |
| Places | Accents in one and in two code points, emoji, a text cut at its limit |
| Accents | The same text composed or not asks the same and has the same problems, names and choices declared in two code points, texts longer once composed |
| Queries | Selections, options, clauses added and removed, each query written and read again the same |
| Problems | Each message in English and in French, with the same parameters |
| Hostile texts | Bytes that are not UTF-8, a very low `pcre.backtrack_limit`, the time taken by the worst texts at the largest limits |

The suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds the
package at 100 % of covered mutants.

## Fuzzing

The parser has a fuzz target, run on input nobody wrote from the seeds of `tests/Fuzz/corpus/search-query`. It throws
nothing, keeps within its limits, gives each problem its place in the typed text, reads the same whether accents are
composed or not, and writes a query that asks the same once read again. From the monorepo root:

```sh
composer fuzz -- search-query
```

## Testing your own code

Parse a text written by hand and give the parser a fixed instant, so that `today` is always the same day. A `Query` can
also be built from clauses, without a parser.
