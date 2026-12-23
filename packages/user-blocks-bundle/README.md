# phil/user-blocks-bundle

**Keep unwanted members, groups, domains and words out of a member's way, in Symfony: measures and keyword filters in
Doctrine, erased with the account, purged once ended.**

phil/user-blocks-bundle brings the measures of `phil/user-blocks` into a Symfony application. A member mutes, ignores
or blocks another member, mutes or ignores a group or a domain, and saves keyword filters that warn or hide; the
target is never told. The bundle registers the `UserBlocks` service every feature asks — the forum, the messages, the
comments, the mentions, the reactions, the follows — and keeps the measures and the filters in two Doctrine DBAL
tables, under a prefix, added to the schema the ORM generates so that a migration creates them.

Each question of the library is one statement on those tables: whether a member may mention, reply to or message
another reads one pair of rows, and whom among 1,000 recipients to notify takes three statements whatever their
number. A measure or a filter that ended is no longer read; a Messenger message, a Symfony Scheduler schedule or the
command `phil:user-blocks:purge` gives its row back.

With phil/privacy-bundle installed, the measures a member holds and their keyword filters answer their access request,
never the measures others hold on them, and their erasure deletes both, with the measures held on them as a member.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilUserBlocksBundle` and its configuration `phil_user_blocks` | Implemented and tested |
| The `UserBlocks` service, on the Symfony clock and event dispatcher | Implemented and tested |
| The Doctrine DBAL store of the measures and the filters, its tables in the ORM schema | Implemented and tested |
| The purge of the ended measures by message, schedule and the command `phil:user-blocks:purge` | Implemented and tested |
| Export and erasure of a member's measures and filters through phil/privacy-bundle | Implemented and tested |
| The Flex recipe: the bundle registered, its configuration with the daily purge | Implemented and tested |
| The store on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| The measures of the instance, which each member may lift for themselves | Implemented and tested |
| The member's settings page | Implemented and tested |
| The checks of templates | Implemented and tested |
| The features told to undo a follow after a block | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Storage](doc/storage.md) | The two tables, their columns and indexes, how a save works, migrations. |
| [Measures of the instance](doc/instance.md) | Groups and domains the administrators mute or ignore for everyone, each member lifting them for themselves. |
| [Settings page and templates](doc/settings.md) | The member's page, the checks of templates, a follow undone after a block. |
| [Purge](doc/purge.md) | Why ended measures stay until the purge, the message, the schedule and the command. |
| [Privacy](doc/privacy.md) | The export and the erasure of phil/privacy-bundle. |
| [Extension points](doc/extension-points.md) | The services to replace, the messages and events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that asks `UserBlocks`. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/user-blocks-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_user_blocks.yaml`, the purge on. Without Flex:

```php
// config/bundles.php
Phil\UserBlocksBundle\PhilUserBlocksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_user_blocks.yaml
phil_user_blocks:
    purge:
        schedule: true
```

```php
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

final readonly class ReplyController
{
    public function __construct(private UserBlocks $blocks) {}

    public function reply(string $member, string $author, Content $reply, array $watchers): void
    {
        if (!$this->blocks->canInteract($member, $author, Interaction::Reply)) {
            // refuse, in words that do not say a measure exists
        }

        $notify = $this->blocks->recipientsToNotify($reply, $watchers);
    }
}
```

## Requirements

PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine DBAL 4.6 or later. symfony/messenger, symfony/scheduler,
symfony/console, doctrine/orm and phil/privacy-bundle are optional: each part is wired when its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
