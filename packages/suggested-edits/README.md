# phil/suggested-edits

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/suggested-edits/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/suggested-edits)

**Let members propose an edit to a message or a page that a reviewer accepts whole or change by change, even after the
content moved on.**

phil/suggested-edits lets a member who may not edit a content — an answer, a forum post, a wiki page — propose an edit
anyway. As on Stack Exchange, the suggestion carries a **mandatory summary** and waits in a **review queue**; as in
Google Docs or a GitHub review, the reviewer sees it as a difference, cut by `phil/text-diff` into words, lines,
paragraphs or HTML, and **accepts it whole or change by change**, or **rejects it with a reason**. Its author may
**withdraw** it while it waits.

A suggestion targets a whole content or **one block of a UJO document**: the application passes the block's text. The
content may change while the suggestion waits. The review is a **three-way merge**, token by token: the text the author
saw is compared with the text they propose and with the current text, and each change applies where the content left
its place alone — no token both changed, no insertion next to the other change. A change made where the content moved
is **stale**, as GitHub marks a suggestion on lines that changed; the others still apply, at their place in the current
text.

The library never writes the content. An acceptance gives the text the content becomes and the **co-author** to credit:
the application records the revision, and may grant reputation through `phil/reputation`. Nothing is opened by mistake:
the policy that says who suggests and who reviews has no default, and a member never reviews their own suggestion.

It is a plain PHP library on `phil/text-diff`, `psr/clock`, `psr/event-dispatcher` and `symfony/uid`.

## Status

| Part | State |
|---|---|
| A suggestion on a content or a UJO block, with a mandatory summary, ULID identifiers | Implemented and tested |
| Review by a three-way merge against the current content, token by token, with the tokenizers of `phil/text-diff` | Implemented and tested |
| Acceptance whole or change by change, with the merged text and the co-author to credit | Implemented and tested |
| Rejection with a reason, withdrawal by the author, no review of one's own suggestion | Implemented and tested |
| A review queue filtered by the policy; no default policy | Implemented and tested |
| Bounds on texts, waiting suggestions, edits searched for and pages | Implemented and tested |
| Erasure of a member; PSR-14 events with identifiers only | Implemented and tested |
| In-memory store | Implemented and tested |
| A Doctrine store, a Symfony integration, review screens in Stimulus | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Suggesting and reviewing](doc/suggesting.md) | Targets, suggestions, the three-way merge, accepting, rejecting, withdrawing, the queue, erasure. |
| [Integrating](doc/integrating.md) | Recording the revision, the suggested schema, reputation, the events. |
| [Extension points](doc/extension-points.md) | The ports and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that suggests. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/suggested-edits
```

```php
use Phil\SuggestedEdits\InMemorySuggestionStore;
use Phil\SuggestedEdits\SuggestedEdits;
use Phil\SuggestedEdits\Target;
use Symfony\Component\Clock\NativeClock;

$edits = new SuggestedEdits(new InMemorySuggestionStore(), $policy, new NativeClock());

$suggestion = $edits->submit('member-7', Target::of('answer:42'), 'The quick brown fox.', 'The quick red fox.', 'Colour fixed');

// Later, the answer was edited meanwhile:
$review = $edits->review($suggestion->id, 'A quick brown fox.');
$review->isOutdated();          // true: the content changed since
$review->changes[0]->applicable; // true: "brown" was left alone

$acceptance = $edits->accept($suggestion->id, 'moderator-1', 'A quick brown fox.');
$acceptance->text;       // "A quick red fox."
$acceptance->coauthor(); // "member-7"
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, `phil/text-diff`, `psr/clock`, `psr/event-dispatcher` and `symfony/uid`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
