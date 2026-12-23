# phil/roadmap-bundle

**A public roadmap in now, next and later columns, ordered by the supports of linked ideas; items shipped with their
release notes.**

phil/roadmap-bundle puts a public roadmap over the idea box of `phil/ideas-bundle`. Editors plan **items** on the
roadmap of a board — a product — in three **columns**: what is being done **now**, what comes **next**, what comes
**later**. A roadmap promises an order, never a date.

Each item **links** the ideas it answers, at most 50, each idea to one item. The item counts the supports of its ideas,
and each column lists the most supported first: the votes stay those of the idea box, without a second system of votes.
The counts follow the events of the ideas — a support given or withdrawn, a duplicate merged, an idea deleted.

An item **ships** in a release, with the address of its notes, or is **dropped** with a public reason; either can be
reopened. The shipped items, the latest first, are the changelog of the roadmap. With phil/notifications-bundle, the
authors of the linked ideas are told when their idea goes on the roadmap and when its item moves, ships or is dropped;
the event of a shipped item names its ideas, for the application to tell their supporters too. When asked, the **statuses of the ideas follow** the
roadmap: in progress for "now", planned for "next" and "later", done once shipped.

Every change is dispatched as a PSR-14 event carrying identifiers only. Every service holds no state between requests
and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilRoadmapBundle` and its configuration `phil_roadmap` | Implemented and tested |
| Items planned, revised, moved between the columns now, next and later, deleted | Implemented and tested |
| Items shipped with a release and the address of its notes, dropped with a reason, reopened | Implemented and tested |
| Ideas of phil/ideas-bundle linked to items, at most 50 per item, each idea to one item, even when two editors link at once | Implemented and tested |
| Columns ordered by the supports of the linked ideas, kept in step with the events of the idea box | Implemented and tested |
| The statuses of the linked ideas following the roadmap, when asked | Implemented and tested |
| The Doctrine ORM store, and a memory store for tests | Implemented and tested |
| Counts read again for a board, and forgetting an erased member | Implemented and tested |
| Twig templates of the roadmap, of an item and of the items shipped or dropped, in English and French | Implemented and tested |
| The authors of the linked ideas told through phil/notifications-bundle: idea linked, item moved, shipped, dropped | Implemented and tested |
| Controllers | Not written: the application renders the templates from its own controllers |
| Supporters told of a shipped item | Not written: listen to `ItemShipped`; phil/ideas-bundle does not list the supporters of an idea |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Using the roadmap](doc/roadmap.md) | Items and columns, links to ideas and their counts, shipping and dropping, the statuses of the ideas, events, erasure. |
| [Templates](doc/templates.md) | The Twig templates of the roadmap, of an item and of the changelog, their variables and blocks. |
| [Notifications](doc/notifications.md) | What the authors of the linked ideas are told, the types declared and their messages. |
| [Extension points](doc/extension-points.md) | The services to replace, the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that uses the roadmap. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/roadmap-bundle
```

```php
// config/bundles.php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
Phil\RoadmapBundle\PhilRoadmapBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_roadmap.yaml
phil_roadmap:
    editors: ['member-1']
```

```php
use Phil\RoadmapBundle\Domain\Enum\Horizon;

$item = $roadmap->plan('member-1', 'product', 'Dark mode', 'A dark theme for the editor.', Horizon::Next);
$links->link('member-1', $item->id(), $idea->id());
$roadmap->move('member-1', $item->id(), Horizon::Now);
$roadmap->ship('member-1', $item->id(), '2.4', 'https://example.com/releases/2.4');

$columns = $pages->columns('product');
$changelog = $pages->shipped('product');
```

## Requirements

PHP 8.5 or later with mbstring and the URI extension, Symfony 8.2 or later, Doctrine ORM 3.8 or later and
phil/ideas-bundle.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
