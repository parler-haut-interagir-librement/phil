# phil/trust-levels-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/trust-levels-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/trust-levels-bundle)

**Let members earn rights as they show trust, in Symfony: a ladder from configuration, levels kept in Doctrine,
scheduled evaluations, trusted members who hide.**

phil/trust-levels-bundle brings the trust levels of `phil/trust-levels`
into a Symfony application. The **ladder** — named levels, what reaches and keeps each, the privileges they open — is
written in the configuration and checked when the container is built. Each member's level and each pseudonym's
wearer are kept in two Doctrine DBAL tables, under a prefix, added to the schema the ORM generates so that a migration
creates them.

The application measures its members: it implements one interface that gives a member's **activity** — when they
joined, counts of acts such as contributions approved or reports upheld — and lists the members to evaluate. The
bundle evaluates a member on demand, by a Messenger message carrying the member's identifier only, by the command
`phil:trust-levels:evaluate`, or every member on a Symfony Scheduler schedule, so that counts over a window lower a
level whose member no longer acts. Grants, restrictions and releases by hand go through the same service. Every change
of a member runs under that member's lock, from symfony/lock, so that an evaluation never writes over a grant made at
the same moment.

With phil/moderation-bundle installed, the members whose level opens `hide_content` are the moderation's trusted
hiders: they hide a content at once, until a moderator reviews it. Any package that asks the `TrustLevels` service —
creating a group, posting links — reads the same levels.

With phil/privacy-bundle installed, a member's level, the pins set on them and by them, and the pseudonyms they wear
answer their access request, and their erasure deletes them. With phil/notifications-bundle, a member is told when
their level rises — "you can now post links" — or falls, with identifiers only.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilTrustLevelsBundle` and its configuration `phil_trust_levels`, the ladder checked at build time | Implemented and tested |
| Doctrine DBAL stores of the levels and the pseudonyms, their tables in the ORM schema | Implemented and tested |
| Evaluations from the application's activity source: one member, every member page by page, grants, restrictions, releases | Implemented and tested |
| A lock per member through symfony/lock | Implemented and tested |
| Messenger messages and handlers, the Scheduler schedule, the command `phil:trust-levels:evaluate` | Implemented and tested |
| The trusted hiders of phil/moderation-bundle | Implemented and tested |
| Pseudonyms from a configured key | Implemented and tested |
| Export and erasure of a member's levels and pseudonyms through phil/privacy-bundle | Implemented and tested |
| Notifications of the privileges a change opened or closed, through phil/notifications-bundle | Implemented and tested |
| The Flex recipe: the bundle registered, its configuration, the key of the pseudonyms from the environment | Implemented and tested |
| The stores on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Evaluations](doc/evaluations.md) | The activity source, evaluating one member or all, by message, command and schedule, levels set by hand, the lock per member. |
| [Storage](doc/storage.md) | The two tables, their columns, how a save works, migrations. |
| [Moderation and other packages](doc/integrations.md) | The trusted hiders of phil/moderation-bundle, pseudonyms, the export and the erasure of phil/privacy-bundle, the notices of phil/notifications-bundle, the packages that ask for a privilege. |
| [Extension points](doc/extension-points.md) | The services to replace, the messages and events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that checks trust. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/trust-levels-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_trust_levels.yaml` and adds
`TRUST_PSEUDONYMS_KEY` to `.env`. Without Flex:

```php
// config/bundles.php
Phil\TrustLevelsBundle\PhilTrustLevelsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_trust_levels.yaml
phil_trust_levels:
    evaluation:
        activity_source: App\Trust\MemberActivity
        schedule: true
```

```php
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Evaluations;

final readonly class PostController
{
    public function __construct(private TrustLevels $trust, private Evaluations $evaluations) {}

    public function publish(string $member): void
    {
        if (!$this->trust->allows($member, Privilege::POST_LINKS)) {
            // keep the links out of the post
        }

        // after the contribution is approved
        $change = $this->evaluations->evaluate($member);
        // $change?->unlocked === ['post_links', 'post_images']
    }
}
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later. symfony/lock, symfony/messenger,
symfony/scheduler, symfony/console, doctrine/orm, phil/moderation-bundle, phil/privacy-bundle and
phil/notifications-bundle are optional: each part is wired when its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
