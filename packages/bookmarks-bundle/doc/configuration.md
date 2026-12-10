# Configuration

The bundle's configuration lives under `phil_bookmarks`:

```yaml
# config/packages/phil_bookmarks.yaml
phil_bookmarks:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: App\Bookmarks\CoursePolicy
    links: App\Bookmarks\CourseLinks
    target_types: [lesson, forum.thread, wiki.page]
    max_bookmarks_per_member: 5000
    max_lists_per_member: 100
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the bookmarks are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, a `TargetPolicyInterface`, that says who bookmarks a target and who sees it in a shared list; when null, `OpenTargetPolicy` opens every target to everyone. |
| `links` | `null` | The service, a `TargetLinksInterface`, that leads the addresses of a bookmark file to targets and back; when null, `LinkTargets` makes an `http` or `https` address its own target, of the type `link`. |
| `target_types` | `[]` | The target types members bookmark, each 1 to 64 lowercase ASCII letters, digits, `.`, `_` or `-`, starting with a letter; every type when empty. |
| `max_bookmarks_per_member` | `5000` | The most bookmarks a member keeps, 1 to 100,000. |
| `max_lists_per_member` | `100` | The most lists a member keeps, 1 to 1,000. |

Replace the open policy as soon as one target is not public: otherwise a member could bookmark a target they cannot
read, and its label would show in a shared list.

With `target_types` set and the default links, add `link` to the types for the import of a bookmark file to keep
anything: every other address is left out as having no target.
