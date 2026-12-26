# phil/spaces-bundle

**Pages where each group, organization or course of your Symfony site turns its own modules on, sets them and chooses who may use them.**

phil/spaces-bundle is a Symfony bundle, on [phil/spaces](https://github.com/parler-haut-interagir-librement/spaces).

**Written further than its tests.** The code is complete for its first version; its tests are still to be written, and
its API may change before it is published.

One group wants a forum, another only its meetings. phil/spaces holds the rules: the modules, their dependencies, their
settings, their tabs and their permissions. This bundle wires them in Symfony. You declare a module as a service or in
the configuration, what each space chose is kept in Doctrine, and a page asks `is_granted('forum.post', space)`.

Those who manage a space get pages to turn modules on and off, set them, order their tabs and choose the roles that hold
each permission. The pages work without a script and refuse anyone who does not manage that very space.

The bundle keeps no member: your application says which spaces exist and who holds which role there.

## Status

| Part | State |
|---|---|
| The registry, from the services and the configuration | Written, not tested yet |
| The Doctrine store, with its concurrent changes refused | Written, not tested yet |
| The permissions of the modules in Symfony Security | Written, not tested yet |
| The pages of the modules, settings, permissions and tabs | Written, not tested yet |
| The Twig functions and the tabs template | Written, not tested yet |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, table, kinds of space and routes. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Usage](doc/usage.md) | The modules, the permissions, the pages, the tabs, and a space deleted. |
| [Extension points](doc/extension-points.md) | What the application provides or replaces, the events, and when they are stable. |
| [Testing](doc/testing.md) | The state of the bundle's tests, and how to test an application. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```yaml
# config/packages/phil_spaces.yaml
phil_spaces:
    modules:
        - name: forum
          label: Forum
          kinds: [group]
          permissions: { forum.read: [member, organizer], forum.post: [member, organizer] }
          settings: { posts_per_page: { type: integer, default: 20, min: 5, max: 100 } }
          tab: { route: app_group_forum, label: Forum }
```

```php
$space = new SpaceRef('group', $group->id());
$spaces->enable($space, 'forum');

$this->denyAccessUnlessGranted('forum.post', $space);
$perPage = $spaces->view($space)->setting('forum', 'posts_per_page');
```

The right needs a service that describes the kind `group`: see [Installation](doc/installation.md).

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
