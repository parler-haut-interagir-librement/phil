# phil/elections-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/elections-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/elections-bundle)

**Moderator elections over phil/poll-bundle: nominations, a questionnaire, a primary when many stand, a ballot counted
by single transferable vote, a count checked by scrutineers, a journal of decisions.**

phil/elections-bundle runs the elections a community holds to choose its moderators, or any small board, on the
ballots of `phil/poll-bundle`. An **election** of a **scope** — a forum, a team — fills one to twenty **seats**. Its
managers prepare it as a draft, then announce it; from then on it follows its **schedule**:

1. the **nominations** open: members **stand**, under the name shown on the ballot, with a statement;
2. the nominations close: the candidates answer the **questionnaire**, up to ten questions the managers set;
3. when the schedule holds a **primary** and more candidates stand than its finalists, the members approve those they
   want on the ballot; the finalists approved most stay, with all those tied for the last place;
4. the **ballot** opens: voters rank the candidates, as many as they wish; the ballot closes by itself;
5. the **scrutineers** see the **count**, round by round, and **publish** it; everyone then sees the result.

The candidates standing when the ballot opens become the options of a poll of phil/poll-bundle, counted by the single
transferable vote of Meek over the seats, in exact numbers, every round published; they are declared in an order
**drawn by lot**, which is the order of the ballot and the last resort of a tie. With no more candidates than seats,
they are **acclaimed** without a ballot. Ballots are **anonymous** by default: each is kept apart from its voter and
changed only by the receipt given with it.

The application's **policy** says who manages, who may stand and who may vote — a reputation, a seniority — and who
scrutinizes; whatever it says, **a member who stood in an election neither manages nor scrutinizes it**, and the poll
of an election is managed by the election alone, so that nobody closes it, deletes it or reads its count through the
poll bundle. Every write is conditional on the election read: a candidacy racing the opening of the ballot is either
on it or refused, and two workers running the schedule move an election once. Every decision — of a manager, a
scrutineer or the schedule — is written to the **journal** of the election with the write that makes it.

Every change is dispatched as a PSR-14 event carrying identifiers only. Every service holds no state between requests
and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilElectionsBundle` and its configuration `phil_elections` | Implemented and tested |
| Elections created as drafts, revised, rescheduled, announced, cancelled with a reason, deleted | Implemented and tested |
| The schedule — nominations, questionnaire, primary, ballot, count — applied by `ElectionCycle`, once even with two workers | Implemented and tested |
| The command `phil:elections:advance`, which runs the schedule | Implemented and tested |
| A primary before the ballot when more candidates stand than its finalists, ties at the cut kept | Implemented and tested |
| The journal of the decisions, the members who decided shown to the managers and scrutineers | Implemented and tested |
| Candidacies submitted, revised, answering the questionnaire, withdrawn, disqualified with a public reason | Implemented and tested |
| The ballot as a poll of phil/poll-bundle, single transferable vote over the seats, candidates in an order drawn by lot | Implemented and tested |
| Ballots cast, changed and withdrawn, anonymous with a receipt or named | Implemented and tested |
| Acclamation when no more candidates stand than seats | Implemented and tested |
| The count seen by the scrutineers once the ballot closes, published with every round | Implemented and tested |
| The policy of phil/poll-bundle decorated for the polls of the elections | Implemented and tested |
| The Doctrine DBAL store, and a memory store for tests | Implemented and tested |
| Exporting and forgetting a member, joined to the requests of `phil/privacy-bundle` | Implemented and tested |
| Twig templates of the PHIL UX kit and sample controllers | Not written: the application renders the pages |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, running the schedule. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Running an election](doc/elections.md) | The phases, candidacies and the questionnaire, the primary, the ballot and the lot, the count and its publication, acclamation, cancellation, the journal, concurrent writes, events, erasure. |
| [Extension points](doc/extension-points.md) | The policy, the store, the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that runs elections. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/elections-bundle
```

```php
// config/bundles.php
Phil\PollBundle\PhilPollBundle::class => ['all' => true],
Phil\ElectionsBundle\PhilElectionsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_elections.yaml
phil_elections:
    managers: ['member-1']
    scrutineers: ['member-2', 'member-3']
```

```php
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;

$election = $elections->create('member-1', 'forum', 'Moderators 2027', 2, Schedule::of(
    new DateTimeImmutable('2027-01-04 00:00 UTC'),
    new DateTimeImmutable('2027-01-11 00:00 UTC'),
    new DateTimeImmutable('2027-01-13 00:00 UTC'),
    new DateTimeImmutable('2027-01-18 00:00 UTC'),
), questions: ['Why do you stand?']);
$elections->announce('member-1', $election->id());

// bin/console phil:elections:advance, from a schedule of the application every minute or few, which calls:
$cycle->run();

$candidacy = $candidacies->stand('member-7', $election->id(), 'Ann', 'Five years on the help forum.');
$receipt = $ballots->vote('member-9', $election->id(), [$candidacy->id(), $other->id()])->receipt;

$count = $pages->count($election->id(), 'member-2');
$elections->publish('member-2', $election->id());
$elected = $pages->elected($election->id());
```

## Requirements

PHP 8.5 or later with mbstring and sodium, Symfony 8.2 or later, Doctrine DBAL 4.6 or later and phil/poll-bundle.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
