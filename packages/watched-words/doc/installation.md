# Installation

```sh
composer require phil/watched-words
```

The package needs PHP 8.5 or later with `ext-mbstring`. It reads link addresses with `phil/url`, and folds Unicode
with PHP's `Normalizer`, from `ext-intl` or from `symfony/polyfill-intl-normalizer` when the extension is missing.

## A first scan

The application keeps its entries where it likes — a table, a settings column, a file — and builds a `WatchList` from
them. Each entry has an identifier of the application's choosing, so a settings page shows an error beside the entry
it concerns.

```php
use Phil\WatchedWords\Action;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\Scanner;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;

$entries = [];

foreach ($repository->watchedWords() as $row) {
    $entries[] = new WatchedWord(
        (string) $row->id,
        $row->pattern,
        Action::from($row->action),
        $row->argument,
        PatternKind::from($row->kind),
        $row->caseSensitive,
    );
}

$scanner = new Scanner(new WatchList($entries, $repository->allowedWords()));
```

Build the scanner once per list — it compiles the list — and keep it as long as the list does not change: one
`Scanner` serves every request of a long-running worker, since it keeps no state between two scans. `WatchedWord`,
`WatchList` and `ScanResult` are values.

```php
$result = $scanner->scan($comment->body);

$result->outcome();        // Outcome::Publish, Outcome::Hold or Outcome::Block
$result->isFlagged();      // tell the moderators
$result->tags();           // ['spoilers']
$result->segments();       // plain and link segments, for the renderer to escape
```

`Scanner::scan()` throws `Exception\InvalidInput` for a text that is not UTF-8, or longer than the scanner reads:
100,000 bytes by default. [Actions and outcomes](actions.md) says what each part of the result means.

## Checking an entry when it is saved

`new WatchedWord(...)` checks the entry and throws `Exception\InvalidInput`, whose `entry` property names it: a
pattern without letters, a phrase of more than eight words, a regular expression that does not compile or that matches
an empty text, a link that is not an absolute http or https address. `new WatchList(...)` refuses two entries with one
identifier. A settings page builds the entry from the form and shows the message beside the field.

`Scanner::test($entry, $sampleText)` tries a draft entry on a sample text before it is saved, with the site's evasion
settings as its third argument, and gives the same `ScanResult` as a real scan.
