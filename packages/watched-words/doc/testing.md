# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks each trick of evasion
and each setting that turns one off, whole words against words that hold them, phrases, wildcards and the lone star,
case-sensitive entries, regular expressions and the one that gives up, allowed words, the order of hits, every action
and outcome, overlapping rewrites, the bounds of every value, and every refusal of the codec. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## The fuzz target

`tests/Fuzz/scan.php` gives the scanner and the codec values nobody wrote. Read as a text, the input is scanned against
a fixed list: the scan must give a result whose hits cover their own text and whose segments and rewritten form come
out, or refuse a text that is not UTF-8 with `InvalidInput`. Read as a stored list, the codec must give a list or
refuse with `InvalidEncoding`, never throw anything else nor warn; a list it gives encodes to the same JSON twice,
compiles and scans a sample text. In the monorepo, `composer fuzz` runs it from the seeds of `tests/Fuzz/corpus/scan`.

## The benchmark

`tests/Benchmark/ScannerBench.php` scans a post of a few hundred words, with and without rewriting, and a text of
100 KB, the most a scanner reads by default, against a list of a thousand entries — nine hundred words, eighty phrases
and wildcards, twenty regular expressions — with every trick of evasion seen through; it also compiles that list and
decodes it from JSON. In the monorepo, `composer bench` runs it.
