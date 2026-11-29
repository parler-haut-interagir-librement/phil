# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks every setting of a
placement and every name and text at its limit and one step beyond, the rows of a tab, field sets imported under
prefixes with their rules renamed, the reading order of the rules and every refusal of a layout, the type check, every
key and refusal of the definition reader and the definition written back, the layout read from attributes, and the
decision on submissions: hidden, read-only and editable placements, always-saved ones, left-out handles, context
variables and what the rules after each placement read. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## The fuzz target

`tests/Fuzz/layout.php` gives the definition reader layouts nobody wrote, as JSON: each is read or refused with
`InvalidLayout`, never anything else; a layout it reads writes a definition it reads back to the same definition, and
the judge decides an empty submission on it. In the monorepo, `composer fuzz` runs it from the seeds of
`tests/Fuzz/corpus/layout`.

## The benchmark

`tests/Benchmark/FieldLayoutBench.php` reads a layout of five hundred placements in ten tabs, a third of them shown
under a rule and a third locked under another, and judges a full submission on it. In the monorepo, `composer bench`
runs it.
