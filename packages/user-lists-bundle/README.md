# User lists bundle

**phil/user-lists in Symfony: members' lists kept in your database through Doctrine DBAL, bounds held under lock,
blocked members kept off, erased with the account.**

The bundle registers the `UserLists` service of
[phil/user-lists](https://github.com/parler-haut-interagir-librement/user-lists) on the library's Doctrine DBAL store,
whose three tables join the schema the ORM generates. A new member of a list passes the rules the application picks —
nobody who blocks the owner or whom the owner blocks, through phil/user-blocks-bundle, by default; only whom the owner
follows — or the application's own policy. Pages let a member keep their lists, put someone on them from their profile
and read what a list's members published. The member's lists answer the export and the erasure of phil/privacy-bundle.

## Status

| Part | State |
|---|---|
| `PhilUserListsBundle` and its configuration `phil_user_lists` | Implemented and tested |
| `UserLists` on the Doctrine DBAL store, its tables in the ORM's schema | Implemented and tested |
| Membership rule `not_blocked`, or the application's policy | Implemented and tested |
| Default rule, rule `followed` on a service of the application | Implemented and tested |
| Export and erasure of phil/privacy-bundle | Implemented and tested |
| Number of lists of others the member is on, in their export | Implemented and tested |
| Pages: lists, "Add to lists", a list's feed, JSON and CSV downloads | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [The pages](doc/pages.md) | The routes, "Add to lists", the members' names, a list's feed. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\UserListsBundle\PhilUserListsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_user_lists.yaml
phil_user_lists:
    membership:
        rules: [default]
```

```php
$list = $userLists->create($owner, new ListDefinition('Thursday table'));
$userLists->add($owner, $list->id, $member);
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
