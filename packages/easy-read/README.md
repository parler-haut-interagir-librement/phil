# phil/easy-read

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/easy-read/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/easy-read)

**Plain-language and easy-read versions of a content item, written for a named audience, checked by measurable rules,
and validated by an editor and by its readers.**

phil/easy-read keeps the simpler versions of a page, a lesson, a notice or any content item of the application, at two
levels kept apart:

- **Plain language**, after ISO 24495-1:2023 and CAN-ASC-3.1:2025, the plain-language standard of Accessibility
  Standards Canada: a text its intended readers find, understand and use the first time. An editor validates it.
- **Easy read**, after the European easy-to-read rules of Inclusion Europe: short sentences, one idea per line, digits,
  no capitals or special characters, for readers with an intellectual disability or learning difficulties. It is
  validated only once readers it is written for checked it, and only then may it carry the easy-to-read logo.

A version starts from its **audience**: who it is written for, and what stands between them and the source, as
CAN-ASC-3.1 asks before a word is written. **Measurable rules** then check the text, as a prose linter does, rather than
one readability score, which the formulas made for English do not give for French: the length of sentences and
paragraphs, long words, words in capitals, and, in easy read, numbers in words and special characters, with the
passive voice to add. What a rule still finds is revised or **justified** before the version is submitted. **Reviews** validate
it; the author of a text never reviews it. A tool may draft the text when its declaration is named, but only people
validate it. A validated version records the **state of the source** it was written from, so a page knows when the
source changed since.

It is a plain PHP library on `psr/clock`, `psr/event-dispatcher` and `symfony/uid`. The versions live in a store behind
one interface, in memory for tests and scripts. It holds no state between calls and runs in a worker. The forms, the
pages, the database tables and who belongs to a panel of readers belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| Two levels, plain language and easy read, kept apart | Implemented and tested |
| The audience and its barriers, required by every version | Implemented and tested |
| Seven measurable rules with limits by level, French and English, with a fuzz target | Implemented and tested |
| A checker that takes the application's own rules, and its report with the measures of the text | Implemented and tested |
| Drafts, revisions, submission with a justification for each rule that still finds something | Implemented and tested |
| Reviews by an editor and by readers, rejection with a comment, validation, the easy-to-read logo | Implemented and tested |
| Drafts by a tool named by their declaration; authors and revisers never review their text | Implemented and tested |
| The state of the source: a version written from an older one is not current | Implemented and tested |
| Supersession, withdrawal with its reason, events with identifiers only | Implemented and tested |
| The export of a member's data; forgetting a content item or a member | Implemented and tested |
| In-memory store | Implemented and tested |
| A Symfony bundle: Doctrine store, forms, the version beside its source in Twig | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Levels and rules](doc/levels-and-rules.md) | The two levels, the audience, each rule and its limits, and the report. |
| [Workflow](doc/workflow.md) | From the draft to the validated version: justifications, reviews, tools, the source, a member's data. |
| [Extension points](doc/extension-points.md) | The ports, rules, events and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that uses versions. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/easy-read
```

```php
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\ReviewerRole;
use Symfony\Component\Clock\NativeClock;

$easyRead = new EasyRead(new InMemoryEasyReadStore(), new NativeClock());
$page = new ContentRef('page', '42');

$version = $easyRead->draft('ana', $page, EasyRead::fingerprint($source), Level::EasyRead, 'fr', new Audience(
    'Parents of a new pupil',
    ['Long sentences', 'French is not their first language'],
), "Vous recevez une lettre.\nLisez la lettre.");

$easyRead->check($version->id)->rules();   // the rules that still find something
$easyRead->submit($version->id);
$easyRead->review('editor-1', $version->id, ReviewerRole::Editor, true);
$easyRead->review('reader-1', $version->id, ReviewerRole::Panel, true);

$easyRead->current($page, Level::EasyRead, 'fr', EasyRead::fingerprint($source))?->mayCarryEasyReadLogo(); // true
```

## Requirements

PHP 8.5 or later with `ext-mbstring`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
