# phil/ownership-transfer-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ownership-transfer-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ownership-transfer-bundle)

**Hand pages, courses and groups to other members in Symfony: offers behind a fresh sign-in, pages to accept or
decline, transfers in Doctrine, offers expired on schedule.**

phil/ownership-transfer-bundle brings the transfers of `phil/ownership-transfer` into a Symfony application. An owner
offers a resource — a page, a course, a group, an order — to another member, who accepts or declines it before it
expires; the owner keeps the role they chose, and may cancel while it waits. An administrator the policy names moves
a resource without an offer, with a reason. Every transfer stays in the history of its resource.

The bundle registers the `OwnershipTransfers` service on the application's owner registry, which alone says who owns
what. It keeps the transfers in one Doctrine DBAL table, added to the schema the ORM generates, whose unique index holds
one pending offer per resource even when two requests offer it at once. Its pages — the member's offers, one offer,
the page of a resource for its owner, the form an administrator forces with — are plain forms that work without
JavaScript, and the offer and the forced transfer sit behind Symfony's sudo mode: a member whose sign-in is not recent
enough proves it again, then comes back to the page.

A Messenger message, a Symfony Scheduler schedule or the command `phil:ownership-transfer:expire` ends the offers whose
time ran out, so that each sends its event on time. With phil/privacy-bundle installed, a member's transfers answer
their access request, and their erasure cancels their offers and takes their name off the history.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilOwnershipTransferBundle` and its configuration `phil_ownership_transfer` | Implemented and tested |
| The `OwnershipTransfers` service, on the owner registry, the policy, the Symfony clock and event dispatcher | Implemented and tested |
| The Doctrine DBAL store, one pending offer per resource kept by a unique index, its table in the ORM schema | Implemented and tested |
| The pages: offers, accept, decline, cancel, offer and force behind the sudo mode | Implemented and tested |
| The expiry of the offers by message, schedule and the command `phil:ownership-transfer:expire` | Implemented and tested |
| Export and erasure of a member's transfers through phil/privacy-bundle | Implemented and tested |
| The Flex recipe: the bundle, its configuration with the hourly expiry, its routes | Implemented and tested |
| The store on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| Notifications of the offers, an audit listener, redirections of a resource's old addresses | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the owner registry, the table, the routes. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Pages](doc/pages.md) | The routes, the sudo mode, the forms and their refusals, the layout and the translations. |
| [Storage](doc/storage.md) | The table, its columns and indexes, how a save works, the expiry, privacy. |
| [Extension points](doc/extension-points.md) | The services to replace, the messages and events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/ownership-transfer-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_ownership_transfer.yaml` with the hourly expiry and
mounts the pages under `/transfers`. The application then writes its owner registry:

```php
use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\ResourceRef;

final readonly class OwnerRegistry implements OwnerRegistryInterface
{
    public function ownerOf(ResourceRef $resource): ?string
    {
        // read the owner of the page, the course or the group
    }

    public function transfer(ResourceRef $resource, ?string $from, string $to, ?string $keptRole): void
    {
        // make $to the owner, and leave $from the role $keptRole, if any
    }
}
```

```yaml
# config/packages/phil_ownership_transfer.yaml
phil_ownership_transfer:
    owners: App\Ownership\OwnerRegistry
    administrators: ['member-1']
    expire:
        schedule: true
```

The owner of a page then links to `/transfers/resource/page/{id}` to hand it over.

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later, Twig 3.32.1 or later and Doctrine DBAL 4.6 or later. The pages need
symfony/security-bundle and the CSRF protection of FrameworkBundle. symfony/messenger, symfony/scheduler,
symfony/console, doctrine/orm and phil/privacy-bundle are optional: each part is wired when its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
