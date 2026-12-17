# phil/page-protection

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/page-protection/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/page-protection)

**Keep vandals off a page: protect editing, moving, deleting or creating, each at its own level, with a reason, an end,
a journal and a cascade to included pages.**

phil/page-protection freezes a page during an edit war, keeps a main page from being renamed or deleted, or keeps a
title from being created again. As in MediaWiki, each **gesture** — editing, moving, deleting, creating a title — has
its own protection and its own level, at most one per page and gesture; protecting again changes it. Every protection
has a **reason**, mandatory, and may have an **end**: it holds from its start, included, to its end, excluded, and the
purge removes it once ended. Each change goes to the **journal** — protected, changed, lifted, expired.

The **levels are rules** of `phil/rules`, read on the condition types of `phil/content-access`: a semi-protection asks
for a trust level held as a feature (`trust:2`), a full protection for a role, a page kept for supporters for a
membership or a subscription. The catalogue holds from 1 to 32 levels, **ranked by their order** alone, never by a
number.

Every protection that holds is passed, the strictest first: an administrator may fail a softer level whose rule asks
for something else. The decision shows the protection that stops the person, or the strictest when they pass —
"protected, but you may edit". A protection of editing may **cascade** to the pages its page includes: the decision
follows the including pages up to 8 levels and 256 pages, each page once even in a loop, and reads their protections
with the page's own in one call to the store.

Safe by default: a level that left the catalogue is stricter than every other, and its protection refuses everyone
until a person of the strictest level changes or lifts it. Nobody keeps others from what they cannot do themselves:
protecting asks to pass the level of the people who protect, the level set and the level of the protection in place.

It is a plain PHP library on `phil/content-access`, `phil/rules`, `psr/clock` and `psr/event-dispatcher`. Reading a
page stays with `phil/content-access`; the edits that wait for a review belong to `phil/suggested-edits`.

## Status

| Part | State |
|---|---|
| One protection per page and gesture: editing, moving, deleting, creating a title | Implemented and tested |
| Levels that are rules on the conditions of content access, ranked by their order | Implemented and tested |
| Mandatory reason, optional end, journal of every change, purge of the ended ones by batches | Implemented and tested |
| Every holding protection passed, the strictest first; each level evaluated once per decision | Implemented and tested |
| Cascade of editing to the included pages, 8 levels and 256 pages, read in one call | Implemented and tested |
| Retired levels refuse everyone; nobody protects beyond what they pass | Implemented and tested |
| PSR-14 events with identifiers only; erasure of a member by a replacement | Implemented and tested |
| In-memory store, journal and inclusions | Implemented and tested |
| A Doctrine store, a journal to `phil/audit-bundle`, a catalogue in YAML, a Symfony bundle | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the services. |
| [Protecting pages](doc/protection.md) | Gestures, levels, deciding, protecting, lifting, the cascade, the journal, the purge. |
| [Extension points](doc/extension-points.md) | The ports and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests and benchmark, and how to test code that protects. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/page-protection
```

```php
use DateTimeImmutable;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryJournal;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels;
use Phil\PageProtection\ProtectionDecider;
use Phil\PageProtection\Protections;
use Phil\Rules\Condition\Leaf;
use Symfony\Component\Clock\NativeClock;

$levels = new Levels(
    Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
    Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
);
$store = new InMemoryProtectionStore();
$entitlements = new InMemoryEntitlements();
$clock = new NativeClock();

$protections = new Protections($store, new InMemoryJournal(), $levels, $entitlements, $clock);
$protections->protect('page:42', Gesture::Edit, 'autoconfirmed', 'Edit war', Viewer::member('member-1', ['admin']), new DateTimeImmutable('+7 days'));

$decision = new ProtectionDecider($store, $levels, $entitlements, $clock)->decide('page:42', Gesture::Edit, Viewer::member('member-2'));
$decision->allowed;            // false: member-2 holds no trust level
$decision->protection?->reason; // "Edit war"
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, `phil/content-access`, `phil/rules`, `psr/clock` and `psr/event-dispatcher`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
