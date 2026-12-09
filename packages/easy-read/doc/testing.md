# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers, locales,
fingerprints, content items, texts and audiences and their bounds, the reading of paragraphs, sentences and words, each
rule at each level and in each language, the checker, its own rules and its bound of findings, the report and its
measures, drafts and revisions, submission and its justifications, reviews and their roles, validation and
supersession, the logo, the state of the source, withdrawal, the reads and their bounds, the export of a member's data,
forgetting a content item or a member, the events, and the in-memory store. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The fuzz target `easy-read-check`, under `tests/Fuzz`, gives the checker any text at both levels, in French and in
English: it gives a report or refuses the text with `InvalidVersion`, never more than 1 000 findings, each from a rule
of the checker, placed in a paragraph of the text, its excerpt within 80 characters. The benchmark `EasyReadBench`
measures a page of 12 000 words checked in plain language and in easy read.

## Testing code that uses versions

Build `EasyRead` on an `InMemoryEasyReadStore` with Symfony's `MockClock`:

```php
$easyRead = new EasyRead(new InMemoryEasyReadStore(), new MockClock('2026-12-05 10:00:00'));

$version = $easyRead->draft('ana', new ContentRef('page', '42'), 'r1', Level::PlainLanguage, 'fr', new Audience('Parents', ['Long sentences']), 'Vous recevez une lettre.');
$easyRead->submit($version->id);
$easyRead->review('editor', $version->id, ReviewerRole::Editor, true);

self::assertSame(Status::Validated, $easyRead->version($version->id)->status);
```
