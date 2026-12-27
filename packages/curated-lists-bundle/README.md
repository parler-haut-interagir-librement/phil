# Curated lists bundle

**phil/curated-lists in Symfony: curated lists and their entries kept in your database through Doctrine DBAL,
contributions opened by trust level, erased with the account.**

The bundle registers the `CuratedLists` service of
[phil/curated-lists](https://github.com/parler-haut-interagir-librement/curated-lists)
on the library's Doctrine DBAL store, whose four tables join the schema the ORM generates. An open list takes no
contribution from outside its curators until the application opens it: to any member, or to the members whose trust
level opens a privilege of phil/trust-levels-bundle. With the application's presenter, the Markdown and OPML exports
are services, and pages let a member curate their lists, put an item on them from its page and see which lists hold it.
The member's lists and contributions answer the export and the erasure of phil/privacy-bundle.

## Status

| Part | State |
|---|---|
| `PhilCuratedListsBundle` and its configuration `phil_curated_lists` | Implemented and tested |
| `CuratedLists` on the Doctrine DBAL store, its tables in the ORM's schema | Implemented and tested |
| Contribution policies `curators_only`, `any_member`, `trust_privilege` | Implemented and tested |
| `MarkdownExport` and `OpmlExport` on the application's presenter | Implemented and tested |
| Export and erasure of phil/privacy-bundle | Implemented and tested |
| Pages: lists, entries, collaborators who accept an invitation, "Add to a list", "In these lists", exports as attachments | Implemented and tested |
| Twig functions `curated_lists_containing()` and `curated_lists_public_of()` | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [The pages](doc/pages.md) | The routes, "Add to a list", the names of the items and of the members. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Upgrade](UPGRADE.md) | What changes from one version to the next, and what an application does about it. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\CuratedListsBundle\PhilCuratedListsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_curated_lists.yaml
phil_curated_lists:
    contribution:
        policy: trust_privilege
        privilege: contribute_to_lists
    item_presenter: App\Lists\ItemPresenter
```

```php
$list = $curatedLists->create($owner, new ListDefinition('Games for two', '', Access::Open, ranked: true));
$curatedLists->add($member, $list->id, new ItemRef('game', $gameId), 'Short and sharp');
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
