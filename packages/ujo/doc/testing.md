# Testing

## The library's tests

The suite `tests/Unit` checks every type with data-driven cases: its least data completed with defaults, its full
data kept in order, each required value, each bound, each choice, each length and form, each older form read, and the
exact HTML and text of each type and tune. The sanitizer is tested on the tricks a fragment can hold — scripts in any
case, encoded addresses, misnested and unclosed elements, quotes in attributes.

From the monorepo root:

```sh
vendor/bin/phpunit packages/ujo/tests
```

The library is held to 100 % covered mutation score by Infection.

## Fuzzing

The fuzz target `ujo` gives the decoder and the renderers inputs nobody wrote, from the seeds of
`tests/Fuzz/corpus/`: a document either decodes and renders, or fails with an exception of the library. From the monorepo root:

```sh
composer fuzz -- ujo
```

The fuzz target `ujo-inline` holds the inline sanitizer to its budgets, and its output unchanged by a second pass. The
target `ujo-inline-browser` reads each profile's output with the HTML5 parser of PHP, `Dom\HTMLDocument`, the one
browsers follow: it finds there only the elements a tool of the profile writes, each attribute one the tool keeps with
a value its type keeps unchanged. What the sanitizer reads with regular expressions is thus checked against what a
browser builds of what it writes.

```sh
composer fuzz -- ujo-inline ujo-inline-browser
```

### Against symfony/html-sanitizer

`tests/Fuzz/differential/inline-symfony.php` gives the same inputs to the inline sanitizer and to
symfony/html-sanitizer, configured as close to the `rich` and `raw` profiles as it allows, reads both outputs as a
browser does, and counts what differs: the text a reader sees, the elements, and what a browser would run. The first
divergences of each kind are reduced to the shortest input that still diverges. It changes nothing and is run by hand,
from the monorepo root, with a number of inputs and a seed:

```sh
php packages/ujo/tests/Fuzz/differential/inline-symfony.php 100000 109
```

Neither side has written anything a browser would run. Where the texts still differ, the sanitizer reads as a browser
does and symfony/html-sanitizer does not — a NUL a browser ignores, kept as U+FFFD; an unclosed `<title>` or
`<plaintext>` that takes in the end of the page Symfony parses it into — or the fragment ends inside a tag, `a<b`,
which a browser drops and the sanitizer keeps as text.

## Benchmarks

`UjoBench` decodes, checks and renders documents of 10, 100 and 1 000 blocks of every common type, and a paragraph of
inline tags nested 1 000 and 5 000 deep; each step grows with the number of blocks, never with its square. A document
rendered as the normalizer returned it is not checked again. From the monorepo root:

```sh
composer bench -- packages/ujo/tests/Benchmark
```

## Testing code that stores documents

Normalize in the test what the editor would send, and compare canonical forms:

```php
$ujo = new Ujo();
$stored = $ujo->encode($ujo->decode($postedJson));

self::assertSame('<p class="ujo-paragraph">Hello <b>world</b></p>', $ujo->toHtml($stored));
```

A document built by hand does not need ids from an editor: any identifier of 1 to 64 letters, digits, `_` or `-`,
unique in the document, will do.
