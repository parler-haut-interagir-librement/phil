# phil/search-query

**Read what people type in a search box: words, phrases, exclusions and the filters you declare, with every mistake located.**

phil/search-query is a plain PHP library. It turns `dice "solo game" -kids type:page,news date:>=2026` into words,
phrases and filters your search engine can use. It searches nothing itself and builds no SQL.

- **Any text is accepted**: a typed text never throws. What cannot be read is left out, and the rest is kept.
- **Every mistake has its place**: a problem says what is wrong and where, in the units a browser counts, so that the
  caret falls on the right character, accents and emoji included. Its message exists in English and in French.
- **However accents are written**: “é” in one code point or in two is the same letter, in what people type and in what you
  declare.
- **All, at least one, none**: `tag:a tag:b`, `tag:a,b` and `-tag:a`, given together for each field.
- **Only your fields**: a name you did not declare stays a word, so `12:30` and `https://example.org` are still found.
- **Bounded**: a text costs what its limits allow, never what it asks. The parser is fuzzed, and its worst texts timed.

## Status

| Part | State |
|---|---|
| Words, phrases, exclusions | Done |
| Fields: text, choice, flag, number, date, path | Done |
| Labels between brackets, `[level>5]` | Done |
| Problems with their place, in English and in French | Done |
| A query written back as text | Done |
| `OR` between words, groups in parentheses, wildcards | Not supported |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the translations. |
| [Syntax](doc/syntax.md) | What people may type, and how it is read. |
| [Usage](doc/usage.md) | Declaring fields, reading a query, showing its problems, links that change it, bounds. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/search-query
```

```php
use Phil\SearchQuery\Field;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Syntax;

$parser = new QueryParser(new Syntax([
    Field::text('tag')->named('étiquette'),
    Field::choice('type', ['page', 'news']),
    Field::date('date'),
]));

$query = $parser->parse('dice "solo game" -kids type:page,news date:>=2026');

foreach ($query->texts() as $text) {
    // $text->text, $text->phrase, $text->excluded
}

$types = $query->selection('type'); // $types->all, $types->any, $types->none

foreach ($query->problems as $problem) {
    // $problem->message(), $problem->span->utf16Offset
}
```

## Requirements

PHP 8.5 or later, with `mbstring`, and `symfony/polyfill-intl-normalizer` 1.43.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
