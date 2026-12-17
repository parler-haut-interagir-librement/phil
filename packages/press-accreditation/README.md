# phil/press-accreditation

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/press-accreditation/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/press-accreditation)

**Accredit the media at an event: requests with links to published work, decisions with their reason and audit
trail, one appeal to another reviewer, a reduced view for the badges and the door, the coverage kept, and every
request purged after the event.**

phil/press-accreditation is a plain PHP library.

A festival, a convention, a launch: reporters, photographers and creators ask to cover it, a reviewer accredits them
or refuses with a reason, the door checks their badge, and after the event the organiser gathers what was published.
The library keeps the press desk of an event — what it accredits, each request and every step since, the badges it
issued, the coverage — and gives each reader what they act on.

A request names the person by the application's opaque id and by the name for their badge, their outlet, their role,
where the coverage will appear, and links to their published work. The reviewer reads them, then approves or refuses
with a reason from a closed list; the links are dropped at the decision, and the step keeps who decided, when and why.
A refusal or a withdrawal is appealed once, with the links again, and decided by another reviewer. Each role may have
its places, such as the photographers' pit.

The desk asks only what accreditation needs: links to work already public, never an identity document, no free text.
The door reads the badges — number, name, outlet, role — and nothing more. Some days after the event, the desk drops
every request and keeps the coverage, which names outlets only.

The library holds no state and reads no clock: the application stores the desk, as JSON, and gives it each moment.

## Status

| Part | State |
|---|---|
| `PressDesk`: policy, requests, badges and coverage, always valid; its decisions | Implemented |
| `AccreditationRequest` and `Step`: a request and its audit trail, each step following the one before it | Implemented |
| `AccreditationPolicy`: the roles accredited, the proofs asked, the last day to ask, the places of each role | Implemented |
| `Role`, `Medium`, `Status` and `Reason`: closed lists, written by their values | Implemented |
| The review queue, the badges and the list at the door, the counts by status | Implemented |
| The appeal, once, decided by another reviewer; the badge given back after a withdrawal appealed | Implemented |
| The coverage published after the event, kept under the outlet | Implemented |
| The purge after the event, the export and the erasure of a request | Implemented |
| `PressDeskJson`: the stored form of a desk, strict, each error with its place | Implemented |
| A Symfony bundle: storage, forms, printed badges, the press kit, the purge on a schedule | Not in this package |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Requests, decisions, appeals, places, badges, coverage and storage. |
| [Privacy](doc/privacy.md) | What is asked, who reads what, the purge after the event, the export and the erasure. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/press-accreditation
```

```php
use Phil\PressAccreditation\{AccreditationPolicy, Medium, PressDesk, Reason, Role};

$desk = PressDesk::of('summer-fest', new DateTimeImmutable('2027-06-13'), new AccreditationPolicy(capacity: ['photographer' => 12]))
    ->submit('u-104', 'Ana Silva', 'Le Devoir', Role::Photographer, [Medium::Online, Medium::Print], ['https://www.ledevoir.com/culture/123'], new DateTimeImmutable('2027-05-01T10:00:00-04:00'))
    ->approve('u-104', 'staff-7', new DateTimeImmutable('2027-05-02T09:30:00-04:00'));

$desk->badges();             // #1, Ana Silva, Le Devoir, photographer: no proof, no history
$desk->hasAccess('u-104');   // true: open the press kit
$desk->withCoverage('u-104', 'https://www.ledevoir.com/culture/456', Medium::Online);
```

## Requirements

PHP 8.5 or later, with the mbstring extension, and phil/url.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
