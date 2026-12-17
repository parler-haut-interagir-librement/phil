# phil/matchmaking-bundle

**Find partners as a use of listings: criteria, approximate or online location, introductions with mutual consent, minimum age with guardian consent, listing expiry and optional response time display.**

phil/matchmaking-bundle is a Symfony bundle that makes a search for partners one kind of `phil/listings` listing: a
member posts what they look for, others find it by criteria and place, and the two are put in touch only once both
agreed.

- **Criteria.** A search carries typed criteria — choices, ranges, flags the application defines — and a searcher's
  wanted criteria must all meet the listing's.
- **An approximate place, or online.** A listing is online, or in an area everyone sees with an exact place shown only
  to the partners its author accepted. A searcher looks online, near one area, or near one area or online; areas
  meet whatever their case.
- **Introductions with mutual consent.** Responding is the partner's consent, accepting is the author's; only then does
  `PartnersIntroduced` tell the application it may open a conversation. Withdrawing an accepted response ends the
  introduction with `IntroductionEnded`.
- **At once, or on application.** Each search takes its responses at once — a response the rules admit introduces
  the members on the spot — or as applications the author answers within 7 days; past the deadline, the sweep lets an
  application lapse. A declined candidate alone reads the reason, picked from a closed list.
- **Attendance for the organizer only.** The author notes whether an introduced partner came, was excused or absent;
  nobody else reads it, and no score is ever shown.
- **Response time on activation.** When the site turns it on and an author opts in, a search shows how long its
  author usually takes to answer: the median of their latest decisions.
- **A search that widens.** A widening search runs its steps as the searcher waits — the same area first, then the
  region, then online — and adds the partners each wider step finds.
- **Contacts exchanged by QR code.** A member shows a short-lived signed code; another scans it and confirms. Each may
  then see the other's contact and keep a private note; either may forget the exchange.
- **Minors only with a guardian.** Every step first asks whether the member may take part: through
  `phil/guardian-consent`, a minor below the age of consent only once a guardian consented to the feature, checked
  again when the introduction is made; or, on a site for adults only, a member of known age at least the adult age.
  A listing's minimum age, and the kind's, still apply, and an unknown age meets none.
- **Expiry.** A search lives 30 days by default; the sweep expires it, and reminds its author once before, while it
  may still be extended.
- **Bounded.** One search reads at most 1 000 visible listings and shows at most 100; one sweep reads at most 1 000
  listings and 1 000 applications.

It keeps no state between calls and is safe in a long-running worker. The application gives its block list and its
members' ages; the bundle keeps the listings, responses, their records and the exchanges of contacts in four Doctrine
DBAL tables, or in the application's own stores, or in memory for tests.

## Status

| Part | State |
|---|---|
| `Matchmaking`: draft, submit, edit, extend and close a search for partners | Implemented and tested |
| `Matchmaking::search()`: criteria, place, own listing, blocks, minimum age, limit, bounded reading | Implemented and tested |
| `PlacePreference`: online, near an area, near an area or online, areas compared case-folded | Implemented and tested |
| Responses and introductions with mutual consent, `PartnersIntroduced` and `IntroductionEnded` | Implemented and tested |
| `Participation` through `phil/guardian-consent`, or for adults only | Implemented and tested |
| `Matchmaking::sweep()` and `phil:matchmaking:sweep`: expiry, one reminder before it, lapsed applications | Implemented and tested |
| Acceptance at once or on application, deadline, decline reason read by the candidate only | Implemented and tested |
| Attendance read by the organizer only, response time on activation | Implemented and tested |
| `Matchmaking::searchWidening()`: steps run as the searcher waits | Implemented and tested |
| `ContactCards`: contacts exchanged by QR code signed by Symfony's `UriSigner`, private notes, forgetting | Implemented and tested |
| Stores through Doctrine DBAL, their tables added to the schema of the ORM's migrations | Implemented and tested |
| Stores in memory | Implemented and tested |
| The bundle: configuration `phil_matchmaking`, services, command | Implemented and tested |
| Fuzz targets on what a search form and a scanned code hand the bundle, and a benchmark | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the services the application gives. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Matchmaking](doc/matchmaking.md) | Posting, searching, responding, applications, attendance, response time, widening searches, contacts by QR code and expiry. |
| [Extension points](doc/extension-points.md) | The services to replace, the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz targets and its benchmark. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\MatchmakingBundle\PhilMatchmakingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_matchmaking.yaml
phil_matchmaking:
    kind: partners
    participation: guardian_consent
```

```php
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;

$found = $matchmaking->search($member, new PartnerQuery(
    Criteria::of([Criterion::choice('language', ['fr'])]),
    PlacePreference::nearOrOnline('Montréal'),
));
```

## Requirements

PHP 8.5 or later and Symfony 8.2.2 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
