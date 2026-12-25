# phil/ideas-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ideas-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ideas-bundle)

**Collect a community's ideas and say what becomes of each: supports with a budget, public statuses with a reason,
merged duplicates, Hot sort, polls.**

phil/ideas-bundle brings an idea box into a Symfony application. Ideas are submitted to a **board** the application
names — a product, a course, a group. Members **support** the ideas of others, never their own and never against; a
board may give each member a **budget** of supports active at once, which a done or declined idea gives back.

Moderators give each idea a public **status** — open, under review, planned, in progress, done or declined — and the
reason they give becomes its **official response**; a declined idea always says why. An idea whose supports reach the
board's **response threshold** is flagged once and listed until it is answered. **Duplicates** are merged into the idea
they repeat: their supports move once per member, and their address leads to that idea.

A board lists its ideas by **Hot** — the supports decayed by age, through `phil/ranking` —, by most supports, newest or
latest activity, and its **roadmap**, the ideas planned and in progress. With `phil/poll-bundle`, a moderator opens a
**consultation**, a choice among 2 to 20 ideas put to a poll, whose result is kept once when it closes.

Every change is dispatched as a PSR-14 event carrying identifiers only. Every service holds no state between requests
and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilIdeasBundle` and its configuration `phil_ideas` | Implemented and tested |
| Ideas by board: submitted, revised, deleted, shown through their merges | Implemented and tested |
| Supports, one per member and idea, never for one's own idea, with an optional budget per board | Implemented and tested |
| Public statuses, the reason of a status as the official response, responses alone, the history of an idea | Implemented and tested |
| The response threshold, flagged once, and the ideas awaiting a response | Implemented and tested |
| Merged duplicates that move the supports once per member | Implemented and tested |
| The sorts Hot, Top, New and Active, the status filters and the roadmap | Implemented and tested |
| Consultations by phil/poll-bundle, their result kept once | Implemented and tested |
| The Doctrine ORM store, and a memory store for tests | Implemented and tested |
| The command `phil:ideas:maintain`: Hot keys, consultations fallen due | Implemented and tested |
| Forgetting an erased member | Implemented and tested |
| Twig templates of a board, of an idea and of the support button, in English and French | Implemented and tested |
| The export and the erasure of a member for phil/privacy-bundle | Implemented and tested |
| Controllers | Not written: the application renders the templates from its own controllers |
| Followers told of each status through phil/follow-bundle and phil/notifications-bundle | Not written: listen to the events |
| Duplicates proposed by phil/duplicate-detector | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the optional packages, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Using the ideas](doc/ideas.md) | Ideas, supports and budgets, statuses and responses, the threshold, merges, lists, consultations, events, erasure. |
| [Templates](doc/templates.md) | The Twig templates of a board, of an idea and of the support button, their variables and blocks. |
| [Extension points](doc/extension-points.md) | The services to replace, the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that uses the ideas. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/ideas-bundle
```

```php
// config/bundles.php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_ideas.yaml
phil_ideas:
    moderators: ['member-1']
    support_budget: 10
    response_threshold: 50
```

```php
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;

$idea = $ideas->submit('member-9', 'product', 'A dark theme for the editor', 'Easier on the eyes at night.');
$supports->support('member-4', $idea->id());
$statuses->change('member-1', $idea->id(), IdeaStatus::Planned, 'Coming in the spring release.');

$hot = $pages->list('product', IdeaSort::Hot);
$roadmap = $pages->roadmap('product');
$pressed = $supports->supportedAmong('member-4', array_map(fn ($idea) => $idea->id(), $hot));
```

## Requirements

PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine ORM 3.8 or later. phil/poll-bundle and
symfony/console are optional: the consultations are wired when the configuration turns them on, the command when the
console is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
