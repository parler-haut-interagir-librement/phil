# Configuration

Every option of `phil_user_blocks`, with its default:

```yaml
phil_user_blocks:
    enabled: true
    store: doctrine               # or memory, for tests
    connection: default           # the Doctrine DBAL connection of the tables
    table_prefix: phil_user_blocks_
    purge:
        schedule:
            enabled: false
            every: '1 day'
            time: '04:00'         # UTC
    instance:
        enabled: true             # the measures of the instance count
    settings:
        enabled: false            # the member's settings page
        layout: '@PhilUserBlocks/layout.html.twig'
        current_member: null      # the user identifier of the security token
    privacy:
        enabled: true
```

| Option | Default | Meaning |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the measures and the keyword filters are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables, `doctrine.dbal.<name>_connection`. |
| `table_prefix` | `phil_user_blocks_` | The prefix of `<prefix>restriction` and `<prefix>filter`: a lowercase letter, then up to 39 lowercase letters, digits or `_`. |
| `purge.schedule.enabled` | `false` | Purges the ended measures and filters on the schedule `phil_user_blocks`, with symfony/scheduler. `schedule: true` turns it on with the defaults. |
| `purge.schedule.every` | `1 day` | The period of the purge, a positive relative time such as `6 hours`. |
| `purge.schedule.time` | `04:00` | The UTC time of day, `HH:MM`, the first run starts at. |
| `instance.enabled` | `true` | Counts the [measures of the instance](instance.md), kept in the same store, as measures every member holds unless they lift one. |
| `settings.enabled` | `false` | Registers the member's [settings page](settings.md); it needs SecurityBundle and TwigBundle. |
| `settings.layout` | `@PhilUserBlocks/layout.html.twig` | The template the page extends, filling its blocks `title` and `main`. |
| `settings.current_member` | `null` | The service, a `CurrentMemberInterface`, that names the signed-in member; when null, the user identifier of the security token. |
| `privacy.enabled` | `true` | Answers the export and the erasure of phil/privacy-bundle, when it is installed and the store is `doctrine`. |

A wrong value — an unknown store, a prefix with a capital letter, a period that does not move time forward, a time
outside the day — stops the build of the container, not the first request.

The limits of the library are not options: 10,000 measures and 50 keyword filters per member, 1,000 recipients per
notification checked at once, as `phil/user-blocks` sets them.

## Tests

```yaml
# config/packages/test/phil_user_blocks.yaml
phil_user_blocks:
    store: memory
```

The `memory` store keeps everything in the process: a worker would share it between requests, so never use it in
production.
